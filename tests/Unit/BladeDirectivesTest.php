<?php

// RelaRiC - no Blade directive written straight after a letter or digit: Blade reads a directive only where the @ does
// not follow a word character, so "@endif@else" left @else on the page as text and took the wrong branch (found
// 2 January 2027 in the at-risk panel, the share links and the call slips).
// Copyright (C) 2027 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class BladeDirectivesTest extends TestCase
{
    public function test_no_directive_is_glued_to_the_word_before_it(): void
    {
        $views = dirname(__DIR__, 2).'/resources/views';
        $found = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($views)) as $file) {
            if ($file->isFile() && str_ends_with($file->getFilename(), '.blade.php')
                && preg_match_all('/\w@(if|elseif|else|endif|unless|endunless|isset|endisset|foreach|endforeach|forelse|empty|endforelse|for|endfor|while|endwhile|switch|case|endswitch|include|includeWhen|php|endphp|csrf|method|json|auth|endauth|can|endcan|once|endonce)\b/', (string) file_get_contents($file->getPathname()), $m)) {
                $found[] = str_replace($views.'/', '', $file->getPathname()).': '.implode(', ', $m[0]);
            }
        }
        $this->assertSame([], $found, 'put a space or a tag between the two directives');
    }
}
