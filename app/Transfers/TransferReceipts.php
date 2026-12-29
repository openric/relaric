<?php

// RelaRiC - transfer of the selected items only, receipt checked against the selection, and ingest
// (openric/relaric#64, twin of heratio#1855).
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// After Heratio's ahg-transfer ManifestPackager, TransferReceiptService, TransferIngestService and
// TransferReportService (heratio-2.0, v2.0.0-beta.4).
//
// A package holds the lines taken on, in Heratio's layout (format heratio-transfer-package/1):
//   manifest.json                     the offer, and per item its line number, reference, title, path and SHA-256
//   items/<reference>/metadata.json   the manifest line as offered
//   items/<reference>/files/...       the master files of the department's record, when the line names one here
// Each item's checksum is DirectoryHash over its folder; the package checksum is that of manifest.json.
//
// On arrival the archive compares what came with what was selected: missing items, unexpected items and failed
// checksums are listed, and the receipt cannot be closed while any of them has no recorded resolution. The items
// received then become the offer's accession, its CAAIS fields filled from the manifest (source and custodial history,
// rights, the physical and legal transfer events with the disposal authority), with one description for the transfer
// and one beneath it per item, each resulting from the accession (so its provenance is proposed, #55), the item's files
// kept as its instantiations, and an AIP of the whole.
// Changed: Heratio leaves a package as a folder on the server; here it is a tar.gz in the object store, and a package
// from a department elsewhere is uploaded as a tar, tar.gz or zip. Heratio's ingest describes the items without their
// files; here the received files become the items' instantiations.

namespace App\Transfers;

use App\Audit\AuditLog;
use App\Description\AccessionService;
use App\Description\DateService;
use App\Description\InstantiationService;
use App\Description\RecordService;
use App\Files\FileStore;
use App\Models\Institution;
use App\Models\TransferOffer;
use App\Models\TransferOfferLine;
use App\Models\TransferReceiptIssue;
use App\Models\User;
use App\Preservation\Packages;
use App\Proposals\ProposalService;
use App\Relations\RelationService;
use App\Rights\RightsService;
use App\Support\Vocab;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PharData;
use RuntimeException;
use ZipArchive;

class TransferReceipts
{
    public const PACKAGE_FORMAT = 'heratio-transfer-package/1';

    public function __construct(private FileStore $store) {}

