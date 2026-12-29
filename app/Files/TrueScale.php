<?php

// RelaRiC - an object's real-world size in metres, for showing its 3D model life-size in a headset (openric/relaric#70,
// after Heratio's TrueScale, heratio#1860): read from the unit's extent and medium, or its instantiation's carrier extent,
// as free text such as "H 32 x W 20 x D 11 cm" or "1 box, 32 x 20 cm". Null when neither gives a size; the viewer then
// treats the model file's own units as metres, as glTF defines, and says so.
// ponytail: free text only; recorded width, height and depth fields on the model would be exact, if an archive asks.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Files;

use App\Models\Instantiation;
use App\Support\Vocab;

class TrueScale
{
    /** Metres per unit, as Heratio's. */
    public const UNITS = [
        'mm' => 0.001, 'millimetre' => 0.001, 'millimetres' => 0.001, 'millimeter' => 0.001, 'millimeters' => 0.001,
        'cm' => 0.01, 'centimetre' => 0.01, 'centimetres' => 0.01, 'centimeter' => 0.01, 'centimeters' => 0.01,
        'm' => 1.0, 'metre' => 1.0, 'metres' => 1.0, 'meter' => 1.0, 'meters' => 1.0,
        'in' => 0.0254, 'inch' => 0.0254, 'inches' => 0.0254, '"' => 0.0254,
        'ft' => 0.3048, 'foot' => 0.3048, 'feet' => 0.3048,
    ];

    private const NUMBER_UNIT = '(\d+(?:\.\d+)?)\s*(millimet(?:re|er)s?|centimet(?:re|er)s?|met(?:re|er)s?|inches|inch|feet|foot|mm|cm|m|in|ft|")?(?![a-z])';

    /** @return array{w: ?float, h: ?float, d: ?float, source: string}|null */
    public function metres(Instantiation $instantiation): ?array
    {
        $languages = Vocab::languages();
        foreach (['instantiation' => $instantiation->described('instantiation-carrier-extent', $languages), 'record' => $instantiation->record?->described('extent', $languages)] as $source => $text) {
            if (is_string($text) && ($parsed = $this->parse($text))) {
                return $parsed + ['source' => $source];
            }
        }

        return null;
    }

    /**
     * Read a measurement. Heratio's parser, with one change for archival text, where "1 box, 32 x 20 x 11 cm" counts
     * containers before it gives a size: where an "a x b (x c) unit" run is present only that run is read. Labelled
     * values (H/W/D, height/width/depth, length) are taken by label; unlabelled "a x b x c" is read height x width x
     * depth. The last unit named applies to numbers that carry none.
     *
     * @return array{w: ?float, h: ?float, d: ?float}|null
     */
    public function parse(string $text): ?array
    {
        $text = strtolower(str_replace(',', '.', trim($text)));
        if (preg_match('/(?:\d+(?:\.\d+)?\s*[a-z"]*\s*[x×]\s*)+\d+(?:\.\d+)?\s*(?:millimet(?:re|er)s?|centimet(?:re|er)s?|met(?:re|er)s?|inches|inch|feet|foot|mm|cm|m|in|ft|")(?![a-z])/u', $text, $run)) {
            $text = $run[0];
        }
        if ($text === '' || ! preg_match_all('/(?:\b(h|w|d|l|height|width|depth|length|diameter|diam)\b[\s.:=]*)?'.self::NUMBER_UNIT.'/', $text, $m, PREG_SET_ORDER)) {
            return null;
        }
        $unit = null;
        foreach (array_reverse($m) as $hit) {
            if (! empty($hit[3])) {
                $unit = $hit[3];
                break;
            }
        }
        if ($unit === null) {
            return null;   // a size with no unit at all is not a size
        }
        $out = ['w' => null, 'h' => null, 'd' => null];
        $order = ['h', 'w', 'd'];
        $labels = ['h' => 'h', 'height' => 'h', 'w' => 'w', 'width' => 'w', 'l' => 'w', 'length' => 'w', 'd' => 'd', 'depth' => 'd', 'diameter' => 'w', 'diam' => 'w'];
        $pos = 0;
        foreach ($m as $hit) {
            $value = (float) $hit[2] * (self::UNITS[$this->unitKey(! empty($hit[3]) ? $hit[3] : $unit)] ?? 0.0);
            $key = ! empty($hit[1]) ? $labels[$hit[1]] : ($order[$pos] ?? null);
            $pos++;
            if ($key !== null && $out[$key] === null && $value > 0) {
                $out[$key] = round($value, 5);
            }
        }

        return array_filter($out) ? $out : null;
    }

    private function unitKey(string $unit): string
    {
        return match (true) {
            str_starts_with($unit, 'millimet') => 'mm',
            str_starts_with($unit, 'centimet') => 'cm',
            str_starts_with($unit, 'met') => 'm',
            default => $unit,
        };
    }
}
