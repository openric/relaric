<?php

// RelaRiC - which modules an installation offers (roadmap R1 hardening, after the external audit of 8 November
// 2026, finding F08): the supported modules are always there; each experimental one is off unless RELARIC_MODULES names
// it ("all" for every one), and its addresses then answer 404 and leave the menus. MODULES.md lists both kinds and why.
// Modules with a switch of their own (AI, SPARQL, single sign-on, WhatsApp, the jurisdiction packs) keep it.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Support;

use Illuminate\Support\Str;

final class Modules
{
    /**
     * Each experimental module and the route names that belong to it. Lenses, intake and offline catalogues moved to
     * the supported core in 2.0.0 (#78, approved by Dr Johan Pieterse on 29 December 2026).
     */
    public const EXPERIMENTAL = [
        'research' => ['research.*', 'reading-room.*', 'registrations.*', 'register', 'register.*'],
        'repatriation' => ['repatriation.*', 'discover.repatriation*'],
        'heritage' => ['heritage.*', 'discover.at-risk*', 'discover.displaced*'],
        'scholarship' => ['scholarship.*', 'discover.research-leads*', 'languages.*', 'discover.languages*', 'discover.transcribe*'],
        'federation' => ['federation.*', 'discover.federated*', 'discover.union*'],
        'archivematica' => ['archivematica.*'],
        'sword' => ['sword.*'],
        // The DataCite account is kept with the research services' settings, which DOIs need without the rest of research.
        'dois' => ['dois.*', 'research.services.*', 'records.doi', 'records.funding.*'],
        '3d' => ['models.*', 'discover.models*', 'discover.kiosks.*', 'iiif.model3d'],
        'webhooks' => ['webhooks.*'],
        'dashboards' => ['dashboards*'],
        'articles' => ['site.article*', 'site.comments*', 'site.attachments*', 'site.images*', 'site.links*'],
        'iiif-extras' => ['iiif-collections.*', 'iiif-workspaces.*', 'iiif-validation.*'],
        // Decision records of other systems (openric/relaric#60): Preview in 2.0.0, off until named.
        'decisions' => ['decisions.*', 'api.decisions.*'],
        // Search across languages and Read in your language (openric/relaric#61): Preview in 2.0.0, and needs the AI gateway.
        'cross-language' => ['records.read-in', 'discover.records.read-in', 'translations.coverage'],
        // Depth pop-out for photographs (openric/relaric#67): Preview in 2.0.0, and needs the AI gateway's depth route.
        'depth' => ['depth.*', 'discover.depth-map'],
        // Listen to descriptions and transcriptions (openric/relaric#62): Preview in 2.0.0, and needs the AI gateway's voices.
        'listen' => ['records.listen.*', 'discover.records.listen.*', 'ai.voices', 'ai.voices.save'],
        // Questions in words written as SPARQL that learn from corrected queries (openric/relaric#85): Preview in 2.0.0, and needs the AI gateway.
        'sparql-questions' => ['sparql-questions.*'],
        // Each import kept apart as a source, with the source of each statement and a read-only choice (openric/relaric#83): Preview in 2.0.0.
        'sources' => ['sources.*'],
    ];

    /**
     * Deprecated modules (docs/roadmap-2.md): each still works as a Preview module, and its admin pages say in which
     * release it is removed, so an installation that uses it has notice. None now: the shop, the first, went in 2.0.0.
     */
    public const DEPRECATED = [];

    /** @return array<string, string> the deprecated modules whose admin page this route is, and the release that removes each */
    public static function deprecatedAt(?string $routeName): array
    {
        return $routeName ? array_map(fn (array $d) => $d['removed_in'], array_filter(self::DEPRECATED, fn (array $d) => Str::is($d['admin'], $routeName))) : [];
    }

    /** @return list<string> the experimental modules this installation offers */
    public static function enabled(): array
    {
        $chosen = array_filter(array_map('trim', explode(',', mb_strtolower((string) config('workspace.modules')))));

        return in_array('all', $chosen, true) ? array_keys(self::EXPERIMENTAL) : array_values(array_intersect(array_keys(self::EXPERIMENTAL), $chosen));
    }

    public static function on(string $module): bool
    {
        return ! isset(self::EXPERIMENTAL[$module]) || in_array($module, self::enabled(), true);
    }

    /** @return list<string> the experimental modules a route belongs to; none for a supported one */
    public static function of(?string $routeName): array
    {
        return $routeName ? array_keys(array_filter(self::EXPERIMENTAL, fn (array $patterns) => Str::is($patterns, $routeName))) : [];
    }

    /**
     * A route is offered when it is supported or any module it belongs to is on. A route with no name belongs to no
     * module anyone can tell, so it is not offered (the outside review of 4 December 2026, OR-02: POST /register had no
     * name, and stayed open with the research module off); ModulesTest holds every route to a name.
     */
    public static function routeOn(?string $routeName): bool
    {
        if ($routeName === null || $routeName === '') {
            return false;
        }
        $modules = self::of($routeName);

        return $modules === [] || array_filter($modules, fn (string $m) => self::on($m)) !== [];
    }
}