    /** Package the lines taken on. Lines under query wait for a later transfer. */
    public function package(TransferOffer $offer, User $actor): TransferOffer
    {
        TransferOffers::mayActFor($actor, $offer->body) || throw ValidationException::withMessages(['offer' => __('You do not act for this transferring body.')]);
        $offer->state() === 'decided' || throw ValidationException::withMessages(['offer' => __('Only an offer whose selection has been sent can be packaged.')]);
        $lines = $this->taken($offer);
        $lines->isNotEmpty() || throw ValidationException::withMessages(['offer' => __('No line was taken on, so there is nothing to transfer.')]);

        $work = $this->tempDir();
        try {
            $name = DirectoryHash::safeName($offer->reference);
            $root = $work.'/'.$name;
            mkdir($root.'/items', 0700, true);
            [$items, $manifestItems] = [[], []];
            foreach ($lines as $line) {
                $key = DirectoryHash::safeName($line->reference);
                isset($items[$key]) && throw ValidationException::withMessages(['offer' => __('Two lines taken on share the reference :ref; give each line its own reference.', ['ref' => $line->reference])]);
                $dir = $root.'/items/'.$key;
                mkdir($dir, 0700, true);
                file_put_contents($dir.'/metadata.json', $this->json(['line_no' => $line->line_no, 'reference' => $line->reference, 'title' => $line->title,
                    'dates' => $line->date_range, 'extent' => $line->extent, 'format' => $line->format, 'disposal_authority' => $line->disposal_authority,
                    'schedule_code' => $line->schedule_code, 'access_restrictions' => $line->access_restrictions, 'condition' => $line->condition_note]
                    + ($line->source_metadata ? ['sharepoint' => $line->source_metadata] : [])));
                // From SharePoint, only the files of the lines taken on are copied now, each checked against what was offered.
                if ($offer->sharepoint_connection_id && $line->source_item_id) {
                    app(SharePoint::class)->copy($offer, $line, $dir.'/files');
                }
                foreach ($line->sourceRecord?->instantiations()->whereNull('deleted_at')->with('files.use')->get()->flatMap->files->filter(fn ($f) => $f->use->notation === 'master') ?? [] as $file) {
                    $from = $this->store->path($file->storage_path);
                    if (is_file($from)) {
                        @mkdir($dir.'/files', 0700, true);
                        copy($from, $dir.'/files/'.DirectoryHash::safeName((string) $file->original_name));
                    }
                }
                $items[$key] = ['line' => $line, 'sha256' => DirectoryHash::of($dir)];
                $manifestItems[] = ['line_no' => $line->line_no, 'reference' => $line->reference, 'title' => $line->title, 'path' => 'items/'.$key, 'sha256' => $items[$key]['sha256']];
            }
            file_put_contents($root.'/manifest.json', $this->json(['format' => self::PACKAGE_FORMAT, 'offer' => $offer->reference, 'external_reference' => $offer->external_reference,
                'title' => $offer->title, 'created' => now()->toIso8601String(), 'items' => $manifestItems]));
            $sha = hash_file('sha256', $root.'/manifest.json');
            $tar = new PharData($work.'/'.$name.'.tar');
            $tar->buildFromDirectory($work, '#/'.preg_quote($name, '#').'/#');
            $tar->compress(\Phar::GZ);
            $kept = $this->store->ingest($offer->institution_id, $work.'/'.$name.'.tar.gz');
        } finally {
            $this->remove($work);
        }

        DB::transaction(fn () => AuditLog::actingAs($actor, function () use ($offer, $items, $kept, $sha) {
            foreach ($items as $key => $item) {
                $item['line']->update(['package_key' => $key, 'package_sha256' => $item['sha256']]);
            }
            $offer->update(['status_id' => TransferOffers::concept('transfer-offer-status', 'packaged')->id, 'package_path' => $kept['storage_path'], 'package_sha256' => $sha, 'packaged_at' => now()]);
        }));

        return $offer->fresh();
    }

    /** The package built here, for the department to send or keep. */
    public function packageFile(TransferOffer $offer): ?string
    {
        return $offer->package_path ? $this->store->path($offer->package_path) : null;
    }

    public function markTransmitted(TransferOffer $offer, User $actor): void
    {
        TransferOffers::mayActFor($actor, $offer->body) || throw ValidationException::withMessages(['offer' => __('You do not act for this transferring body.')]);
        $offer->state() === 'packaged' || throw ValidationException::withMessages(['offer' => __('Only a packaged transfer can be marked as sent.')]);
        AuditLog::actingAs($actor, fn () => $offer->update(['status_id' => TransferOffers::concept('transfer-offer-status', 'transmitted')->id, 'transmitted_at' => now()]));
    }

