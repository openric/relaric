<?php

// RelaRiC - QuickXorHash against published test vectors (from rclone's backend/onedrive/quickxorhash tests, which
// match Microsoft's reference), whole and fed in pieces (openric/relaric#76).
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Tests\Unit;

use App\Transfers\QuickXorHash;
use PHPUnit\Framework\TestCase;

class QuickXorHashTest extends TestCase
{
    /** [input base64, QuickXorHash base64]: sizes 0, 1, 15, 16, 41 bytes, across the 160-bit width's cell edges. */
    private const VECTORS = [
        ['', 'AAAAAAAAAAAAAAAAAAAAAAAAAAA='],
        ['Sg==', 'SgAAAAAAAAAAAAAAAQAAAAAAAAA='],
        ['gQaybEqS/4UlDc8e4IJm', 'gDCALNigBEn8oxAlZ8AzPAAOQZg='],
        ['2fuxhBJXtpWFe8dOfdGeHw==', 'O9tHLAghgSvYohKFyMMxnNCHaHg='],
        ['0n7nl3YJtipy6yeUbVPWtc2h45WbF9u8hTz5tNwj3dZZwfXWkk+GN3g=', 'YJLNK7JR64j9aODWfqDvEe/u6NU='],
    ];

    public function test_vectors_whole_and_in_pieces(): void
    {
        foreach (self::VECTORS as [$in, $out]) {
            $bytes = base64_decode($in);
            $this->assertSame($out, QuickXorHash::string($bytes));
            $hash = new QuickXorHash;
            foreach ($bytes === '' ? [] : str_split($bytes, 3) as $piece) {
                $hash->update($piece);
            }
            $this->assertSame($out, $hash->final());
        }
    }

    public function test_more_than_the_width_in_one_update_and_a_file(): void
    {
        $bytes = str_repeat("RelaRiC transfer\n", 1000);
        $hash = new QuickXorHash;
        foreach (str_split($bytes, 997) as $piece) {
            $hash->update($piece);
        }
        $this->assertSame(QuickXorHash::string($bytes), $hash->final());
        $file = tempnam(sys_get_temp_dir(), 'qxh');
        file_put_contents($file, $bytes);
        $this->assertSame(QuickXorHash::string($bytes), QuickXorHash::file($file));
        unlink($file);
    }
}
