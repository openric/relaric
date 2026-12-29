<?php

// RelaRiC - walk the chain of decision record receipts and check every hash and signature (openric/relaric#60, after
// Heratio's decision-records:verify-chain).
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Console\Commands;

use App\Decisions\DecisionCapture;
use Illuminate\Console\Command;

class VerifyDecisionChain extends Command
{
    protected $signature = 'relaric:decisions:verify';

    protected $description = 'Walk the chain of decision record receipts, recompute every hash and check every signature';

    public function handle(DecisionCapture $capture): int
    {
        $r = $capture->verify();
        if ($r['intact']) {
            $this->info("The chain is whole: {$r['receipts']} receipts checked.");

            return self::SUCCESS;
        }
        $this->error("The chain is broken: {$r['problem']}");

        return self::FAILURE;
    }
}
