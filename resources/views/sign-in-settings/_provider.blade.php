{{-- RelaRiC - an identity provider's fields (AtoM's arOidcPlugin provider settings; SAML 2.0, openric/relaric#75). Needs $p (or null), $x, $matches, $protocols, $roles. Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems. SPDX-License-Identifier: AGPL-3.0-or-later --}}
@php($lang = \App\Support\Vocab::languages())
<label for="{{ $x }}-label">{{ __('Name on the button, after "Sign in with"') }}</label><input id="{{ $x }}-label" name="label" value="{{ $p?->label }}" required maxlength="100">
<label for="{{ $x }}-protocol">{{ __('Protocol') }}</label><select id="{{ $x }}-protocol" name="protocol">@foreach($protocols as $pr)<option value="{{ $pr->notation }}" @selected(($p?->protocol?->notation ?? 'oidc') === $pr->notation)>{{ $pr->label($lang) }}</option>@endforeach</select>
<fieldset><legend>{{ __('OpenID Connect') }}</legend>
<label for="{{ $x }}-issuer">{{ __('Issuer address') }}</label><input id="{{ $x }}-issuer" name="issuer_url" value="{{ $p?->issuer_url }}" placeholder="https://login.microsoftonline.com/&lt;tenant&gt;/v2.0">
<label for="{{ $x }}-client">{{ __('Client ID') }}</label><input id="{{ $x }}-client" name="client_id" value="{{ $p?->client_id }}">
<label for="{{ $x }}-secret">{{ __('Client secret') }}</label><input id="{{ $x }}-secret" name="client_secret" type="password" autocomplete="off" aria-describedby="{{ $x }}-secret-help">
<small id="{{ $x }}-secret-help">{{ $p ? __('Kept encrypted and never shown. Leave it empty to keep the one there.') : __('Kept encrypted and never shown.') }}</small>
<label for="{{ $x }}-scopes">{{ __('Scopes, besides openid') }}</label><input id="{{ $x }}-scopes" name="scopes" value="{{ $p ? implode(' ', array_diff($p->scopes, ['openid'])) : 'email profile' }}">
</fieldset>
<fieldset><legend>{{ __('SAML 2.0') }}</legend>
@if($p?->isSaml())<p>{{ __('Register this installation with the identity provider or federation with its metadata: :url', ['url' => route('sso.saml.metadata', $p)]) }}</p>@endif
<label for="{{ $x }}-metadata">{{ __('The identity provider\'s SAML metadata (XML)') }}</label>
<textarea id="{{ $x }}-metadata" name="saml_metadata" rows="4" aria-describedby="{{ $x }}-metadata-help"></textarea>
<small id="{{ $x }}-metadata-help">{{ $p?->saml_entity_id ? __('Now: :entity. Paste new metadata only to change it, as when the provider changes its certificate.', ['entity' => $p->saml_entity_id]) : __('For SAFIRE, the metadata of the SAFIRE hub; for a Shibboleth identity provider, its own.') }}</small>
<label for="{{ $x }}-entity">{{ __('Entity ID to use, where the metadata names more than one identity provider (optional)') }}</label><input id="{{ $x }}-entity" name="saml_entity_id">
<label for="{{ $x }}-subject">{{ __('Attribute naming the person (empty for the NameID), such as eduPersonPrincipalName') }}</label><input id="{{ $x }}-subject" name="saml_subject_attribute" value="{{ $p?->saml_subject_attribute }}">
<label for="{{ $x }}-email">{{ __('Attribute holding the email address (empty for mail)') }}</label><input id="{{ $x }}-email" name="saml_email_attribute" value="{{ $p?->saml_email_attribute }}">
<label for="{{ $x }}-name">{{ __('Attribute holding the name (empty for displayName)') }}</label><input id="{{ $x }}-name" name="saml_name_attribute" value="{{ $p?->saml_name_attribute }}">
</fieldset>
<label for="{{ $x }}-match">{{ __('How a sign-in finds its account') }}</label><select id="{{ $x }}-match" name="match">@foreach($matches as $m)<option value="{{ $m->notation }}" @selected(($p?->match->notation ?? 'subject') === $m->notation)>{{ $m->label($lang) }}</option>@endforeach</select>
<small>{{ __('By verified email links an existing account the first time it signs in; by subject links only accounts approved from a request.') }}</small>
<label for="{{ $x }}-claim">{{ __('Claim or attribute holding roles (optional), such as realm_access.roles or eduPersonEntitlement') }}</label><input id="{{ $x }}-claim" name="roles_claim" value="{{ $p?->roles_claim }}">
<label for="{{ $x }}-map">{{ __('Roles each claim value gives, one a line: value = role') }}</label>
<textarea id="{{ $x }}-map" name="role_map" rows="3" placeholder="archive-editors = {{ $roles->first()?->name() }}">{{ collect($p?->role_map ?? [])->map(fn ($id, $value) => $value.' = '.($roles->firstWhere('id', $id)?->name() ?? $id))->join("\n") }}</textarea>
<small>{{ __('Roles are added at each sign-in, never taken away.') }}</small>
<label><input type="checkbox" name="accepts_requests" value="1" @checked($p?->accepts_requests ?? true)> {{ __('A sign-in that matches no account asks for one') }}</label>
<label><input type="checkbox" name="is_active" value="1" @checked($p?->is_active ?? true)> {{ __('On') }}</label>
