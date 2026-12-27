<?php

// RelaRiC - scan descriptions and authority records against the institution's active guideline packs, for a whole
// institution or a fonds with everything inside it (roadmap 2, #72). The page does a record, or a record with up to
// 2000 units inside it; this does the rest.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Console\Commands;

use App\Models\Agent;
use App\Models\RecordResource;
use App\Models\User;
use App\Reparative\Review;
use Illuminate\Console\Command;
use InvalidArgumentException;

class ReparativeScan extends Command
{
    protected $signature = 'relaric:reparative-scan {user : the e-mail address of the account the scan is recorded as}
        {--record= : the id of a unit, scanned with everything inside it; without it the whole institution}
        {--agents : scan the institution\'s authority records as well}';

    protected $description = 'Scan wording against the institution\'s guideline packs into the review queue (reparative description review)';

    public function handle(Review $review): int
    {
        $user = User::where('email', $this->argument('user'))->first();
        if (! $user) {
            $this->error('No account with that e-mail address.');

            return self::FAILURE;
        }
        $query = RecordResource::where('institution_id', $user->institution_id)->whereNull('deleted_at');
        if ($id = $this->option('record')) {
            $root = RecordResource::where('institution_id', $user->institution_id)->find($id) ?? null;
            if (! $root) {
                $this->error('No such unit in the account\'s institution.');

                return self::FAILURE;
            }
            $query->whereIn('id', [$root->id, ...$root->descendantIds()]);
        }
        [$units, $found] = [0, 0];
        try {
            foreach ($query->cursor() as $record) {
                $found += $review->scan($record, $user);
                $units++;
            }
            if ($this->option('agents')) {
                foreach (Agent::where('institution_id', $user->institution_id)->whereNull('deleted_at')->cursor() as $agent) {
                    $found += $review->scan($agent, $user);
                    $units++;
                }
            }
        } catch (InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        $this->info("$units scanned, $found terms waiting for review.");

        return self::SUCCESS;
    }
}
