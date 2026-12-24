<?php

// RelaRiC - the settings each database connection is given: JIT compiling is off, since it cost each short query about
// 1.4 s on a large catalogue (24 December 2026).
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DatabaseSessionTest extends TestCase
{
    public function test_jit_compiling_is_off_for_a_new_connection(): void
    {
        DB::purge();
        $this->assertSame('off', DB::selectOne('SHOW jit')->jit);
    }
}