    /**
     * Check what arrived against the selection and record the receipt: the package uploaded (a tar, tar.gz or zip, as
     * Heratio or another system sends it) or, with none, the one built here. Returns the issues found.
     *
     * @return Collection<int, TransferReceiptIssue>
     */
    public function receive(TransferOffer $offer, ?string $upload, ?string $uploadName, User $actor): Collection
    {
        TransferOffers::isStaff($actor) || throw ValidationException::withMessages(['offer' => __('Only the archive records a receipt.')]);
        $offer->state() === 'received' || $offer->state() === 'packaged' || $offer->state() === 'transmitted' || $offer->state() === 'decided'
            || throw ValidationException::withMessages(['offer' => __('This transfer is not waiting to be received.')]);
        $upload !== null || $offer->package_path !== null || throw ValidationException::withMessages(['package' => __('Upload the package the department sent.')]);
        $kept = $upload !== null ? $this->store->ingest($offer->institution_id, $upload) : null;
        $work = $this->tempDir();
        try {
            $received = $this->verify($this->unpack($kept ? $this->store->path($kept['storage_path']) : $this->packageFile($offer), $uploadName ?? 'package.tar.gz', $work));
        } finally {
            $this->remove($work);
        }
        [$received, $listed] = $received;
        $expected = $this->taken($offer)->keyBy(fn (TransferOfferLine $l) => $l->package_key ?: DirectoryHash::safeName($l->reference));
        $kind = fn (string $k) => TransferOffers::concept('transfer-receipt-issue', $k)->id;

        DB::transaction(fn () => AuditLog::actingAs($actor, function () use ($offer, $received, $listed, $expected, $kind, $kept, $actor) {
            $offer->issues()->whereNull('resolved_at')->delete();
            $issue = fn (array $row) => $offer->issues()->create($row + ['created_at' => now()]);
            foreach ($expected as $key => $line) {
                if (! array_key_exists($key, $received)) {
                    $issue(['line_id' => $line->id, 'reference' => $line->reference, 'kind_id' => $kind('missing'), 'expected_sha256' => $line->package_sha256]);
                } elseif (($sha = $line->package_sha256 ?: ($listed[$key] ?? null)) && ! hash_equals((string) $sha, (string) $received[$key])) {
                    // Packaged here, the line's own checksum; packaged elsewhere, the one the package's manifest lists.
                    $issue(['line_id' => $line->id, 'reference' => $line->reference, 'kind_id' => $kind('checksum'), 'expected_sha256' => $sha, 'received_sha256' => $received[$key]]);
                }
            }
            foreach (array_diff_key($received, $expected->all()) as $key => $sha) {
                $issue(['reference' => (string) $key, 'kind_id' => $kind('unexpected'), 'received_sha256' => $sha]);
            }
            $offer->update(['status_id' => TransferOffers::concept('transfer-offer-status', 'received')->id, 'received_by_id' => $actor->id, 'received_at' => now()]
                + ($kept ? ['package_path' => $kept['storage_path'], 'package_sha256' => $offer->package_sha256 ?? $kept['sha256']] : []));
        }));

        return $offer->issues()->with('kind')->get();
    }

    public function resolveIssue(TransferReceiptIssue $issue, string $resolution, User $actor): void
    {
        TransferOffers::isStaff($actor) || throw ValidationException::withMessages(['resolution' => __('Only the archive records a receipt.')]);
        trim($resolution) !== '' || throw ValidationException::withMessages(['resolution' => __('Record how the discrepancy was resolved.')]);
        AuditLog::actingAs($actor, fn () => $issue->update(['resolution' => mb_substr(trim($resolution), 0, 20000), 'resolved_by_id' => $actor->id, 'resolved_at' => now()]));
    }

    /** Close the receipt. Refused while any discrepancy has no recorded resolution. */
    public function closeReceipt(TransferOffer $offer, User $actor): void
    {
        TransferOffers::isStaff($actor) || throw ValidationException::withMessages(['offer' => __('Only the archive records a receipt.')]);
        $offer->state() === 'received' || throw ValidationException::withMessages(['offer' => __('Record the receipt before closing it.')]);
        $open = $offer->issues()->whereNull('resolved_at')->pluck('reference')->all();
        $open === [] || throw ValidationException::withMessages(['receipt' => __('The receipt cannot be closed while discrepancies are unresolved: :refs. Record a resolution for each.', ['refs' => implode(', ', $open)])]);
        AuditLog::actingAs($actor, fn () => $offer->update(['status_id' => TransferOffers::concept('transfer-offer-status', 'receipt_closed')->id,
            'receipt_closed_by_id' => $actor->id, 'receipt_closed_at' => now()]));
    }

