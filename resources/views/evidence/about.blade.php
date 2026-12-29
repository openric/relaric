{{-- RelaRiC - what is recorded about AI in the catalogue and how anyone can check it (openric/relaric#59, after Heratio's /evidence/about). Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems. SPDX-License-Identifier: AGPL-3.0-or-later --}}
@extends('layouts.public')
@section('title', __('AI in this catalogue: what is recorded and how to check it'))
@section('content')
<h1>{{ __('AI in this catalogue: what is recorded and how to check it') }}</h1>

<h2>{{ __('What is recorded') }}</h2>
<p>{{ __('Every time an AI model answers a request about a description (a summary, names found in the text, subject terms, a translation, the text read from a page, the condition of an object), the answer is written to a log of inferences: the service, the model and its version, when, which field, and a fingerprint (a SHA-256 hash) of what was sent and what came back, with a short excerpt.') }}</p>
<p>{{ __('Each entry holds the fingerprint of the one before it and is signed with the institution\'s Ed25519 key, so no entry can be changed, removed or slipped in without breaking the chain. The log can only be added to.') }}</p>

<h2>{{ __('What a person did with it') }}</h2>
<p>{{ __('No AI output changes a description by itself. It becomes a proposal, and a member of staff accepts it, edits it before accepting it, or rejects it, and their decision is kept with the date. Each contribution states its status: accepted, edited, rejected, awaiting review, or not reviewed when nothing was proposed from it, so it changed nothing. A status is never left out.') }}</p>
<p>{{ __('The review policy of each AI service the institution registered is kept in every version, so the policy in force on the day of each contribution can be shown.') }}</p>

<h2>{{ __('How to check it') }}</h2>
<p>{{ __('Where the institution offers it, a published description shows its AI history and an evidence bundle to download: one file with the signed entries, the links of the chain between them, the decisions, the policies, the keys and a plain-language read-me, all signed together.') }}</p>
<ol>
    <li>{{ __('Keep a copy of the institution\'s published keys:') }} <a href="{{ route('evidence.keys') }}"><code>/.well-known/ai-inference-pubkey</code></a></li>
    <li>{{ __('Open the verifier, which runs in your browser, uploads nothing and works offline once saved:') }} <a href="{{ route('evidence.verifier') }}">{{ __('Evidence bundle verifier') }}</a></li>
    <li>{{ __('Or run the command-line verifier, one PHP file with no other code:') }} <code>php verify.php bundle.json --keys published-keys.json</code></li>
</ol>
<p>{{ __('The verifier is open source (AGPL), and the same one checks bundles from Heratio. Changing a single byte of an entry, a decision or a policy makes the check fail and names the item.') }}</p>

<h2>{{ __('What it does not prove') }}</h2>
<p>{{ __('It shows that the entries were signed with the named key and are unchanged, and that the decisions and policies are as the institution signed them. A decision is only as trustworthy as the institution\'s signature on the bundle. It is evidence, not a certificate of legal compliance.') }}</p>
@endsection
