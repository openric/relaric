<?php

// RelaRiC - the deterministic scan of a text against a guideline pack's terms (roadmap 2, #72), after the MicroPasts
// Cultural Sensitivity Auditor's rule engine (src/rule-engine.js, MIT, github.com/micropasts/cultural-sensitivity-
// auditor), so a pack gives the same matches here, in Heratio and in that tool. No AI is involved.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// A term inside quotation marks, after "formerly known as", "historically referred to as", "the outdated term" and
// the like, followed by [sic], or in a context the rule itself exempts, is found but marked exempt: a quoted
// historical title is evidence, not the institution's own voice. Matches inside HTML tags are ignored.

namespace App\Reparative;

final class LanguageScanner
{
    private const WINDOW = 60;

    private const META_CITATION = '/\b(?:historically\s+(?:known|referred\s+to|catalogued|cataloged|described|titled|inscribed|labelled|labeled)\s+as|formerly\s+(?:known|called|titled)\s+as|original(?:ly)?\s+(?:titled|inscribed|captioned|labelled|labeled)\s*:?|the\s+(?:outdated|historical|archival|offensive|derogatory)\s+term)\s*["\'\x{201C}\x{2018}]?\s*$/iu';

    /**
     * @param  iterable<object{rule_key: string, term: string, pattern: string, is_regex: bool, case_sensitive: bool, exempt_in_quotes: bool, exempt_contexts: array}>  $rules
     * @return list<array{rule: object, matched: string, offset: int, excerpt: string, exempt: bool, exempt_reason: ?string}>
     */
    public function scan(string $text, iterable $rules): array
    {
        if (trim($text) === '') {
            return [];
        }
        $quoted = $this->quotedRanges($text);
        $tags = $this->ranges('/<[^>]*>/u', $text);
        $hits = [];
        foreach ($rules as $rule) {
            $regex = self::compile($rule);
            if ($regex === null || ! preg_match_all($regex, $text, $matches, PREG_OFFSET_CAPTURE)) {
                continue;
            }
            foreach ($matches[0] as [$matched, $start]) {
                if ($matched === '') {
                    continue;
                }
                $end = $start + strlen($matched);
                if ($this->overlaps($tags, $start, $end)) {
                    continue;
                }
                [$inQuotes, $reason] = $this->context($text, $start, $end, $quoted, (array) $rule->exempt_contexts);
                $exempt = $reason !== null && (! $inQuotes || $rule->exempt_in_quotes || $reason !== 'quoted');
                $hits[] = ['rule' => $rule, 'matched' => $matched, 'offset' => mb_strlen(substr($text, 0, $start)), 'excerpt' => $this->excerpt($text, $start, $end),
                    'exempt' => $exempt, 'exempt_reason' => $exempt ? $reason : null];
            }
        }
        usort($hits, fn ($a, $b) => $a['offset'] <=> $b['offset']);

        return $hits;
    }

    /** The rule as a PCRE pattern, or null where its regular expression does not compile. */
    public static function compile(object $rule): ?string
    {
        $raw = trim((string) ($rule->pattern ?: $rule->term));
        if ($raw === '') {
            return null;
        }
        $body = $rule->is_regex ? str_replace('~', '\~', $raw) : '\b'.preg_quote($raw, '~').'\b';
        $regex = '~(*UCP)'.$body.'~u'.($rule->case_sensitive ? '' : 'i');

        return @preg_match($regex, '') === false ? null : $regex;
    }

    /** @return array{0: bool, 1: ?string} inside quotation marks, and why the match is exempt: quoted, citation, sic, context */
    private function context(string $text, int $start, int $end, array $quoted, array $exemptContexts): array
    {
        $inQuotes = $this->within($quoted, $start, $end);
        $windowStart = max(0, $start - self::WINDOW);
        $before = substr($text, $windowStart, $start - $windowStart);
        if (preg_match(self::META_CITATION, $this->validUtf8($before))) {
            return [$inQuotes, 'citation'];
        }
        if (preg_match('/^\s*\[sic\]/i', substr($text, $end, 15))) {
            return [$inQuotes, 'sic'];
        }
        $window = $this->validUtf8(substr($text, $windowStart, $end + self::WINDOW - $windowStart));
        foreach ($exemptContexts as $pattern) {
            $regex = '~'.str_replace('~', '\~', (string) $pattern).'~iu';
            if (@preg_match($regex, $window) === 1) {
                return [$inQuotes, 'context'];
            }
        }

        return [$inQuotes, $inQuotes ? 'quoted' : null];
    }

    /** Spans in straight or curly double quotes, and single quotes used as title marks (not apostrophes). */
    private function quotedRanges(string $text): array
    {
        $ranges = [...$this->ranges('/"[^"\n]{1,400}"/u', $text), ...$this->ranges('/\x{201C}[^\x{201D}\n]{1,400}\x{201D}/u', $text)];
        foreach (['\x{2018}([^\x{2019}\n]{2,300})\x{2019}', "'([^'\\n]{2,300})'"] as $single) {
            if (preg_match_all('/(?:^|(?<=[\s(\[-]))'.$single.'(?=$|[\s.,;:!?)\]}-])/u', $text, $m, PREG_OFFSET_CAPTURE)) {
                foreach ($m[0] as [$s, $o]) {
                    $ranges[] = [$o, $o + strlen($s)];
                }
            }
        }

        return $ranges;
    }

    private function ranges(string $regex, string $text): array
    {
        preg_match_all($regex, $text, $m, PREG_OFFSET_CAPTURE);

        return array_map(fn ($hit) => [$hit[1], $hit[1] + strlen($hit[0])], $m[0] ?? []);
    }

    private function within(array $ranges, int $start, int $end): bool
    {
        foreach ($ranges as [$s, $e]) {
            if ($start >= $s && $end <= $e) {
                return true;
            }
        }

        return false;
    }

    private function overlaps(array $ranges, int $start, int $end): bool
    {
        foreach ($ranges as [$s, $e]) {
            if ($start < $e && $end > $s) {
                return true;
            }
        }

        return false;
    }

    private function excerpt(string $text, int $start, int $end): string
    {
        $from = max(0, $start - self::WINDOW);
        $excerpt = $this->validUtf8(substr($text, $from, $end + self::WINDOW - $from));

        return ($from > 0 ? '... ' : '').trim($excerpt).($end + self::WINDOW < strlen($text) ? ' ...' : '');
    }

    /** A byte window can cut a character in two; drop the broken ends. */
    private function validUtf8(string $s): string
    {
        return mb_convert_encoding($s, 'UTF-8', 'UTF-8') === $s ? $s : preg_replace('/^[\x80-\xBF]+|[\xC0-\xFF][\x80-\xBF]*$/', '', $s);
    }
}