    /** The received items as the offer's accession, their descriptions and files, and an AIP. */
    public function ingest(TransferOffer $offer, User $actor): TransferOffer
    {
        TransferOffers::isStaff($actor) || throw ValidationException::withMessages(['offer' => __('Only the archive ingests a transfer.')]);
        $actor->may('create', 'description') || throw ValidationException::withMessages(['offer' => __('Ingest makes descriptions; your account may not create them.')]);
        $offer->state() === 'receipt_closed' || throw ValidationException::withMessages(['offer' => __('Close the receipt before ingesting.')]);
        $accession = $offer->accession ?? throw ValidationException::withMessages(['offer' => __('The offer has lost its accession.')]);
        $repository = $offer->destination?->repository ?? $accession->repository
            ?? throw ValidationException::withMessages(['offer' => __('Set the repository of the destination :name, or of accession :number, before ingesting.', ['name' => $offer->destination?->name ?? '-', 'number' => $accession->number()])]);
        $notReceived = $offer->issues()->whereHas('kind', fn ($q) => $q->where('notation', 'missing'))->pluck('line_id')->all();
        $lines = $this->taken($offer)->reject(fn (TransferOfferLine $l) => in_array($l->id, $notReceived, true))->values();
        $lines->isNotEmpty() || throw ValidationException::withMessages(['offer' => __('No selected item was received, so there is nothing to ingest.')]);
        $institution = Institution::findOrFail($offer->institution_id);

        $work = $this->tempDir();
        try {
            $folder = $offer->package_path ? $this->unpack($this->packageFile($offer), 'package.tar.gz', $work) : null;
            $parent = DB::transaction(fn () => AuditLog::actingAs($actor, function () use ($offer, $accession, $repository, $lines, $institution, $folder, $actor) {
                $this->fillAccession($offer, $accession, $lines, $actor);
                $records = app(RecordService::class);
                $parent = $records->create($institution, Vocab::BASE.'level-of-description/series', (string) $offer->title, 'en', null, $repository, $offer->reference, $actor);
                if ($offer->description) {
                    $records->describe($parent, ['scope-and-content' => $offer->description], 'en', $actor);
                }
                $this->result($accession, $parent, $actor);
                foreach ($lines as $line) {
                    $child = $records->create($institution, Vocab::BASE.'level-of-description/file', (string) $line->title, 'en', $parent, $repository, $line->reference, $actor);
                    $values = array_filter(['extent' => $line->extent, 'conditions-governing-access' => $line->access_restrictions, 'physical-characteristics' => $line->condition_note]);
                    if ($values !== []) {
                        $records->describe($child, $values, 'en', $actor);
                    }
                    if ($line->date_range) {
                        app(DateService::class)->add($child, ['property' => 'creation', 'expressed' => $line->date_range, 'language' => 'en'], $actor);
                    }
                    foreach ($folder ? glob($folder.'/items/'.($line->package_key ?: DirectoryHash::safeName($line->reference)).'/files/*') ?: [] : [] as $file) {
                        if (is_file($file)) {
                            app(InstantiationService::class)->upload($child, $file, basename($file), 'en', null, null, 'online', $actor);
                        }
                    }
                    $this->result($accession, $child, $actor);
                    // SharePoint's description of an item is offered to its description, to accept or not.
                    if ($fields = SharePoint::proposals($line)) {
                        app(ProposalService::class)->propose($child, $actor, null, ['source' => 'sharepoint', 'fields' => $fields]);
                    }
                    $line->update(['record_resource_id' => $child->id]);
                }
                $offer->update(['record_resource_id' => $parent->id]);

                return $parent;
            }));
        } finally {
            $this->remove($work);
        }
        // The AIP is built from what is now described; the transfer is ingested even if it cannot be built, and says so.
        $package = null;
        try {
            $package = app(Packages::class)->build($parent->fresh(), 'aip', $actor, ['include_descendants' => true, 'originator' => $offer->body->name,
                'submission_agreement' => $offer->reference, 'description' => __('Transfer offer :ref from :body', ['ref' => $offer->reference, 'body' => $offer->body->name])]);
        } catch (\Throwable $e) {
            report($e);
        }
        AuditLog::actingAs($actor, fn () => $offer->update(['status_id' => TransferOffers::concept('transfer-offer-status', 'ingested')->id, 'package_id' => $package?->id,
            'ingested_by_id' => $actor->id, 'ingested_at' => now()]));

        return $offer->fresh();
    }

