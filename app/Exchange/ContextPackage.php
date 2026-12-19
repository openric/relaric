<?php

// OpenRiC Workspace - every authority record as EAC-CPF, or every activity as EAC-F, in one ZIP (roadmap phase 11a).
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Each record takes about a tenth of a second to write and to read back for what it leaves out, so a catalogue of any
// size is more than a page request may take: the controller writes a small one at once and gives a larger one to a
// background job (App\Jobs\ExportContexts), whose file is kept for a week.

namespace App\Exchange;

use App\Description\EacCpf;
use App\Models\Activity;
use App\Models\Agent;
use App\Models\BackgroundJob;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use ZipArchive;

class ContextPackage
{
    public const FORMATS = ['eac-cpf' => 'authority-records', 'eac-f' => 'activities'];

    public const KEPT_DAYS = 7;

    public function __construct(private ExportLoss $loss) {}

    public static function filename(string $format): string
    {
        return self::FORMATS[$format].'-'.$format.'-'.now()->format('Y-m-d').'.zip';
    }

    /** Where a job's package is kept, on the local disk. */
    public static function path(BackgroundJob $job): string
    {
        return 'context-exports/'.$job->id.'.zip';
    }

    public function count(User $user, string $format): int
    {
        return $this->query($user, $format)->count();
    }

    /** Written to the path; how many records it holds: those the account may read, as it may read them. */
    public function write(User $user, string $format, string $path): int
    {
        $exporter = app($format === 'eac-cpf' ? EacCpf::class : EacF::class);
        $view = new ExportView($user, true);
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException("The package cannot be written to $path.");
        }
        $lost = fopen('php://temp', 'r+');
        ExportLoss::head($lost);
        $this->query($user, $format)->orderBy('id')->chunkById(200, function ($entities) use ($zip, $exporter, $user, $format, $view, $lost) {
            foreach ($entities as $entity) {
                if (($entity instanceof Agent && ! EacCpf::exportable($entity)) || ! $user->may('read', 'authority', $entity)) {
                    continue;
                }
                $zip->addFromString($format.'-'.$entity->id.'.xml', $xml = $exporter->export($entity));
                ExportLoss::rows($lost, $this->loss->ofEach($xml, [$entity], $view));
            }
        });
        $count = $zip->numFiles;
        // What the files leave out, beside them (roadmap phase 23).
        rewind($lost);
        $count > 0 ? $zip->addFromString('left-out.csv', (string) stream_get_contents($lost)) : $zip->addFromString('README.txt', 'Nothing to export.');
        if (! $zip->close()) {
            throw new RuntimeException("The package cannot be written to $path.");
        }

        return $count;
    }

    /** The packages past their week removed; how many. */
    public static function prune(): int
    {
        $disk = Storage::disk('local');
        $old = array_filter($disk->files('context-exports'), fn ($f) => $disk->lastModified($f) < now()->subDays(self::KEPT_DAYS)->getTimestamp());
        $disk->delete($old);

        return count($old);
    }

    private function query(User $user, string $format): Builder
    {
        return $format === 'eac-cpf'
            ? Agent::where('institution_id', $user->institution_id)->whereNull('deleted_at')->whereNull('merged_into_id')
            : Activity::where('institution_id', $user->institution_id)->whereNull('deleted_at');
    }
}
