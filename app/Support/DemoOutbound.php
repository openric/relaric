<?php

/**
 * RelaRiC - on a demonstration installation, outgoing web requests go only to the fixed services the code itself names
 * (authority lookups, ORCID, the DataCite test service, the AI gateway, its own SPARQL store and its own address), never
 * to an address a visitor typed into a setting: a webhook, a federation peer or harvest source, Archivematica, a sign-in
 * provider or a vocabulary to fetch. Visitors may still fill in every such form. On any other installation nothing is
 * held back here (OutboundAddress still keeps typed addresses public). After the follow-up review of 1.9.0.
 * Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems. SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace App\Support;

use Psr\Http\Message\RequestInterface;
use RuntimeException;

final class DemoOutbound
{
    public const HOSTS = ['www.wikidata.org', 'viaf.org', 'www.geonames.org', 'secure.geonames.org', 'orcid.org', 'api.orcid.org',
        'sandbox.orcid.org', 'api.sandbox.orcid.org', 'api.test.datacite.org', 'ror.org', 'www.isni.org'];

    public static function demo(): bool
    {
        return trim((string) config('workspace.demo_account.email')) !== '';
    }

    /** The hosts a demonstration may reach: the fixed services, and those of its own settings. @return list<string> */
    public static function hosts(): array
    {
        $own = array_map(fn ($url) => mb_strtolower((string) parse_url((string) $url, PHP_URL_HOST)),
            [config('app.url'), config('workspace.ai.gateway_url'), config('workspace.sparql.url')]);

        return array_values(array_unique(array_filter([...self::HOSTS, ...$own])));
    }

    /** Laravel's HTTP client middleware: the request as it is, or refused on a demonstration. */
    public static function check(RequestInterface $request): RequestInterface
    {
        $host = mb_strtolower($request->getUri()->getHost());
        if (self::demo() && ! in_array($host, self::hosts(), true)) {
            throw new RuntimeException(__('The demonstration does not connect to :host: on the demonstration, settings that reach other servers are kept but not used.', ['host' => $host]));
        }

        return $request;
    }
}
