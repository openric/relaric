<?php

// RelaRiC - fill the ISAD(G) fields of an Archivematica AIP METS in again on the unit its DIP was kept with
// (openric/relaric#81), for instance after a metadata-only reingest in Archivematica. The METS is the AIP's current one
// from the Storage Service, or a file given with --mets. The conflict rules are the Archivematica settings', and may be
// changed for one run.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Console\Commands;

use App\Models\ArchivematicaLink;
use App\Preservation\Archivematica\Client;
use App\Preservation\Archivematica\IsadSync;
use App\Preservation\Archivematica\MetsParser;
use Illuminate\Console\Command;

class ArchivematicaIsadSync extends Command
{
    protected $signature = 'relaric:archivematica:isad-sync {link? : the package link, or its DIP or AIP UUID} {--all : every linked package}
        {--mets= : a METS file to read instead of the Storage Service} {--on-different= : update or keep} {--on-empty= : fill or skip} {--on-emptied= : clear or keep}';

    protected $description = 'Fill the ISAD(G) fields of an Archivematica AIP METS in on the units its DIPs were kept with (openric/relaric#81)';

    public function handle(Client $client, MetsParser $parser, IsadSync $sync): int
    {
        $override = ['different' => $this->option('on-different'), 'empty' => $this->option('on-empty'), 'emptied' => $this->option('on-emptied')];
        foreach (['different' => ['update', 'keep'], 'empty' => ['fill', 'skip'], 'emptied' => ['clear', 'keep']] as $rule => $allowed) {
            if ($override[$rule] !== null && ! in_array($override[$rule], $allowed, true)) {
                $this->error("--on-$rule must be ".implode(' or ', $allowed));

                return self::INVALID;
            }
        }
        $id = (string) $this->argument('link');
        $links = $this->option('all')
            ? ArchivematicaLink::whereNotNull('record_resource_id')->whereNotNull('aip_uuid')->get()
            : ArchivematicaLink::where(fn ($q) => $q->where('dip_uuid', strtolower($id))->orWhere('aip_uuid', strtolower($id))
                ->when(preg_match('/^[0-9a-f-]{36}$/i', $id), fn ($q) => $q->orWhere('id', $id)))->whereNotNull('record_resource_id')->get();
        if ($links->isEmpty()) {
            $this->error(__('No package linked to a unit of description matches.'));

            return self::FAILURE;
        }
        if ($this->option('mets') && $links->count() > 1) {
            $this->error(__('--mets reads one package: name one.'));

            return self::INVALID;
        }
        $failed = 0;
        foreach ($links as $link) {
            try {
                $xml = $this->option('mets') ? (string) file_get_contents((string) $this->option('mets')) : $client->aipMets((string) $link->aip_uuid);
                $report = $sync->apply($link->record, $parser->parseString($xml)['isad'], $link, null, $override);
                $this->line(sprintf('%s: filled %d, updated %d, cleared %d, kept %d, linked %d, for review %d, not kept %d', $link->dip_uuid ?? $link->id,
                    count($report['filled']), count($report['updated']), count($report['cleared']), count($report['kept']), count($report['linked']), count($report['pending']), count($report['not_kept'])));
            } catch (\Throwable $e) {
                $failed++;
                $this->error(($link->dip_uuid ?? $link->id).': '.$e->getMessage());
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
