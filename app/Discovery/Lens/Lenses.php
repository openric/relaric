<?php

// OpenRiC Workspace - keeping, sharing and running contextual lenses (ADR 0026; OpenRiC CDKR Document 02, sections 4, 5 and 10). Sharing a lens gives nobody access to anything: each run reads as its reader, its result is shown to that reader alone, and what the result names is checked again each time it is shown.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Discovery\Lens;

use App\Audit\AuditLog;
use App\Audit\Crypto\JcsEncoder;
use App\Jobs\JobsService;
use App\Jobs\RunLens;
use App\Models\Concept;
use App\Models\Institution;
use App\Models\LensDefinition as Lens;
use App\Models\LensEdition;
use App\Models\LensExecution;
use App\Models\LensResult;
use App\Models\LensRevision;
use App\Models\Place;
use App\Models\User;
use App\Support\Vocab;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

class Lenses
{
    /** Results of the public's runs kept for each lens; the older make way. */
    private const PUBLIC_KEPT = 20;

    /** Minutes a public result is shown again while the catalogue changes underneath it. */
    private const PUBLIC_MINUTES = 5;

    /**
     * Keep a lens, or a revision of one. $revision is the revision the change was made from: another made since is a
     * conflict, so no one's change is lost.
     *
     * @param  array<string, mixed>  $definition  resources/schemas/lens-definition.schema.json
     */
    public function save(User $user, array $definition, string $purpose, ?Lens $lens = null, ?int $revision = null): Lens
    {
        $institution = $user->institution;
        $parsed = LensDefinition::parse($definition, $institution);
        if (count((new LensReader($institution, $user))->byIri($parsed->data['seeds'])) !== count($parsed->data['seeds'])) {
            throw new LensError(LensError::NOT_AVAILABLE, __('A starting point is not in the catalogue, or you may not read it.'));
        }

        $places = $parsed->data['spatial']['places'] ?? [];
        if (count(array_filter((new LensReader($institution, $user))->byIri($places), fn ($e) => $e instanceof Place)) !== count($places)) {
            throw new LensError(LensError::NOT_AVAILABLE, __('A place the lens names is not in the catalogue, or you may not read it.'));
        }

        return DB::transaction(fn () => AuditLog::actingAs($user, function () use ($user, $institution, $parsed, $purpose, $lens, $revision) {
            $fields = ['title' => $parsed->data['title'], 'purpose_id' => $this->concept('lens-purpose', $purpose)];
            if ($lens) {
                $lens = Lens::lockForUpdate()->findOrFail($lens->id);
                $this->mustManage($user, $lens);
                if ($lens->current_revision !== $revision) {
                    throw new LensError(LensError::CONFLICT, __('The lens was changed by someone else while you had it open. Open it again and make your change there.'));
                }
                $lens->update($fields + ['current_revision' => $lens->current_revision + 1]);
            } else {
                $id = (string) Str::uuid7();
                $lens = new Lens($fields + ['institution_id' => $institution->id, 'iri' => $institution->base_iri.'/'.Lens::IRI_SEGMENT.'/'.$id, 'user_id' => $user->id,
                    'sharing_id' => $this->concept('lens-sharing', 'private'), 'current_revision' => 1]);
                $lens->id = $id;
                $lens->save();
            }
            LensRevision::create(['lens_definition_id' => $lens->id, 'number' => $lens->current_revision, 'definition' => $parsed->data, 'created_by_id' => $user->id, 'created_at' => now()]);

            return $lens;
        }));
    }

    /** Say who may run it. Offering it to the public asks for the permission to publish descriptions. */
    public function share(User $user, Lens $lens, string $sharing): void
    {
        $this->mustManage($user, $lens);
        if ($sharing === 'public' && ! $user->mayAnywhere('publish', 'description')) {
            throw new LensError(LensError::NOT_AVAILABLE, __('Only who may publish descriptions may offer a lens to the public.'));
        }
        DB::transaction(fn () => AuditLog::actingAs($user, fn () => $lens->update(['sharing_id' => $this->concept('lens-sharing', $sharing)])));
    }

    public function delete(User $user, Lens $lens): void
    {
        $this->mustManage($user, $lens);
        DB::transaction(fn () => AuditLog::actingAs($user, fn () => $lens->delete()));
    }

    /** @return Builder<Lens> the lenses the reader may run */
    public function visible(Institution $institution, ?User $user): Builder
    {
        return $this->shared(Lens::where('institution_id', $institution->id), $user)->with('purpose.labels', 'sharing.labels', 'user')->orderBy('title')->orderBy('id');
    }

