<?php

// RelaRiC - depth maps for the depth pop-out (openric/relaric#67, after Heratio's DepthMapService, DepthEligibility and
// DepthSettings, heratio#1857). A photograph's depth map is made by a monocular depth model through the AI gateway, in
// GPU hours only, recorded with its model, version and licence in the chained log of inferences, and kept beside the
// image; a model whose licence does not allow commercial use is refused and its map not stored. Documents, text-heavy
// images and restricted records are never sent. An archivist accepts the effect, switches it off or uploads a map by hand;
// a reader sees the Depth view only where the reader may have the image's reference copy.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Ai;

use App\Description\InstantiationService;
use App\Jobs\ReadPageText;
use App\Models\AiSetting;
use App\Models\Concept;
use App\Models\DepthMap;
use App\Models\DigitalFile;
use App\Models\Instantiation;
use App\Models\Institution;
use App\Models\RecordResource;
use App\Models\User;
use App\Privacy\Screening;
use App\Rights\Clearances;
use App\Rights\CommunityProtocols;
use App\Rights\Embargoes;
use App\Support\Modules;
use App\Support\Vocab;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class DepthMaps
{
    public const STATUS = Vocab::BASE.'depth-map-status/';

    public const REVIEW = Vocab::BASE.'depth-review/';

    /** The record types that mark a document, a map or a drawing, never given depth by default (Heratio's exclude terms). */
    public const DOCUMENT_TYPES = ['text', 'textual-record', 'cartographic', 'cartographic-material', 'architectural-drawing', 'technical-drawing', 'notated-music'];

    /** The image types the gateway reads. */
    private const SENDABLE = ['image/jpeg', 'image/png', 'image/webp'];

    public function __construct(private Gateway $gateway, private InstantiationService $instantiations) {}

    public function settings(string $institutionId): AiSetting
    {
        return $this->gateway->settings($institutionId);
    }

    /** @return list<string> the licences, as lower-case SPDX ids, a depth model may have */
    public function licences(AiSetting $settings): array
    {
        return array_values(array_filter(array_map(fn ($l) => strtolower(trim($l)), explode(',', $settings->depth_allowed_licences ?: (string) config('workspace.depth.licences')))));
    }

    /** May GPU work run now? 06:00 to 18:00 South African time only: the GPUs are off at night. */
    public static function gpuHours(?CarbonImmutable $at = null): bool
    {
        $hour = (int) ($at ?? CarbonImmutable::now())->setTimezone('Africa/Johannesburg')->format('G');

        return $hour >= 6 && $hour < 18;
    }

    public function forInstantiation(Instantiation $instantiation): ?DepthMap
    {
        return DepthMap::where('instantiation_id', $instantiation->id)->with('status', 'review')->first();
    }

    /** The image a depth map is made from and shown over: the reference copy, else a raster master. */
    public function image(Instantiation $instantiation): ?DigitalFile
    {
        return ReadPageText::image($instantiation);
    }

    /** Why the image looks like a document, or null: recognised text over the threshold, or a document, map or drawing type. */
    public function documentReason(Instantiation $instantiation): ?string
    {
        $threshold = $this->settings($instantiation->institution_id)->depth_text_threshold ?? 200;
        $text = mb_strlen((string) $instantiation->descriptionValues()->whereHas('element', fn ($q) => $q->where('iri', Vocab::element('instantiation-transcript')))->pluck('value')->join(''));
        if ($threshold > 0 && $text > $threshold) {
            return __('Text-heavy image (:n characters of transcript).', ['n' => $text]);
        }
        $type = $instantiation->record->resourceTypes()->with('type')->get()->map(fn ($t) => $t->type)->first(fn ($c) => in_array($c?->notation, self::DOCUMENT_TYPES, true));

        return $type ? __('Excluded as a document (":name").', ['name' => $type->label(Vocab::languages())]) : null;
    }

    /** Why the effect is not for this image, or null: the archivist's choice first, then the document rule. */
    public function excluded(Instantiation $instantiation, ?DepthMap $map): ?string
    {
        return match ($map?->include_override) {
            true => null,
            false => __('An archivist excluded this image.'),
            default => $this->documentReason($instantiation),
        };
    }

    /** Why the record may not be sent to a model: what withholds its files from the public withholds them from the gateway. */
    public function restriction(RecordResource $record): ?string
    {
        return match (true) {
            app(CommunityProtocols::class)->withholds($record) => __('The record is under a community protocol.'),
            ! app(Embargoes::class)->allows(null, $record, 'reference') => __('The record\'s files are under an embargo.'),
            ! app(Clearances::class)->allows(null, $record, 'read') => __('The record is classified.'),
            app(Screening::class)->withholds(null, $record) => __('The files wait for privacy screening.'),
            default => null,
        };
    }

    /** Why the image may not be sent to the gateway now, or null. */
    public function sendRefusal(Instantiation $instantiation, ?DepthMap $map = null): ?string
    {
        $settings = $this->settings($instantiation->institution_id);
        if (! Modules::on('depth') || ! $settings->depth_enabled || ! $settings->depth_ai_enabled) {
            return __('Depth maps through AI are switched off.');
        }
        if ($why = $this->gateway->refusal($instantiation->institution_id, 'depth')) {
            return $why;
        }
        $file = $this->image($instantiation);
        if ($file === null || ! in_array($file->mime_type, self::SENDABLE, true)) {
            return __('No JPEG, PNG or WebP copy of the image.');
        }

        return $this->restriction($instantiation->record) ?? $this->excluded($instantiation, $map);
    }

    /**
     * Put an image in the queue; one that may not be sent is skipped with its reason, and a map already made is kept.
     *
     * @return array{queued: bool, reason: ?string, map: DepthMap}
     */
    public function queue(Instantiation $instantiation, ?User $user, ?string $batch = null): array
    {
        $map = $this->forInstantiation($instantiation);
        $reason = $this->sendRefusal($instantiation, $map);
        if ($reason !== null && $map?->hasStatus('ready')) {
            return ['queued' => false, 'reason' => $reason, 'map' => $map];
        }
        $map = $this->save($instantiation, $map, ['status_id' => $this->concept(self::STATUS, $reason ? 'skipped' : 'queued'), 'error' => $reason ? Str::limit($reason, 1000, '') : null,
            'batch' => $batch, 'requested_by_id' => $user?->id]);

        return ['queued' => $reason === null, 'reason' => $reason, 'map' => $map];
    }

    /**
     * Every image of a unit and of the units inside it, queued as one batch.
     *
     * @return array{queued: int, skipped: int, batch: string}
     */
    public function queueUnit(RecordResource $unit, ?User $user): array
    {
        $batch = 'b-'.now()->format('YmdHis').'-'.Str::lower(Str::random(4));
        $counts = ['queued' => 0, 'skipped' => 0, 'batch' => $batch];
        Instantiation::whereIn('record_resource_id', [$unit->id, ...$unit->descendantIds()])->whereNull('deleted_at')->with('files.use', 'record')
            ->each(function (Instantiation $instantiation) use ($user, $batch, &$counts) {
                if ($this->image($instantiation) !== null) {
                    $counts[$this->queue($instantiation, $user, $batch)['queued'] ? 'queued' : 'skipped']++;
                }
            });

        return $counts;
    }

    /**
     * Make the queued maps of an institution, in GPU hours, until the limit or until the gateway does not answer (the
     * rest stay queued for the next run, so nothing is lost while the gateway's depth route is missing).
     *
     * @return array{ready: int, failed: int, skipped: int, unavailable: ?string, night: bool}
     */
    public function process(Institution $institution, int $limit, ?string $batch = null): array
    {
        $counts = ['ready' => 0, 'failed' => 0, 'skipped' => 0, 'unavailable' => null, 'night' => ! self::gpuHours()];
        if ($counts['night']) {
            return $counts;
        }
        $queued = DepthMap::where('institution_id', $institution->id)->where('status_id', $this->concept(self::STATUS, 'queued'))
            ->when($batch, fn ($q) => $q->where('batch', $batch))->orderBy('created_at')->limit(max(1, $limit))->get();
        foreach ($queued as $map) {
            $outcome = $this->generate($map);
            if (str_starts_with($outcome, 'unavailable:')) {
                $counts['unavailable'] = substr($outcome, 12);
                break;
            }
            $counts[$outcome]++;
        }

        return $counts;
    }

    /** Make one map: 'ready', 'failed', 'skipped', or 'unavailable:' and why, when it stays queued. */
    public function generate(DepthMap $map): string
    {
        $instantiation = $map->instantiation()->with('files.use', 'record')->first();
        if ($instantiation === null || $instantiation->deleted_at !== null) {
            $map->update(['status_id' => $this->concept(self::STATUS, 'skipped'), 'error' => __('The image is gone.')]);

            return 'skipped';
        }
        if ($why = $this->sendRefusal($instantiation, $map)) {
            $map->update(['status_id' => $this->concept(self::STATUS, 'skipped'), 'error' => Str::limit($why, 1000, '')]);

            return 'skipped';
        }
        $file = $this->image($instantiation);
        $path = $this->instantiations->path($file);
        if (! is_readable($path) || filesize($path) > (int) config('workspace.depth.max_source_bytes')) {
            return $this->failed($map, __('No readable copy of the image under 25 MB.'));
        }
        $bytes = (string) file_get_contents($path);
        $settings = $this->settings($instantiation->institution_id);
        $model = $settings->depth_model ?: (string) config('workspace.depth.model');
        try {
            $call = $this->gateway->call(Institution::findOrFail($instantiation->institution_id), 'depth', (string) config('workspace.depth.gateway_path'),
                ['image' => base64_encode($bytes), 'filename' => $file->original_name, 'model' => $model, 'output' => 'png'],
                ['subject' => $instantiation, 'field' => 'depth-map', 'user' => $map->requested_by_id ? User::find($map->requested_by_id) : null, 'input' => $bytes,
                    'input_excerpt' => 'image: '.$file->original_name, 'model' => $model],
                function (array $answer) use ($model) {
                    $png = base64_decode((string) ($answer['depth_png'] ?? ''), true);
                    $png !== false && is_array(@getimagesizefromstring($png)) || throw new \InvalidArgumentException('no depth_png');
                    $licence = strtolower(trim((string) ($answer['licence'] ?? '')));

                    // The map itself stays out of the log: its hash and a line about it are what is kept.
                    return ['output' => 'depth map '.hash('sha256', $png).' (licence '.($licence ?: 'none').')', 'model' => (string) ($answer['model'] ?? $model),
                        'model_version' => (string) ($answer['model_version'] ?? 'unknown'), 'licence' => $licence, 'png' => $png, 'details' => ['licence' => $licence]];
                });
        } catch (AiUnavailable $e) {
            $map->update(['error' => Str::limit($e->getMessage(), 1000, '')]);

            return 'unavailable:'.$e->getMessage();
        }
        $read = $call['read'];
        if (! in_array($read['licence'], $this->licences($settings), true)) {
            return $this->failed($map, __('The model ":model" reported the licence ":licence", which is not on the allowed list for commercial use. The map was not stored.',
                ['model' => $read['model'], 'licence' => $read['licence'] ?: __('none')]));
        }
        $this->store($map, $read['png']);
        $map->update(['status_id' => $this->concept(self::STATUS, 'ready'), 'review_id' => $this->concept(self::REVIEW, ($settings->depth_require_review ?? true) ? 'pending' : 'accepted'),
            'manual' => false, 'model' => $read['model'], 'model_version' => $read['model_version'], 'model_licence' => $read['licence'], 'inference_id' => $call['inference']->id,
            'error' => null, 'attempts' => $map->attempts + 1, 'generated_at' => now(), 'reviewed_by_id' => null, 'reviewed_at' => null]);

        return 'ready';
    }

    /** A depth map drawn or made elsewhere, uploaded by an archivist: shown without review, with no model. */
    public function upload(Instantiation $instantiation, UploadedFile $upload, User $user): ?DepthMap
    {
        $image = @imagecreatefromstring((string) file_get_contents($upload->getRealPath()));
        if (! $image) {
            return null;
        }
        ob_start();
        imagepng($image, null, 6);
        $png = (string) ob_get_clean();
        $map = $this->save($instantiation, $this->forInstantiation($instantiation), ['status_id' => $this->concept(self::STATUS, 'ready'), 'manual' => true, 'model' => null,
            'model_version' => null, 'model_licence' => null, 'inference_id' => null, 'error' => null, 'requested_by_id' => $user->id, 'generated_at' => now()]);
        $this->store($map, $png);

        return $this->review($map, 'accept', $user);
    }

    /** An archivist's decision: accept, switch-off, reset, include (although it looks like a document) or exclude. */
    public function review(DepthMap $map, string $action, User $user): DepthMap
    {
        $map->update(match ($action) {
            'accept' => ['review_id' => $this->concept(self::REVIEW, 'accepted'), 'reviewed_by_id' => $user->id, 'reviewed_at' => now()],
            'switch-off' => ['review_id' => $this->concept(self::REVIEW, 'switched-off'), 'reviewed_by_id' => $user->id, 'reviewed_at' => now()],
            'reset' => ['review_id' => $this->concept(self::REVIEW, 'pending'), 'reviewed_by_id' => null, 'reviewed_at' => null],
            'include' => ['include_override' => true],
            'exclude' => ['include_override' => false],
        });

        return $map->fresh(['status', 'review']);
    }

    public function delete(DepthMap $map): void
    {
        if ($map->storage_path && is_file($this->path($map))) {
            File::delete($this->path($map));
        }
        $map->delete();
    }

    public function path(DepthMap $map): string
    {
        return rtrim((string) config('workspace.depth.path'), '/').'/'.$map->storage_path;
    }

    /** Is the effect shown, as far as review goes: ready, not switched off, and accepted, uploaded, or review not asked for. */
    public function shown(DepthMap $map): bool
    {
        if (! $map->hasStatus('ready') || ! $map->storage_path || $map->review?->notation === 'switched-off') {
            return false;
        }

        return $map->review?->notation === 'accepted' || $map->manual || ! ($this->settings($map->institution_id)->depth_require_review ?? true);
    }

    /** The map a reader (or, with none, the public) may see over the image, or null; staff preview passes $preview. */
    public function viewable(Instantiation $instantiation, ?User $reader, bool $preview = false): ?DepthMap
    {
        if (! Modules::on('depth') || (! $preview && ! $this->settings($instantiation->institution_id)->depth_enabled)) {
            return null;
        }
        $map = $this->forInstantiation($instantiation);
        if ($map === null || ! $map->hasStatus('ready') || ! $map->storage_path || ! $this->instantiations->textDeliverable($reader, $instantiation)) {
            return null;
        }

        return $preview || ($this->shown($map) && $this->excluded($instantiation, $map) === null) ? $map : null;
    }

    private function failed(DepthMap $map, string $why): string
    {
        $map->update(['status_id' => $this->concept(self::STATUS, 'failed'), 'error' => Str::limit($why, 1000, ''), 'attempts' => $map->attempts + 1]);

        return 'failed';
    }

    private function store(DepthMap $map, string $png): void
    {
        $info = getimagesizefromstring($png);
        $relative = $map->institution_id.'/'.$map->id.'.png';
        File::ensureDirectoryExists(dirname(rtrim((string) config('workspace.depth.path'), '/').'/'.$relative));
        File::put(rtrim((string) config('workspace.depth.path'), '/').'/'.$relative, $png);
        $map->update(['storage_path' => $relative, 'width' => (int) $info[0], 'height' => (int) $info[1], 'checksum' => hash('sha256', $png)]);
    }

    private function save(Instantiation $instantiation, ?DepthMap $map, array $data): DepthMap
    {
        $map ??= new DepthMap(['institution_id' => $instantiation->institution_id, 'instantiation_id' => $instantiation->id, 'review_id' => $this->concept(self::REVIEW, 'pending')]);
        $map->fill($data)->save();

        return $map->fresh(['status', 'review']);
    }

    private function concept(string $scheme, string $notation): string
    {
        return Concept::where('iri', $scheme.$notation)->valueOrFail('id');
    }
}
