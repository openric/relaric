<?php

// RelaRiC - names are not translated (openric/relaric#61, Heratio's NameShield, heratio#1852). Before text goes to the
// machine translator, personal and place names and quoted titles are swapped for numbered placeholders ([[1]], [[2]]);
// afterwards the placeholders are put back with the original words, and one the translator dropped is counted so the
// reader is told. A record's names are the names of the agents and places it is related to; a search query's are its
// words that are, exactly, the name of an agent or place of the institution.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Ai;

use App\Models\Agent;
use App\Models\Name;
use App\Models\Place;
use App\Models\RecordResource;
use Illuminate\Support\Facades\DB;

class NameShield
{
    /** Quoted titles: straight double quotes, curly double and single quotes, guillemets. */
    private const QUOTED = '/"[^"\n]{2,200}"|\x{201C}[^\x{201D}\n]{2,200}\x{201D}|\x{2018}[^\x{2019}\n]{2,200}\x{2019}|\x{00AB}[^\x{00BB}\n]{2,200}\x{00BB}/u';

    /**
     * @param  list<string>  $names  words never to translate
     * @return array{0: string, 1: array<string, string>} the masked text, and placeholder => original
     */
    public function shield(string $text, array $names = []): array
    {
        $map = [];
        $n = 0;
        $put = function (string $original) use (&$map, &$n): string {
            $key = '[['.(++$n).']]';
            $map[$key] = $original;

            return $key;
        };
        $text = (string) preg_replace_callback(self::QUOTED, fn ($m) => $put($m[0]), $text);
        $names = array_values(array_unique(array_filter(array_map('trim', $names), fn ($s) => mb_strlen($s) >= 3)));
        usort($names, fn ($a, $b) => mb_strlen($b) <=> mb_strlen($a)); // longest first: "Port Elizabeth" before "Port"
        foreach ($names as $name) {
            $text = (string) preg_replace_callback('/(?<![\p{L}\p{N}])'.preg_quote($name, '/').'(?![\p{L}\p{N}])/u', fn ($m) => $put($m[0]), $text);
        }

        return [$text, $map];
    }

    /** @return array{0: string, 1: int} the text with the originals back, and how many placeholders the translator lost */
    public function restore(string $text, array $map): array
    {
        $seen = [];
        $text = (string) preg_replace_callback('/\[\[\s*(\d+)\s*\]\]/', function ($m) use ($map, &$seen) {
            $key = '[['.$m[1].']]';
            $seen[$key] = true;

            return $map[$key] ?? $m[0];
        }, $text);

        return [$text, count(array_diff_key($map, $seen))];
    }

    /** @return list<string> the names of the agents and places the record is related to, in every language and form held */
    public function namesForRecord(RecordResource $record): array
    {
        $agents = (new Agent)->getTable();
        $places = (new Place)->getTable();
        $linked = DB::table('relations')->where(fn ($q) => $q->where(['source_table' => $record->getTable(), 'source_id' => $record->id])->whereIn('target_table', [$agents, $places]))
            ->select('target_table as t', 'target_id as id')
            ->union(DB::table('relations')->where(['target_table' => $record->getTable(), 'target_id' => $record->id])->whereIn('source_table', [$agents, $places])->select('source_table as t', 'source_id as id'))
            ->get();
        if ($linked->isEmpty()) {
            return [];
        }

        return Name::where(fn ($q) => $linked->groupBy('t')->each(fn ($rows, $table) => $q->orWhere(fn ($q) => $q->where('subject_table', $table)->whereIn('subject_id', $rows->pluck('id')))))
            ->pluck('value')->map(fn ($v) => (string) $v)->unique()->values()->all();
    }

    /** @return list<string> the query's runs of one to four words that are exactly the name of an agent or place of the institution */
    public function namesInQuery(string $institutionId, string $query): array
    {
        $words = preg_split('/\s+/u', trim((string) preg_replace(self::QUOTED, ' ', $query))) ?: [];
        $grams = [];
        for ($len = 1; $len <= 4; $len++) {
            for ($i = 0; $i + $len <= count($words); $i++) {
                $gram = trim(implode(' ', array_slice($words, $i, $len)), " \t,.;:!?()");
                if (mb_strlen($gram) >= ($len === 1 ? 4 : 3)) {
                    $grams[] = $gram;
                }
            }
        }
        $grams = array_slice(array_values(array_unique($grams)), 0, 40);

        return $grams === [] ? [] : Name::where('institution_id', $institutionId)->whereIn('subject_table', [(new Agent)->getTable(), (new Place)->getTable()])
            ->whereIn(DB::raw('lower(value)'), array_map('mb_strtolower', $grams))->pluck('value')->unique()->values()->all();
    }
}