    /** Lenses or frozen results, narrowed to those shared with the reader (null: the public) or their own. */
    public function shared(Builder $query, ?User $user): Builder
    {
        $shared = $user === null ? ['public'] : ['public', 'institution'];

        return $query->where(fn ($q) => $q->whereIn('sharing_id', array_map(fn ($s) => $this->concept('lens-sharing', $s), $shared))->when($user, fn ($q) => $q->orWhere('user_id', $user->id)));
    }

    /** @return Collection<int, Lens> the lenses the reader may run whose titles hold every word of a search, read as the catalogue's search reads them */
    public function matching(Institution $institution, ?User $user, string $query): Collection
    {
        return $this->visible($institution, $user)->whereRaw("to_tsvector('simple', unaccent(title)) @@ websearch_to_tsquery('simple', unaccent(?))", [$query])->limit(5)->get();
    }

    /** Its maker; and, once it is shared, who may publish descriptions, so a shared lens is never left without a keeper. */
    public function manages(User $user, Lens|LensEdition $lens): bool
    {
        return $lens->institution_id === $user->institution_id
            && ($lens->user_id === $user->id || ($lens->sharing->notation !== 'private' && $user->mayAnywhere('publish', 'description')));
    }

    /**
     * Run the lens's current revision as this reader (null: the public). It is tried at once; one that turns out to
     * gather much is left to a worker, which starts it afresh within its full limits.
     */
    public function run(Lens $lens, ?User $user): LensExecution
    {
        $revision = $lens->current();
        $limits = LensDefinition::kept($revision->definition)->limits($lens->institution, $user === null);
        $execution = LensExecution::create(['institution_id' => $lens->institution_id, 'lens_definition_id' => $lens->id, 'lens_revision_id' => $revision->id, 'user_id' => $user?->id,
            'is_public' => $user === null, 'status_id' => $this->concept('lens-execution-status', 'queued'), 'limits' => $limits, 'created_at' => now()]);
        $above = config('workspace.lenses.queued_above');
        $this->execute($execution, $user !== null && $limits['nodes'] > $above ? ['nodes' => $above, 'seconds' => min(5, $limits['seconds'])] + $limits : null);
        if ($execution->refresh()->status->notation === 'queued') {
            $job = app(JobsService::class)->create($lens->institution_id, 'lens-run', __('Running the lens :title', ['title' => $lens->title]), $user);
            RunLens::dispatch($job->id, $execution->id);

        }

        return $execution->refresh();
    }

    /** Cancel a run that still waits. */
    public function cancel(LensExecution $execution): void
    {
        LensExecution::whereKey($execution->id)->where('status_id', $this->concept('lens-execution-status', 'queued'))
            ->update(['status_id' => $this->concept('lens-execution-status', 'cancelled'), 'finished_at' => now()]);
    }

    /**
     * Follow the relations and keep what was found.
     *
     * @param  ?array{nodes: int, edges: int, seconds: int}  $first  lower limits to try it within; past them it waits again, with nothing kept
     */
    public function execute(LensExecution $execution, ?array $first = null): LensExecution
    {
        $status = fn (string $s) => $this->concept('lens-execution-status', $s);
        // Only one worker takes it, and none once it is cancelled.
        if (LensExecution::whereKey($execution->id)->where('status_id', $status('queued'))->update(['status_id' => $status('running'), 'started_at' => now()]) === 0) {
            return $execution->refresh();
        }
        $execution->refresh()->load('lens.institution', 'revision', 'user');
        try {
            if ($execution->user?->disabled_at !== null) {
                throw new LensError(LensError::NOT_AVAILABLE, __('The account is closed.'));
            }
            [$traversal, $seq, $snapshot] = $this->follow($execution, $first ?? $execution->limits);
            if ($first !== null && $traversal->stopped !== null) {
                $execution->update(['status_id' => $status('queued'), 'started_at' => null]);

                return $execution->refresh();
            }
            if ($traversal->nodes === []) {
                throw new LensError(LensError::NOT_AVAILABLE, __('The lens finds nothing you may read.'));
            }
            $manifest = $this->manifest($execution, $traversal, $seq, $snapshot);
            DB::transaction(function () use ($execution, $traversal, $manifest, $seq, $status) {
                LensResult::forceCreate(['id' => Str::afterLast($manifest['id'], ':'), 'lens_execution_id' => $execution->id, 'manifest' => $manifest, 'sha256' => hash('sha256', JcsEncoder::encode($manifest)), 'created_at' => now()]);
                $execution->update(['status_id' => $status($traversal->stopped === null ? 'succeeded' : 'partial'), 'audit_seq' => $seq, 'finished_at' => now()]);
            });
        } catch (Throwable $e) {
            if (! $e instanceof LensError) {
                report($e);
            }
            $execution->update(['status_id' => $status('failed'), 'error_code' => $e instanceof LensError ? $e->reason : LensError::FAILED, 'finished_at' => now()]);
        }

        return $execution->refresh();
    }

