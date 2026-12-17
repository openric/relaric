<?php

// OpenRiC Workspace - a shape per kind of entity in a relationship graph, so the kinds can be told apart without
// colour (17 Dec 2026, after JIKN ANRI's archive network). The same shapes as @openric/viewer 0.5.0 draws.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Discovery;

class Shapes
{
    /** The kinds the key names, in its order, with their shape. */
    public const KINDS = [
        'record' => 'round-rectangle', 'person' => 'hexagon', 'organisation' => 'ellipse', 'repository' => 'octagon',
        'place' => 'pentagon', 'date' => 'diamond', 'activity' => 'triangle', 'rule' => 'barrel', 'concept' => 'tag',
    ];

    /** A node's kind in the key: an agent is a person (or family) or an organisation by its RiC-O class. */
    public static function kind(array $described): string
    {
        return match ($described['kind']) {
            'agent' => $described['class'] === 'rico:CorporateBody' ? 'organisation' : 'person',
            'instantiation' => 'record',
            default => isset(self::KINDS[$described['kind']]) ? $described['kind'] : 'concept',
        };
    }

    /** The SVG element of a shape centred on (x, y) with radius r, with the given attributes (already escaped). */
    public static function svg(string $shape, float $x, float $y, float $r, string $attributes = ''): string
    {
        $polygon = function (int $sides, float $turn = -M_PI / 2) use ($x, $y, $r) {
            $points = [];
            for ($i = 0; $i < $sides; $i++) {
                $a = $turn + 2 * M_PI * $i / $sides;
                $points[] = round($x + $r * cos($a), 1).','.round($y + $r * sin($a), 1);
            }

            return '<polygon points="'.implode(' ', $points).'"';
        };
        $f = fn (float $v) => round($v, 1);

        return (match ($shape) {
            'round-rectangle' => '<rect x="'.$f($x - $r * .85).'" y="'.$f($y - $r * .85).'" width="'.$f($r * 1.7).'" height="'.$f($r * 1.7).'" rx="'.$f($r * .25).'"',
            'barrel' => '<rect x="'.$f($x - $r).'" y="'.$f($y - $r * .7).'" width="'.$f($r * 2).'" height="'.$f($r * 1.4).'" rx="'.$f($r * .5).'"',
            'hexagon' => $polygon(6, 0),
            'octagon' => $polygon(8, M_PI / 8),
            'pentagon' => $polygon(5),
            'diamond' => $polygon(4),
            'triangle' => $polygon(3),
            'tag' => '<polygon points="'.$f($x - $r).','.$f($y - $r * .7).' '.$f($x + $r * .4).','.$f($y - $r * .7).' '.$f($x + $r).','.$f($y).' '.$f($x + $r * .4).','.$f($y + $r * .7).' '.$f($x - $r).','.$f($y + $r * .7).'"',
            default => '<circle cx="'.$f($x).'" cy="'.$f($y).'" r="'.$f($r).'"',
        }).' '.$attributes.' />';
    }
}
