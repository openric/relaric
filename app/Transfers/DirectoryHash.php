<?php

// RelaRiC - the checksum of one item folder of a transfer package, copied from Heratio's ahg-transfer DirectoryHash
// (heratio#1855), so a package built by either system checks the same on the other. Changed: safeName also trims
// leading and trailing dots, so a reference never names the folder . or ..
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Transfers;

use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

final class DirectoryHash
{
    /** SHA-256 over every file in the folder, in path order, each as its base name, a colon and its bytes. */
    public static function of(string $dir): string
    {
        $files = [];
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS)) as $f) {
            if ($f->isFile()) {
                $files[] = $f->getPathname();
            }
        }
        sort($files);
        $hash = hash_init('sha256');
        foreach ($files as $f) {
            hash_update($hash, basename($f).':');
            hash_update_file($hash, $f);
        }

        return hash_final($hash);
    }

    /** A reference made safe as a folder name (Heratio's rule, with dots trimmed too). */
    public static function safeName(string $s): string
    {
        $s = (string) preg_replace('/[^a-zA-Z0-9_\-\.]+/', '_', $s);

        return trim($s, '_.') ?: 'unknown';
    }
}
