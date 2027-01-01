<?php

// RelaRiC - no text in another language's script in an interface language or a vocabulary label (the 1 January 2027
// plan, after two Greek strings carried an Arabic word in 1.13.0). bin/lang-machine-fill refuses such text when it
// fills; this test holds every language file and every tagged vocabulary label to the same rule, so a hand edit or
// an import cannot bring it back.
// Copyright (C) 2027 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Tests\Feature;

use Tests\TestCase;

class LanguageScriptTest extends TestCase
{
    /** The scripts bin/lang-machine-fill knows, by language: each language may use its own and none of the others. */
    private const SCRIPTS = ['ru' => '\x{0400}-\x{04FF}', 'he' => '\x{0590}-\x{05FF}', 'ar' => '\x{0600}-\x{06FF}', 'hi' => '\x{0900}-\x{097F}',
        'th' => '\x{0E00}-\x{0E7F}', 'zh' => '\x{3000}-\x{9FFF}', 'ko' => '\x{AC00}-\x{D7AF}', 'el' => '\x{0370}-\x{03FF}'];

    /** The text among $texts written in a script foreign to $language. */
    private function foreign(string $language, array $texts): array
    {
        $own = explode('-', $language)[0];
        $pattern = '/['.implode('', array_diff_key(self::SCRIPTS, [$own => true])).']/u';

        return array_values(array_filter($texts, fn ($text) => is_string($text) && preg_match($pattern, $text)));
    }

    public function test_the_check_names_a_word_in_another_script(): void
    {
        // The 1.13.0 defect, seeded: an Arabic word in a Greek string.
        $this->assertSame(['Από :from έως :to في'], $this->foreign('el', ['Από :from έως :to', 'Από :from έως :to في']));
        $this->assertSame(['Seri 한'], $this->foreign('id', ['Seri', 'Seri 한']));
        $this->assertSame([], $this->foreign('ko', ['기록', 'RiC-O']), 'Korean in Korean is its own script');
    }

    public function test_no_interface_string_is_in_another_languages_script(): void
    {
        $found = [];
        foreach (glob(base_path('lang/*.json')) as $file) {
            if (basename($file) === 'languages.json') {
                continue;
            }
            $language = basename($file, '.json');
            foreach ($this->foreign($language, json_decode(file_get_contents($file), true)) as $text) {
                $found[] = "$language: $text";
            }
        }
        $this->assertSame([], $found);
    }

    public function test_no_vocabulary_label_is_in_another_languages_script(): void
    {
        $found = [];
        foreach (glob(base_path('resources/vocabularies/*.ttl')) as $file) {
            preg_match_all('/"((?:[^"\\\\]|\\\\.)*)"@([A-Za-z-]+)/u', file_get_contents($file), $labels, PREG_SET_ORDER);
            foreach ($labels as [, $text, $language]) {
                foreach ($this->foreign(strtolower($language), [$text]) as $bad) {
                    $found[] = basename($file)." @$language: $bad";
                }
            }
        }
        $this->assertSame([], $found);
    }
}