    /** Offers by body and status, take-on rate, reasons for not taking on, transfers overdue, receipts with discrepancies. */
    public function report(string $institutionId): array
    {
        $offers = TransferOffer::where('transfer_offers.institution_id', $institutionId);
        $lines = DB::table('transfer_offer_lines as l')->join('transfer_offers as o', 'o.id', '=', 'l.offer_id')->join('concepts as d', 'd.id', '=', 'l.decision_id')
            ->where('o.institution_id', $institutionId);

        return [
            'by_body' => (clone $offers)->join('transfer_bodies as b', 'b.id', '=', 'transfer_offers.body_id')->join('concepts as s', 's.id', '=', 'transfer_offers.status_id')
                ->groupBy('b.name', 's.notation')->orderBy('b.name')->selectRaw('b.name as body, s.notation as status, count(*) as n')->get(),
            'decided' => (clone $lines)->groupBy('d.notation')->selectRaw('d.notation, count(*) as n')->pluck('n', 'notation')->all(),
            'reason_counts' => (clone $lines)->join('concepts as r', 'r.id', '=', 'l.reason_id')->groupBy('r.notation')->orderByRaw('count(*) desc')->selectRaw('r.notation, count(*) as n')->pluck('n', 'notation')->all(),
            'overdue' => (clone $offers)->whereHas('status', fn ($q) => $q->whereIn('notation', ['decided', 'packaged']))->whereDate('transfer_due', '<', now()->toDateString())->with('body')->orderBy('transfer_due')->get(),
            'discrepancies' => (clone $offers)->whereHas('issues')->withCount(['issues', 'issues as open_issues_count' => fn ($q) => $q->whereNull('resolved_at')])->with('body', 'status')->orderByDesc('received_at')->get(),
        ];
    }

    /** CAAIS fields from the manifest: custodial history (2.2), scope (3.1), extent (3.2), appraisal, the transfer events (5.1) and rights (4.2). */
    private function fillAccession(TransferOffer $offer, $accession, Collection $lines, User $actor): void
    {
        $accessions = app(AccessionService::class);
        $total = $offer->lines()->count();
        $accessions->describe($accession, array_filter([
            'accession-archival-history' => $offer->custodial_history
                ?: __('Created and kept by :body until transferred to :dest under transfer offer :ref.', ['body' => $offer->body->name, 'dest' => $offer->destination?->name ?? __('the archive'), 'ref' => $offer->reference]),
            'accession-scope-and-content' => trim(($offer->description ? $offer->description."\n\n" : '').$lines->map(fn ($l) => $l->reference.' - '.$l->title)->implode("\n")),
            'accession-received-extent-units' => $lines->map(fn ($l) => $l->extent ? $l->reference.': '.$l->extent : null)->filter()->implode('; ') ?: null,
            'accession-appraisal' => __('Selected item by item from a manifest of :total lines; :n taken on and received.', ['total' => $total, 'n' => $lines->count()]),
        ]), 'en', $actor);
        $authority = $offer->disposal_authority ?: $lines->pluck('disposal_authority')->filter()->unique()->implode(', ');
        $accessions->addRow($accession, 'events', ['event_type' => 'physical-transfer', 'date' => $offer->received_at?->toDateString() ?? now()->toDateString(), 'agent' => $offer->body->name,
            'note' => __('Transfer :ref, package SHA-256 :sha', ['ref' => $offer->reference, 'sha' => $offer->package_sha256 ?? '-'])], $actor);
        $accessions->addRow($accession, 'events', ['event_type' => 'legal-transfer', 'date' => now()->toDateString(), 'agent' => $offer->destination?->name ?? $offer->body->name,
            'note' => $authority !== '' ? __('Disposal authority: :a', ['a' => $authority]) : null], $actor);
        $restrictions = $lines->map(fn ($l) => $l->access_restrictions ? $l->reference.': '.$l->access_restrictions : null)->filter()->implode("\n");
        if (($note = trim(($offer->rights_statement ?? '')."\n".$restrictions)) !== '') {
            app(RightsService::class)->add($accession, ['basis' => 'other', 'note' => $note, 'note_language' => 'en'], $actor);
        }
    }

    private function result($accession, $record, User $actor): void
    {
        app(RelationService::class)->create($accession, 'result', $record, [], $actor);
        app(AccessionService::class)->proposeProvenance($accession, $record, $actor);
    }

