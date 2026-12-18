<?php

// OpenRiC Workspace - export an institution's own fields and form templates as JSON (openric/workspace#19), after
// Heratio's ahg:forms-export.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Console\Commands;

use App\CustomFields\FormsBundle;
use App\Models\Institution;
use Illuminate\Console\Command;

class FormsExport extends Command
{
    protected $signature = 'workspace:forms:export
        {file : Where to write the JSON bundle}
        {--institution= : The institution, by id or name; needed only when there is more than one}';

    protected $description = 'Export the institution\'s own fields and form templates as a JSON bundle';

    public function handle(FormsBundle $bundle): int
    {
        $institution = self::institution($this->option('institution'));
        if (! $institution) {
            $this->error('Name the institution with --institution= (by id or name).');

            return self::INVALID;
        }
        $data = $bundle->export($institution->id);
        file_put_contents($this->argument('file'), json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n");
        $this->info(count($data['fields']).' fields and '.count($data['templates']).' form templates written to '.$this->argument('file'));

        return self::SUCCESS;
    }

    /** The institution named by id or name, or the only one when none is named. */
    public static function institution(?string $named): ?Institution
    {
        if ($named) {
            return Institution::whereKey(preg_match('/^[0-9a-f-]{36}$/', $named) ? $named : null)->orWhere('name', $named)->first();
        }

        return Institution::count() === 1 ? Institution::first() : null;
    }
}
