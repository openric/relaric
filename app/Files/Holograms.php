<?php

// RelaRiC - hologram exports of a 3D model (openric/relaric#69, after Heratio's HologramExportService, heratio#1859):
// a looping turntable on pure black for a Pepper's ghost glass, a four-sided pyramid or a holographic LED fan, or a
// light-field quilt image. Who may export (the model file must be deliverable to them, and staff aside, the record's
// rights must allow copies), the request, the credit line every export carries, and where exports are kept.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Files;

use App\Audit\AuditLog;
use App\Description\InstantiationService;
use App\Jobs\JobsService;
use App\Jobs\MakeHologram;
use App\Models\Concept;
use App\Models\Instantiation;
use App\Models\ModelHologramExport;
use App\Models\Right;
use App\Models\RightGrant;
use App\Models\User;
use App\Research\RightsPolicies;
use App\Rights\RightsService;
use App\Support\Vocab;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class Holograms
{
    public const FPS = 24;

    public const TYPES = Vocab::BASE.'hologram-export-type/';

    public const LIGHTING = Vocab::BASE.'hologram-lighting/';

    public const RESOLUTIONS = Vocab::BASE.'hologram-resolution/';

    public const QUILTS = Vocab::BASE.'hologram-quilt-preset/';

    /**
     * Each quilt preset's grid, Heratio's dropdown metadata. ponytail: a display missing here needs a row in the vocabulary
     * and one here; when institutions add their own displays, keep the geometry with the concept instead.
     */
    public const QUILT_GEOMETRY = [
        'portrait' => ['cols' => 8, 'rows' => 6, 'width' => 3360, 'height' => 3360, 'aspect' => 0.75, 'view_cone' => 40],
        'portrait_preview' => ['cols' => 8, 'rows' => 6, 'width' => 1680, 'height' => 1680, 'aspect' => 0.75, 'view_cone' => 40],
        'landscape_16' => ['cols' => 7, 'rows' => 7, 'width' => 4096, 'height' => 4096, 'aspect' => 1.7778, 'view_cone' => 40],
    ];

    public function __construct(private ModelKiosks $kiosks, private InstantiationService $instantiations) {}

    /** The resolutions offered: the vocabulary's, up to the configured most (the notation is the height in pixels). */
    public function resolutions()
    {
        return Concept::choices(self::RESOLUTIONS)->get()->filter(fn (Concept $c) => (int) $c->notation > 0 && (int) $c->notation <= (int) config('workspace.hologram.max_resolution'))->values();
    }

    public function rules(): array
    {
        $in = fn (string $scheme) => fn ($a, $v, $fail) => Concept::current()->where('iri', $scheme.$v)->exists() || $fail(__('Choose a kind from the list.'));

        return [
            'export_type' => ['required', 'string', $in(self::TYPES)],
            'resolution' => ['required_unless:export_type,quilt_image', 'nullable', 'string', Rule::in($this->resolutions()->pluck('notation')->all())],
            'duration' => ['required_unless:export_type,quilt_image', 'nullable', 'integer', 'min:4', 'max:'.(int) config('workspace.hologram.max_duration')],
            'seconds_per_turn' => ['required_unless:export_type,quilt_image', 'nullable', 'integer', 'min:4', 'max:'.(int) config('workspace.hologram.max_seconds_per_turn')],
            'lighting' => ['required', 'string', $in(self::LIGHTING)],
            'elevation' => ['nullable', 'integer', 'min:0', 'max:40'],
            'caption' => ['nullable', 'string', 'max:120'],
            'add_credit' => ['nullable', 'boolean'],
            'reflect' => ['nullable', 'boolean'],
            'quilt_preset' => ['required_if:export_type,quilt_image', 'nullable', 'string', Rule::in(array_keys(self::QUILT_GEOMETRY))],
        ];
    }

    /**
     * May the account export this model? [allowed, reason]. An account of the institution to whom the model file may be
     * delivered; and, unless it may change the record, the record's rights allow copies: no ODRL policy prohibiting
     * reproduce, and no rights grant in force that does not allow replicate, on the instantiation or its record.
     *
     * @return array{0: bool, 1: string}
     */
    public function mayExport(Instantiation $instantiation, ?User $user): array
    {
        if ($user === null || $user->institution_id !== $instantiation->institution_id || ! $user->may('read', 'description', $instantiation->record)) {
            return [false, __('Sign in to export this model.')];
        }
        $target = $this->kiosks->target($instantiation, $user);
        if ($target === null) {
            return [false, __('You do not have access to this model file.')];
        }
        if ($target['kind'] !== 'mesh') {
            return [false, __('Hologram exports are made from 3D models, not Gaussian splats.')];
        }
        $record = $instantiation->record;
        if ($user->may('update', 'description', $record)) {
            return [true, ''];
        }
        if (! app(RightsPolicies::class)->evaluate($user, $record, 'reproduce')[0] || $this->replicationRefused($instantiation)) {
            return [false, __('The rights on this record do not allow copies, so it cannot be exported. Ask the institution for permission.')];
        }

        return [true, ''];
    }

    /** A rights grant in force on the instantiation or its record that does not allow replicate. */
    private function replicationRefused(Instantiation $instantiation): bool
    {
        $today = now(config('workspace.timezone'))->toDateString();
        $rights = Right::whereNull('deleted_at')->where(fn ($q) => $q->where(['subject_table' => $instantiation->getTable(), 'subject_id' => $instantiation->id])
            ->orWhere(fn ($q) => $q->where(['subject_table' => $instantiation->record->getTable(), 'subject_id' => $instantiation->record_resource_id])))->pluck('id');

        return RightGrant::whereIn('right_id', $rights)
            ->where('act_id', Concept::where('iri', RightsService::ACTS.'replicate')->value('id'))
            ->where('restriction_id', Concept::where('iri', RightsService::RESTRICTIONS.'disallow')->value('id'))
            ->where(fn ($q) => $q->whereNull('starts_on')->orWhere('starts_on', '<=', $today))
            ->where(fn ($q) => $q->whereNull('ends_on')->orWhere('ends_on', '>=', $today))->exists();
    }

    public function activeCount(User $user): int
    {
        return ModelHologramExport::where('user_id', $user->id)->whereNull('storage_path')->whereNull('error')->count();
    }

    /** Record the request and queue the render on the files queue (never inside the web request). */
    public function request(Instantiation $instantiation, User $user, array $v): ModelHologramExport
    {
        $type = (string) $v['export_type'];
        $credit = $this->creditLine($instantiation);
        $caption = trim((string) ($v['caption'] ?? ''));
        if (! empty($v['add_credit']) && $credit !== '') {
            $caption = trim($caption.($caption !== '' ? ' - ' : '').$credit);
        }
        $options = ['lighting' => (string) $v['lighting'], 'elevation' => (int) ($v['elevation'] ?? 10), 'fps' => self::FPS];
        $options += $type === 'quilt_image' ? ['quilt_preset' => (string) $v['quilt_preset']] : [
            'resolution' => (int) $v['resolution'], 'duration' => (int) $v['duration'], 'seconds_per_turn' => (int) $v['seconds_per_turn'],
            'caption' => mb_substr($caption, 0, 120), 'reflect' => $type === 'pyramid' && (bool) ($v['reflect'] ?? true),
        ];
        $label = Concept::where('iri', self::TYPES.$type)->first()?->label(Vocab::languages()) ?? $type;
        $job = app(JobsService::class)->create($instantiation->institution_id, 'viewing-copies', __('Hologram export (:kind) of :name', ['kind' => $label,
            'name' => $instantiation->described('instantiation-title', Vocab::languages()) ?? __('3D model')]), $user, $instantiation);
        $export = DB::transaction(fn () => AuditLog::actingAs($user, fn () => ModelHologramExport::create(['institution_id' => $instantiation->institution_id,
            'instantiation_id' => $instantiation->id, 'user_id' => $user->id, 'background_job_id' => $job->id,
            'export_type_id' => Concept::where('iri', self::TYPES.$type)->value('id'), 'options' => $options, 'credit_line' => mb_substr($credit, 0, 500) ?: null])));
        MakeHologram::dispatch($job->id, $export->id);

        return $export;
    }

    /**
     * The credit line every export carries (Heratio's creditLine): the rights holder and the licence or rights statement,
     * from the instantiation's rights, else its record's; else the record's title and repository.
     */
    public function creditLine(Instantiation $instantiation): string
    {
        $languages = Vocab::languages();
        $rights = app(RightsService::class);
        foreach ([$instantiation, $instantiation->record] as $subject) {
            foreach ($rights->of($subject) as $right) {
                $parts = array_filter([$right->holder ? '(c) '.$right->holder->described('agent-authorised-name', $languages) : null,
                    ($right->licence ?? $right->statement)?->label($languages)]);
                if ($parts) {
                    return implode(' - ', $parts);
                }
            }
        }
        $record = $instantiation->record;

        return implode(' - ', array_filter([$record->described('title', $languages), $record->repository?->described('authorised-name', $languages)]));
    }

    /** Render a queued export and keep its file; a failure is kept on the export, so its owner sees why. */
    public function render(ModelHologramExport $export): void
    {
        $instantiation = $export->instantiation()->with('files.use')->firstOrFail();
        $type = $export->exportType->notation;
        $target = $export->user ? $this->kiosks->target($instantiation, $export->user) : null;
        $file = ($target['kind'] ?? null) === 'mesh' ? $target['file'] : null;
        $dir = rtrim((string) config('workspace.hologram.path'), '/').'/'.$export->institution_id.'/'.$export->id;
        $work = $dir.'/work';
        @mkdir($work, 0750, true);
        try {
            if ($file === null) {
                throw new \RuntimeException(__('The model file is no longer available to the account that asked.'));
            }
            $o = $export->options;
            $result = app(HologramRenderer::class)->render(['type' => $type, 'model_path' => app(FileStore::class)->path($file->storage_path), 'work_dir' => $work,
                'output_base' => $dir.'/'.$type, 'options' => $o, 'title' => $instantiation->described('instantiation-title', Vocab::languages()) ?? '',
                'credit_line' => (string) $export->credit_line, 'samples' => (int) config('workspace.hologram.samples'), 'threads' => (int) config('workspace.hologram.threads'),
                'quilt' => $type === 'quilt_image' ? $this->quilt((string) $o['quilt_preset']) : null, 'timeout' => 3600]);
            $export->update(['storage_path' => $result['path'], 'mime_type' => $result['mime'], 'size_bytes' => $result['size'], 'properties' => $result['properties'], 'error' => null]);
        } catch (\Throwable $e) {
            $export->update(['error' => mb_substr($e->getMessage(), 0, 2000)]);
            throw $e;
        } finally {
            exec('rm -rf '.escapeshellarg($work));
        }
    }

    public function quilt(string $preset): array
    {
        $m = self::QUILT_GEOMETRY[$preset];

        return HologramLayout::quilt($m['cols'], $m['rows'], $m['width'], $m['height'], $m['aspect'], $m['view_cone']);
    }

    /** The export's file name for a download: the model's title, the kind, and the quilt suffix light-field players read. */
    public function downloadName(ModelHologramExport $export): string
    {
        $title = preg_replace('/[^A-Za-z0-9]+/', '-', (string) ($export->instantiation->described('instantiation-title', Vocab::languages()) ?? 'model'));

        return trim(mb_substr($title, 0, 60), '-').'-hologram-'.basename((string) $export->storage_path);
    }

    public function delete(ModelHologramExport $export, User $actor): void
    {
        $dir = rtrim((string) config('workspace.hologram.path'), '/').'/'.$export->institution_id.'/'.$export->id;
        AuditLog::actingAs($actor, fn () => $export->delete());
        exec('rm -rf '.escapeshellarg($dir));
    }
}
