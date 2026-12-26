<?php

// RelaRiC - example data for the optional modules a demonstration runs, so none of their pages opens empty: repatriation
// claims with their dialogue, heritage at risk, discoveries and research leads, orders, a federation member, a peer and
// a loan, Archivematica transfers, DOIs, an offline catalogue, a webhook, intake history, articles, a curated IIIF
// collection, 3D settings and hotspots, and a personal dashboard. Every person, body and number is invented and marked
// synthetic. Nothing reaches outside: the webhook and the peer are switched off, the DOIs are drafts under the DataCite
// test prefix, the transfers and orders are history only, and no mail leaves. Only on a demonstration (RELARIC_DEMO_EMAIL
// set), and once: all of it or none.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Console\Commands;

use App\Exchange\OfflineCatalogue\Builder;
use App\Federation\Loans;
use App\Federation\UnionCatalogue;
use App\Files\FileStore;
use App\Files\ModelViews;
use App\Heritage\Endangered;
use App\Iiif\CuratedCollections;
use App\Iiif\Validation;
use App\Jobs\BuildOfflineCatalogue;
use App\Jobs\JobsService;
use App\Mail\Outbox;
use App\Mail\WorkspaceMail;
use App\Models\ArchivematicaJob;
use App\Models\Article;
use App\Models\Concept;
use App\Models\DigitalFile;
use App\Models\FederationPeer;
use App\Models\Institution;
use App\Models\IntakeFile;
use App\Models\ModelSetting;
use App\Models\OfflineCatalogue;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\ProductType;
use App\Models\RecordDoi;
use App\Models\RecordResource;
use App\Models\User;
use App\Relations\EntityKinds;
use App\Repatriation\Claims;
use App\Repatriation\Dialogue;
use App\Research\Shop;
use App\Scholarship\ResearchLeads;
use App\Scholarship\Scholarship;
use App\Site\Articles;
use App\Site\LandingPages;
use App\Support\Vocab;
use App\Webhooks\Webhooks;
use Illuminate\Console\Command;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class DemoModules extends Command
{
    protected $signature = 'relaric:demo:modules';

    protected $description = 'Add synthetic examples to every optional module of a demonstration installation, so none opens empty';

    /** The first article seeded: when it is there, all of it is. */
    private const FIRST = 'demo-the-riverside-choral-society-at-one-hundred';

    public function handle(): int
    {
        $email = mb_strtolower(trim((string) config('workspace.demo_account.email')));
        $user = $email === '' ? null : User::where('email', $email)->first();
        if ($user === null) {
            $this->error('This is not a demonstration installation (RELARIC_DEMO_EMAIL and its account): nothing was added.');

            return self::FAILURE;
        }
        $institution = Institution::findOrFail($user->institution_id);
        // The marker is made inside the transaction, before the steps that follow it. A run that stopped between the two left
        // those steps undone, so they run again; each is safe to repeat (#47).
        $kept = Article::where(['institution_id' => $institution->id, 'slug' => self::FIRST])->exists();
        $records = RecordResource::where('institution_id', $institution->id)->whereNull('deleted_at')->orderBy('id')->limit(400)->get()
            ->filter(fn ($r) => EntityKinds::readable($user, $r))->values();
        if ($records->count() < 8) {
            $this->error('The demonstration holds fewer than eight descriptions: nothing was added.');

            return self::FAILURE;
        }
        // The notices are kept in the account; no mail leaves for an example.
        app()->instance(Outbox::class, new class extends Outbox
        {
            public function mail(User $to, WorkspaceMail $mail): bool
            {
                return false;
            }

            public function address(string $email, Mailable $mail, ?string $institutionId = null): bool
            {
                return false;
            }
        });
        auth()->login($user);
        if (! $kept) {
            DB::transaction(function () use ($user, $institution, $records) {
                $this->repatriation($user, $records);
                $this->heritage($user, $records);
                $this->shop($user, $institution, $records);
                $this->federation($user, $institution, $records);
                $this->preservation($user, $institution, $records);
                $this->site($user, $institution, $records);
                $this->threeD($user, $institution);
            });
        }
        // Made after the rest is kept: discoveries read the graph, and the catalogue is built by the queue.
        $this->scholarship($user, $institution, $records);
        $this->offline($user, $institution, $records);
        $this->info($kept ? 'The module examples were there already; the steps after them were finished.'
            : 'Added examples to every optional module. Take a new baseline (bin/demo-snapshot), or the next reset removes them.');

        return self::SUCCESS;
    }

    private function concept(string $scheme, string $notation): string
    {
        return Concept::where('iri', Vocab::BASE.$scheme.'/'.$notation)->valueOrFail('id');
    }

    private function repatriation(User $user, Collection $records): void
    {
        $claims = app(Claims::class);
        $dialogue = app(Dialogue::class);
        $first = $claims->register($records[0], ['claimant_community' => 'Riverside Valley Heritage Council (synthetic)', 'origin_place' => 'Riverside Valley',
            'evidence_summary' => 'Oral histories name the family who kept these papers before they were sold in 1962.', 'contact' => 'T. Mokoena (synthetic)',
            'contact_email' => 'claims@demo.invalid', 'notes' => 'Invented for the demonstration.'], $user);
        $claims->setStatus($first, 'under-review', 'The provenance file has been opened.', $user);
        $dialogue->post($first, 'Thank you for the claim. We have opened the provenance file and will write again within a month.', 'institution', 'shared', $user);
        $dialogue->post($first, 'Ask the conservator whether a digital return could come first.', 'institution', 'internal', $user);
        $second = $claims->register($records[1], ['claimant_community' => 'Descendants of the Marais family (synthetic)', 'origin_place' => 'Hillcrest',
            'evidence_summary' => 'A letter of 1931 promises the papers to the family.', 'contact' => 'E. Marais (synthetic)', 'contact_email' => 'marais@demo.invalid'], $user);
        $claims->setStatus($second, 'virtual-return', 'The family receives digital copies; the originals stay in the archive by agreement.', $user);
    }

    private function heritage(User $user, Collection $records): void
    {
        $at = app(Endangered::class);
        foreach ([[2, 'decay', 'high', 'flagged', 'Acidic paper is browning at the folds.'], [3, 'climate', 'critical', 'in-progress', 'Kept in a store that floods; digitising first.'],
            [4, 'digitisation-gap', 'medium', 'captured', 'Scanned in full in November.']] as [$i, $risk, $urgency, $status, $reason]) {
            $at->flag($records[$i], ['risk' => $risk, 'urgency' => $urgency, 'capture_status' => $status, 'reason' => $reason], $user);
        }
    }

    private function scholarship(User $user, Institution $institution, Collection $records): void
    {
        foreach ($records->take(6) as $record) {
            app(Scholarship::class)->persist($record, $user);
        }
        app(ResearchLeads::class)->generate($institution, 5, false, $user);
    }

    private function shop(User $user, Institution $institution, Collection $records): void
    {
        app(Shop::class)->settings($institution->id);
        $types = ProductType::where('institution_id', $institution->id)->orderBy('position')->get();
        foreach ([['20261201', 'completed', 'Naledi Khumalo (synthetic)', [[5, 0, 1, '150.00'], [6, 1, 2, '45.00']], -20],
            ['20261215', 'pending', 'Pieter Swart (synthetic)', [[7, 0, 1, '150.00']], -6]] as $n => [$day, $status, $name, $lines, $ago]) {
            $subtotal = array_sum(array_map(fn ($l) => $l[2] * (float) $l[3], $lines));
            $order = Order::create(['institution_id' => $institution->id, 'reference' => sprintf('ORD-%s-%04d', $day, $n + 1), 'user_id' => $user->id,
                'status_id' => $this->concept('order-status', $status), 'subtotal' => $subtotal, 'vat_amount' => round($subtotal * 0.15, 2), 'total' => round($subtotal * 1.15, 2),
                'currency' => 'ZAR', 'customer_name' => $name, 'customer_email' => 'order'.($n + 1).'@demo.invalid', 'notes' => 'An example order; no payment was made.',
                'completed_at' => $status === 'completed' ? now()->addDays($ago + 2) : null, 'created_at' => now()->addDays($ago)]);
            foreach ($lines as [$i, $type, $quantity, $price]) {
                $product = $types[$type] ?? $types->first();
                OrderItem::create(['order_id' => $order->id, 'record_resource_id' => $records[$i]->id, 'record_title' => EntityKinds::label($records[$i]),
                    'product_type_id' => $product?->id, 'product_name' => $product?->name ?? 'Digital copy', 'quantity' => $quantity, 'unit_price' => $price, 'line_total' => $quantity * (float) $price]);
            }
        }
    }

    private function federation(User $user, Institution $institution, Collection $records): void
    {
        $union = app(UnionCatalogue::class);
        $self = $union->self($institution);
        $other = $union->saveMember($institution, ['name' => 'Hillcrest Municipal Archives (synthetic)', 'base_url' => 'https://archives.demo.invalid',
            'contact' => 'archivist@demo.invalid', 'is_enabled' => false]);
        // A peer to search and harvest, switched off: it shows the settings and never connects.
        FederationPeer::create(['institution_id' => $institution->id, 'name' => 'Riverside University Library (synthetic)', 'type_id' => $this->concept('federation-peer-type', 'oai-pmh'),
            'base_url' => 'https://library.demo.invalid/oai', 'description' => 'An example peer; it is switched off and never contacted.', 'contact_email' => 'library@demo.invalid',
            'is_active' => false, 'search_enabled' => false, 'metadata_prefix' => 'oai_dc', 'harvest_interval_hours' => 24]);
        $loans = app(Loans::class);
        $loan = $loans->create($institution, ['requesting_member_id' => $other, 'holding_member_id' => $self->id, 'record_resource_id' => $records[2]->id,
            'purpose' => 'A centenary exhibition at the town hall.', 'needed_from' => now()->addDays(30)->toDateString(), 'needed_to' => now()->addDays(75)->toDateString()], $user);
        $loans->transition($loan, 'approved', 'Approved on condition of a climate-controlled case.', $user);
        $loans->create($institution, ['requesting_member_id' => $self->id, 'holding_member_id' => $other, 'item_ref' => 'HMA/COUNCIL/1938/4',
            'item_title' => 'Council minutes on building the town hall, 1938 (synthetic)', 'purpose' => 'To show beside the architect\'s drawings.'], $user);
    }

    private function preservation(User $user, Institution $institution, Collection $records): void
    {
        // History only: complete and failed jobs, which nothing polls.
        foreach ([[0, 'to-archivematica', 'complete', 'Store AIP', null, -30], [1, 'from-archivematica', 'complete', 'Upload DIP', null, -29],
            [3, 'to-archivematica', 'failed', 'Validate formats', 'One file has no format the policy accepts (an example failure).', -3]] as [$i, $direction, $status, $step, $error, $ago]) {
            ArchivematicaJob::create(['institution_id' => $institution->id, 'record_resource_id' => $records[$i]->id, 'direction_id' => $this->concept('archivematica-direction', $direction),
                'status_id' => $this->concept('archivematica-job-status', $status), 'name' => EntityKinds::label($records[$i]).' (example)', 'microservice' => $step,
                'error' => $error, 'user_id' => $user->id, 'created_at' => now()->addDays($ago)]);
        }
        // Drafts under DataCite's test prefix, never sent.
        foreach ([0, 2] as $n => $i) {
            RecordDoi::create(['institution_id' => $institution->id, 'record_resource_id' => $records[$i]->id, 'doi' => '10.5072/relaric-demo-'.($n + 1),
                'state_id' => $this->concept('doi-state', 'draft'), 'test' => true, 'minted_by_id' => $user->id]);
        }
        foreach ([['programmes-1951.pdf', 'item-created', 4, null], ['minutes-1962.pdf', 'item-created', 5, null], ['scan-0042.tif', 'failed', null, 'The file is not a TIFF it can read (an example failure).'],
            ['letters-batch.csv', 'awaiting-review', null, 'Waiting for an archivist to look at 12 rows.']] as [$name, $outcome, $i, $message]) {
            IntakeFile::create(['institution_id' => $institution->id, 'file_name' => $name, 'size_bytes' => 120000 + strlen($name) * 1000, 'outcome_id' => $this->concept('intake-outcome', $outcome),
                'record_resource_id' => $i === null ? null : $records[$i]->id, 'message' => $message, 'created_at' => now()->subDays(5)]);
        }
    }

    private function site(User $user, Institution $institution, Collection $records): void
    {
        $articles = app(Articles::class);
        $articles->save($institution, ['slug' => self::FIRST, 'title' => 'The Riverside Choral Society at one hundred', 'status' => 'published', 'author' => 'The archivist (synthetic)',
            'article_group' => 'News', 'excerpt' => 'A century of programmes, minutes and photographs, now described and linked.',
            'body' => "<p>The society's records tell who sang, what they sang and where. They are an invented example.</p>"], $user);
        $articles->save($institution, ['title' => 'How to read a relationship graph', 'status' => 'published', 'author' => 'The archivist (synthetic)', 'article_group' => 'Guides',
            'excerpt' => 'Each circle is a person, a body, a record or an activity; each line says how two of them are connected.',
            'body' => '<p>Start from the record in the middle, then follow one line at a time. The list beside the graph says the same in words.</p>'], $user);
        app(Webhooks::class)->save($institution->id, $user->id, ['name' => 'Tell the website when a record is published (example, switched off)', 'url' => 'https://example.org/relaric-demo-hook',
            'events' => ['published', 'withdrawn'], 'entity_kinds' => ['records'], 'is_active' => false]);
        $collections = app(CuratedCollections::class);
        $collection = $collections->save($institution, ['label' => 'Riverside in pictures', 'summary' => 'A curated set of the demonstration\'s images.', 'is_public' => true, 'behavior' => 'individuals'], null, $user);
        $withFiles = RecordResource::where('institution_id', $institution->id)->whereNull('deleted_at')->whereHas('instantiations')->orderBy('id')->limit(4)->get();
        foreach ($withFiles as $record) {
            $collections->add($collection, ['target' => $record->id], $user);
            app(Validation::class)->validate($record, $user);
        }
        $pages = app(LandingPages::class);
        $pages->seedStarter($pages->save($institution, ['name' => 'My work this week'], $user, null, $user), $user);
    }

    private function threeD(User $user, Institution $institution): void
    {
        $file = DigitalFile::where(['institution_id' => $institution->id, 'mime_type' => FileStore::MODEL])->orderBy('id')->first();
        if ($file === null) {
            return;
        }
        ModelSetting::updateOrCreate(['instantiation_id' => $file->instantiation_id], ['institution_id' => $institution->id, 'auto_rotate' => true, 'background_color' => '#10373E']);
        $views = app(ModelViews::class);
        $views->placeHotspot($file->instantiation, ['type' => 'detail', 'position_x' => 0, 'position_y' => 0.5, 'position_z' => 0, 'language' => 'en',
            'title' => 'The top', 'description' => 'An example note on the model.'], $user);
        $views->placeHotspot($file->instantiation, ['type' => 'damage', 'position_x' => 0.3, 'position_y' => 0, 'position_z' => 0.2, 'color' => '#C0392B', 'language' => 'en',
            'title' => 'A chip', 'description' => 'An example of damage noted for the conservator.'], $user);
    }

    private function offline(User $user, Institution $institution, Collection $records): void
    {
        $title = 'A catalogue to take to the reading circle';
        if (OfflineCatalogue::where(['institution_id' => $institution->id, 'title' => $title])->exists()) {
            return;
        }
        $unit = $records->first(fn ($r) => $r->parent_id === null) ?? $records[0];
        $catalogue = OfflineCatalogue::create(['institution_id' => $institution->id, 'user_id' => $user->id, 'title' => $title,
            'mode_id' => Concept::where('iri', Builder::MODES.'read-only')->valueOrFail('id'), 'status_id' => Concept::where('iri', Builder::STATUS.'pending')->valueOrFail('id'),
            'record_resource_id' => $unit->id, 'language' => 'en', 'include_files' => false, 'include_masters' => false]);
        $job = app(JobsService::class)->create($institution->id, 'offline-catalogue', __('Offline catalogue :title', ['title' => $catalogue->title]), $user, $catalogue);
        $catalogue->update(['background_job_id' => $job->id]);
        BuildOfflineCatalogue::dispatch($job->id, $catalogue->id);
    }
}