    /**
     * The result of the public's latest run of a public lens, run again when the lens was revised, the catalogue changed
     * and it is some minutes old, or what it names may no longer be read.
     */
    public function forPublic(Lens $lens): LensExecution
    {
        $latest = $lens->executions()->where('is_public', true)->with('revision', 'result', 'status')->first();
        if ($latest?->result && $latest->revision->number === $lens->current_revision
            && ($latest->created_at->gt(now()->subMinutes(self::PUBLIC_MINUTES)) || $latest->audit_seq === $this->seq($lens->institution_id))) {
            try {
                new LensView($latest, null);

                return $latest;
            } catch (LensError) {
                // What it names changed: run it again.
            }
        }
        $execution = $this->run($lens, null);
        $lens->executions()->where('is_public', true)->get()->slice(self::PUBLIC_KEPT)->each->delete();

        return $execution;
    }

    /** @return array{0: Traversal, 1: int, 2: bool} what was found, the audit chain's position, and whether it was one snapshot */
    private function follow(LensExecution $execution, array $limits): array
    {
        $work = function () use ($execution, $limits) {
            $reader = new LensReader($execution->lens->institution, $execution->user);

            return [$this->seq($execution->institution_id), (new Traversal($reader, $limits))->run(LensDefinition::kept($execution->revision->definition))];
        };
        // One snapshot of the catalogue, where no transaction is open already (a test's, say).
        $snapshot = DB::transactionLevel() === 0;
        [$seq, $traversal] = $snapshot ? DB::transaction(function () use ($work) {
            DB::statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');

            return $work();
        }) : $work();

        return [$traversal, $seq, $snapshot];
    }

    /** The manifest (Document 02, section 5): IRIs only, in the order they were reached. */
    private function manifest(LensExecution $execution, Traversal $t, int $seq, bool $snapshot): array
    {
        $chosen = fn (bool $selected) => array_keys(array_filter($t->nodes, fn ($n) => $n['selected'] === $selected));

        return ['schemaVersion' => LensDefinition::VERSION, 'id' => 'urn:uuid:'.Str::uuid7(), 'execution' => 'urn:uuid:'.$execution->id,
            'definition' => ['id' => $execution->lens->iri, 'revision' => $execution->revision->number],
            'selected' => $chosen(true), 'contextOnly' => $chosen(false), 'assertions' => array_values($t->edges),
            'completeness' => $t->stopped === null ? 'complete-within-authorised-scope' : 'partial', 'stoppedBy' => $t->stopped,
            // What its conditions on time and place could not be told of, and what was done with it (ADR 0029).
            ...($t->unknown === [] ? [] : ['unknown' => $t->unknown]),
            'consistency' => $snapshot ? 'snapshot' : 'non-atomic',
            'sourceVersions' => [['catalogue' => $execution->lens->institution->base_iri, 'revision' => (string) $seq]],
            'ontology' => LensDefinition::ONTOLOGY, 'engine' => 'OpenRiC Workspace '.trim((string) @file_get_contents(base_path('VERSION'))),
            'limits' => $execution->limits, 'executedAt' => now()->utc()->format('Y-m-d\TH:i:s\Z'),
            // It can be shown again and checked against its checksum; the catalogue as it stood is not kept.
            'replayLevel' => 'manifest-only', 'integrity' => ['canonicalisation' => 'RFC 8785', 'algorithm' => 'SHA-256']];
    }

    private function seq(string $institutionId): int
    {
        return (int) DB::table('audit_log')->where('institution_id', $institutionId)->max('seq');
    }

    private function mustManage(User $user, Lens $lens): void
    {
        if (! $this->manages($user, $lens)) {
            throw new LensError(LensError::NOT_AVAILABLE, __('That is not yours.'));
        }
    }

    public function concept(string $vocabulary, string $notation): string
    {
        return Concept::where('iri', Vocab::BASE.$vocabulary.'/'.$notation)->value('id') ?? throw new LensError(LensError::INVALID, __(':value is not in the list', ['value' => $notation]));
    }
}
