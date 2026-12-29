<?php

// RelaRiC - what lets an outsider check the AI history of a description (openric/relaric#59), after Heratio's
// heratio#1850: the public keys that sign the log of inferences, the stand-alone verifier as a page that runs in the
// browser, the page that explains what is recorded and how to check it, and a published description's evidence
// bundle where the institution offers it to the public.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Http\Controllers;

use App\Ai\Evidence\EvidenceBundle;
use App\Ai\Gateway;
use App\Models\RecordResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

class EvidenceController extends Controller
{
    /** The keys, current and retired, that sign the log of inferences and the evidence bundles. */
    public function keys(): JsonResponse
    {
        return response()->json(['purpose' => 'Ed25519 keys that sign RelaRiC\'s log of AI inferences and its evidence bundles',
            'key_id' => 'the first 16 hex characters of the SHA-256 of the public key', 'keys' => EvidenceBundle::keys()],
            200, ['Cache-Control' => 'public, max-age=3600', 'Access-Control-Allow-Origin' => '*'], JSON_UNESCAPED_SLASHES);
    }

    /**
     * The verifier page, as it is in tools/evidence-verifier, under a policy of its own that lets only its own script
     * and style run and lets it reach nothing, so it is the same page whether saved and opened offline or served here.
     */
    public function verifier(): Response
    {
        $page = (string) file_get_contents(base_path('tools/evidence-verifier/index.html'));
        $hashes = fn (string $tag) => collect(preg_match_all("#<{$tag}[^>]*>(.*?)</{$tag}>#s", $page, $m) ? $m[1] : [])
            ->map(fn ($body) => "'sha256-".base64_encode(hash('sha256', $body, true))."'")->implode(' ');

        return response($page, 200, ['Content-Type' => 'text/html; charset=UTF-8', 'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; script-src {$hashes('script')}; style-src {$hashes('style')}; connect-src 'none'; form-action 'none'; base-uri 'none'; frame-ancestors 'none'"]);
    }

    public function about(): View
    {
        return view('evidence.about');
    }

    /** A published description's bundle, where the institution offers it to the public; reviewers named only where it chose so. */
    public function bundle(Request $request, string $id): Response
    {
        $catalogue = $request->attributes->get('catalogue');
        $settings = app(Gateway::class)->settings($catalogue->institution->id);
        abort_unless($settings->evidence_public_bundle, 404);
        $unit = $catalogue->find('records', $id) ?? abort(404);

        return self::download(app(EvidenceBundle::class)->build($unit, (bool) $settings->evidence_public_names), $unit);
    }

    public static function download(array $bundle, RecordResource $record): Response
    {
        return response(EvidenceBundle::json($bundle), 200, ['Content-Type' => 'application/json', 'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition' => 'attachment; filename="relaric-evidence-'.$record->id.'.json"']);
    }
}
