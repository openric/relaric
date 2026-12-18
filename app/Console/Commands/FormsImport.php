<?php

// OpenRiC Workspace - import fields and form templates from a bundle made by workspace:forms:export
// (openric/workspace#19), after Heratio's ahg:forms-import. Nothing that is there already is overwritten.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Console\Commands;

use App\CustomFields\FormsBundle;
use App\Models\User;
use Illuminate\Console\Command;
use InvalidArgumentException;

class FormsImport extends Command
{
    protected $signature = 'workspace:forms:import
        {file : A JSON bundle from workspace:forms:export}
        {--as= : The email address of the administrator the import is recorded as}
        {--dry-run : Say what would be created and what clashes, and change nothing}
        {--rename : Add a template whose name is taken as "<name> (imported)" instead of leaving it out}';

    protected $description = 'Import fields and form templates from a JSON bundle; nothing already there is overwritten';

    public function handle(FormsBundle $bundle): int
    {
        $data = is_readable($this->argument('file')) ? json_decode((string) file_get_contents($this->argument('file')), true) : null;
        if (! is_array($data)) {
            $this->error('Cannot read '.$this->argument('file').' as JSON.');

            return self::INVALID;
        }
        $actor = User::where('email', (string) $this->option('as'))->first();
        if (! $actor) {
            $this->error('Name an administrator with --as=EMAIL; the import is recorded as theirs and goes to their institution.');

            return self::INVALID;
        }
        try {
            $plan = $this->option('dry-run') ? $bundle->plan($actor->institution_id, $data, (bool) $this->option('rename'))
                : $bundle->import($actor, $data, (bool) $this->option('rename'));
        } catch (InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        foreach ($plan as [$action, $what, $why]) {
            $line = sprintf('%-7s %s%s', $action, $what, $why === '' ? '' : " - $why");
            $action === 'create' ? $this->line($line) : $this->warn($line);
        }
        $created = count(array_filter($plan, fn ($p) => $p[0] === 'create'));
        $this->info($this->option('dry-run') ? "Dry run: $created would be created; nothing was changed." : "$created created.");

        return self::SUCCESS;
    }
}