    /** @return Collection<int, TransferOfferLine> */
    private function taken(TransferOffer $offer): Collection
    {
        return $offer->lines()->whereHas('decision', fn ($q) => $q->where('notation', 'take'))->with('sourceRecord')->get();
    }

    /**
     * For a package unpacked at $root: item folder name => checksum as found, and item folder name => checksum as its
     * manifest.json lists it.
     *
     * @return array{0: array<string, string>, 1: array<string, string>}
     */
    private function verify(string $root): array
    {
        is_dir($root.'/items') || throw ValidationException::withMessages(['package' => __('That is not a transfer package: it has no items folder.')]);
        $found = [];
        foreach (glob($root.'/items/*', GLOB_ONLYDIR) ?: [] as $dir) {
            $found[basename($dir)] = DirectoryHash::of($dir);
        }
        $listed = [];
        $manifest = is_file($root.'/manifest.json') ? json_decode((string) file_get_contents($root.'/manifest.json'), true) : null;
        foreach (is_array($manifest['items'] ?? null) ? $manifest['items'] : [] as $item) {
            if (is_array($item) && is_string($item['path'] ?? null) && is_string($item['sha256'] ?? null) && preg_match('/^[0-9a-f]{64}$/', $item['sha256'])) {
                $listed[basename($item['path'])] = $item['sha256'];
            }
        }

        return [$found, $listed];
    }

    /**
     * Unpack a package into $work and return the folder that holds items/: the archive itself may hold it or one
     * folder may. Entries naming a path outside the folder, or more than four times the upload limit in all, are refused.
     */
    private function unpack(string $archive, string $name, string $work): string
    {
        $limit = (int) config('workspace.max_upload_megabytes') * 1024 * 1024 * 4;
        $bad = fn (string $entry) => $entry === '' || str_starts_with($entry, '/') || str_contains($entry, "\0") || in_array('..', explode('/', str_replace('\\', '/', $entry)), true);
        $dest = $work.'/unpacked';
        mkdir($dest, 0700, true);
        if (str_ends_with(strtolower($name), '.zip')) {
            $zip = new ZipArchive;
            $zip->open($archive) === true || throw ValidationException::withMessages(['package' => __('The package could not be opened.')]);
            $size = 0;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = $zip->statIndex($i);
                $size += $stat['size'];
                ($bad($stat['name']) || $size > $limit) && throw ValidationException::withMessages(['package' => __('The package names a path outside itself or is too large.')]);
            }
            $zip->extractTo($dest);
            $zip->close();
        } else {
            try {
                $link = $work.'/package'.(preg_match('/\.(tgz|gz)$/i', $name) || ! str_ends_with(strtolower($name), '.tar') ? '.tar.gz' : '.tar');
                copy($archive, $link);
                $tar = new PharData($link);
                $size = 0;
                foreach (new \RecursiveIteratorIterator($tar) as $entry) {
                    $relative = substr($entry->getPathname(), strlen('phar://'.$link.'/'));
                    $size += $entry->getSize();
                    ($bad($relative) || $entry->isLink() || $size > $limit) && throw ValidationException::withMessages(['package' => __('The package names a path outside itself or is too large.')]);
                }
                $tar->extractTo($dest, null, true);
            } catch (\UnexpectedValueException|\PharException|RuntimeException $e) {
                throw ValidationException::withMessages(['package' => __('The package could not be opened.')]);
            }
        }
        if (is_dir($dest.'/items')) {
            return $dest;
        }
        $folders = glob($dest.'/*', GLOB_ONLYDIR) ?: [];

        return count($folders) === 1 ? $folders[0] : $dest;
    }

    private function tempDir(): string
    {
        $dir = sys_get_temp_dir().'/relaric-transfer-'.Str::random(16);
        mkdir($dir, 0700, true);

        return $dir;
    }

    private function remove(string $dir): void
    {
        if (is_dir($dir)) {
            exec('rm -rf '.escapeshellarg($dir));
        }
    }

    private function json(array $data): string
    {
        return json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
