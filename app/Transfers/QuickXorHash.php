<?php

// RelaRiC - Microsoft's QuickXorHash, the checksum SharePoint and OneDrive for Business give for every file
// (file.hashes.quickXorHash in Microsoft Graph), so a file copied from SharePoint is checked against SharePoint's own
// value on arrival (openric/relaric#76). After Microsoft's published C# reference; checked against rclone's test vectors.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Transfers;

final class QuickXorHash
{
    private const WIDTH = 160;

    private const SHIFT = 11;

    private const LAST_CELL_BITS = 32;

    /** @var array{0: int, 1: int, 2: int} the 160 bits, as two 64-bit cells and one of 32 */
    private array $cells = [0, 0, 0];

    private int $length = 0;

    private int $shifted = 0;

    public static function file(string $path): string
    {
        $hash = new self;
        $handle = fopen($path, 'rb');
        while (! feof($handle)) {
            $hash->update((string) fread($handle, 1 << 20));
        }
        fclose($handle);

        return $hash->final();
    }

    public static function string(string $bytes): string
    {
        $hash = new self;
        $hash->update($bytes);

        return $hash->final();
    }

    public function update(string $bytes): void
    {
        $size = strlen($bytes);
        if ($size === 0) {
            return;
        }
        $index = intdiv($this->shifted, 64);
        $offset = $this->shifted % 64;
        $iterations = min($size, self::WIDTH);
        for ($i = 0; $i < $iterations; $i++) {
            $last = $index === 2;
            $cellBits = $last ? self::LAST_CELL_BITS : 64;
            $xored = 0;
            for ($j = $i; $j < $size; $j += self::WIDTH) {
                $xored ^= ord($bytes[$j]);
            }
            if ($offset <= $cellBits - 8) {
                $this->cells[$index] ^= $xored << $offset;
            } else {
                $this->cells[$index] ^= $xored << $offset;
                $this->cells[$last ? 0 : $index + 1] ^= $xored >> ($cellBits - $offset);
            }
            $offset += self::SHIFT;
            while ($offset >= $cellBits) {
                $index = $last ? 0 : $index + 1;
                $offset -= $cellBits;
                $last = $index === 2;
                $cellBits = $last ? self::LAST_CELL_BITS : 64;
            }
        }
        $this->shifted = ($this->shifted + self::SHIFT * ($size % self::WIDTH)) % self::WIDTH;
        $this->length += $size;
    }

    /** Base64 of the 20 bytes, as Graph gives it. */
    public function final(): string
    {
        $bytes = pack('P', $this->cells[0]).pack('P', $this->cells[1]).substr(pack('P', $this->cells[2]), 0, 4);
        $length = pack('P', $this->length);
        for ($i = 0; $i < 8; $i++) {
            $bytes[12 + $i] = chr(ord($bytes[12 + $i]) ^ ord($length[$i]));
        }

        return base64_encode($bytes);
    }
}
