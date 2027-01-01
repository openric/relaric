<?php

// RelaRiC - single sign-on through the institution's identity providers (roadmap phase 12b, ADR 0021).
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// After AtoM's arOidcPlugin, by OpenID Connect's authorisation code flow with PKCE. A sign-in finds its account by the
// provider's subject, once linked; before that, by email where the provider is set to match by verified email. A
// sign-in that finds no account becomes a request for one, which an administrator approves or rejects as any request
// is, on Dr Johan Pieterse's choice of 3 November 2026; AtoM made the account at once. Roles a claim names are added
// as the provider maps them, never taken away. A disabled account is refused.
//
// SAML 2.0 (openric/relaric#75): the same finding of an account, after OneLogin's php-saml has checked the answer's
// signature against the certificate in the identity provider's metadata, its audience, destination, times and that it
// answers the request this browser made (once: the request's ID is taken out of the session). php-saml signs nothing
// here: RelaRiC sends unsigned requests and needs signed assertions. ponytail: no service provider key pair, so no
// encrypted assertions; SAFIRE and Shibboleth accept that, and a key is the upgrade if an identity provider insists.

namespace App\Accounts;

use App\Access\RoleService;
use App\Accounts\Oidc\Client;
use App\Audit\AuditLog;
use App\Models\Concept;
use App\Models\Institution;
use App\Models\RegistrationRequest;
use App\Models\Role;
use App\Models\SignInProvider;
use App\Models\User;
use App\Models\UserIdentity;
use App\Support\Vocab;
use App\Webhooks\Webhooks;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use InvalidArgumentException;
use OneLogin\Saml2\Auth as SamlAuth;
use OneLogin\Saml2\Constants as Saml;
use OneLogin\Saml2\IdPMetadataParser;
use OneLogin\Saml2\Settings;
use OneLogin\Saml2\Utils as SamlUtils;
use RobRichards\XMLSecLibs\XMLSecurityDSig;
use RobRichards\XMLSecLibs\XMLSecurityKey;

class SingleSignOn
{
    /** The largest SAML answer read, in bytes once decoded; real ones are a few kilobytes. */
    private const SAML_MAX_BYTES = 262144;

    /**
     * Attribute names and their OIDs as identity federations send them (eduPerson and inetOrgPerson): a provider set to
     * mail finds urn:oid:0.9.2342.19200300.100.1.3 as well.
     */
    private const SAML_OIDS = ['mail' => 'urn:oid:0.9.2342.19200300.100.1.3', 'displayName' => 'urn:oid:2.16.840.1.113730.3.1.241',
        'eduPersonPrincipalName' => 'urn:oid:1.3.6.1.4.1.5923.1.1.1.6', 'eduPersonAffiliation' => 'urn:oid:1.3.6.1.4.1.5923.1.1.1.1',
        'eduPersonScopedAffiliation' => 'urn:oid:1.3.6.1.4.1.5923.1.1.1.9', 'eduPersonEntitlement' => 'urn:oid:1.3.6.1.4.1.5923.1.1.1.7',
        'givenName' => 'urn:oid:2.5.4.42', 'sn' => 'urn:oid:2.5.4.4', 'cn' => 'urn:oid:2.5.4.3'];

    public function __construct(private AccountService $accounts, private RoleService $roles) {}

    public function client(SignInProvider $provider): Client
    {
        $client = new Client($provider->issuer_url, $provider->client_id, $provider->client_secret);
        $client->setRedirectURL(route('sso.callback', $provider));
        $client->addScope($provider->scopes ?: ['openid', 'email', 'profile']);
        $client->setCodeChallengeMethod('S256');

        return $client;
    }

    /**
     * Finish a sign-in the provider sent back: the account to sign in, or null when the sign-in became a request for one.
     *
     * @param  array<string, mixed>  $answer  the query the provider sent back (code, state, or error)
     */
    public function finish(SignInProvider $provider, array $answer): ?User
    {
        $provider->is_active || throw new AccountException(__('This way of signing in is switched off.'));
        $client = $this->client($provider);
        $previous = $_REQUEST;
        $_REQUEST = $answer;
        try {
            $client->authenticate();
        } finally {
            $_REQUEST = $previous;
        }
        $claims = json_decode(json_encode($client->getVerifiedClaims()), true) ?: [];
        // The library checks a nonce and an expiry only when the token has them; a token here must have both.
        (isset($claims['nonce'], $claims['exp'])) || throw new AccountException(__('The provider\'s token had no nonce or no expiry, so it was not accepted.'));
        $subject = (string) ($claims['sub'] ?? throw new AccountException(__('The provider did not say who signed in.')));
        $access = json_decode(json_encode($client->getAccessTokenPayload()), true) ?: [];
        $roles = $provider->roles_claim ? (array) (Arr::get($access, $provider->roles_claim) ?? Arr::get($claims, $provider->roles_claim) ?? []) : [];

        return $this->identify($provider, $subject, (string) ($claims['email'] ?? ''), filter_var($claims['email_verified'] ?? false, FILTER_VALIDATE_BOOLEAN),
            (string) ($claims['name'] ?? trim(($claims['given_name'] ?? '').' '.($claims['family_name'] ?? ''))), $roles);
    }

    /**
     * The account a sign-in is for, whichever protocol brought it: by the identity linked before, else by verified
     * email where the provider matches by email, else a request for an account (null).
     *
     * @param  list<mixed>  $roleValues  the values of the provider's roles claim or attribute
     */
    private function identify(SignInProvider $provider, string $subject, string $email, bool $verified, string $name, array $roleValues): ?User
    {
        $email = mb_strtolower(trim($email));
        $identity = UserIdentity::where(['provider_id' => $provider->id, 'subject' => $subject])->with('user')->first();
        $user = $identity?->user;
        if ($user === null && $provider->match->notation === 'email' && $verified && $email !== '') {
            $user = User::where(['institution_id' => $provider->institution_id, 'email' => $email])->first();
        }
        if ($user === null) {
            $this->request($provider, $subject, $email, $name);

            return null;
        }
        $user->isDisabled() && throw new AccountException(__('This account is disabled.'));
        $user->institution_id === $provider->institution_id || throw new AccountException(__('This account belongs to another institution.'));
        UserIdentity::updateOrCreate(['provider_id' => $provider->id, 'subject' => $subject], ['user_id' => $user->id, 'email' => $email ?: null, 'last_signed_in_at' => now()]);
        $this->addRoles($provider, $user, $roleValues);

        return $user;
    }

    /** A sign-in nobody knows: a request for an account, once, for an administrator to decide. */
    private function request(SignInProvider $provider, string $subject, string $email, string $name): void
    {
        $provider->accepts_requests || throw new AccountException(__('No account here is linked to that sign-in. Ask an administrator to make one.'));
        $email !== '' || throw new AccountException(__('The provider did not give an email address, which a request for an account needs.'));
        $pending = RegistrationRequest::where(['provider_id' => $provider->id, 'subject' => $subject])->whereNull('approved_at')->whereNull('rejected_at')->exists();
        $pending || RegistrationRequest::create(['institution_id' => $provider->institution_id, 'name' => trim($name) ?: $email, 'email' => $email,
            // Never used: the account signs in through the provider. A password can be set later by the usual link.
            'password' => Hash::make(Str::random(64)), 'reason' => __('Signed in with :provider.', ['provider' => $provider->label]),
            'provider_id' => $provider->id, 'subject' => $subject]);
    }

    /** The roles a claim names, added as the provider maps them (AtoM's set_groups_from_attributes); none taken away. */
    private function addRoles(SignInProvider $provider, User $user, array $values): void
    {
        if (! $provider->roles_claim || ! $provider->role_map) {
            return;
        }
        $roleIds = array_values(array_intersect_key($provider->role_map, array_flip(array_map('strval', $values))));
        foreach (Role::where('institution_id', $user->institution_id)->where('is_system', false)->whereIn('id', $roleIds)->get() as $role) {
            $user->roles()->where('roles.id', $role->id)->exists() || $this->roles->addMember($role, $user);
        }
    }

    /** php-saml's settings for one SAML provider: this installation as the service provider, the institution's as the identity provider. */
    public function samlSettings(SignInProvider $provider): array
    {
        return ['strict' => true, 'debug' => false,
            'sp' => ['entityId' => route('sso.saml.metadata', $provider), 'NameIDFormat' => Saml::NAMEID_UNSPECIFIED,
                'assertionConsumerService' => ['url' => route('sso.saml.acs', $provider), 'binding' => Saml::BINDING_HTTP_POST]],
            'idp' => ['entityId' => (string) $provider->saml_entity_id,
                'singleSignOnService' => ['url' => (string) $provider->saml_sso_url, 'binding' => Saml::BINDING_HTTP_REDIRECT],
                'x509certMulti' => ['signing' => (array) $provider->saml_certificates]],
            'security' => ['wantAssertionsSigned' => true, 'wantMessagesSigned' => false, 'authnRequestsSigned' => false, 'wantNameId' => false,
                'requestedAuthnContext' => false, 'wantXMLValidation' => true, 'rejectUnsolicitedResponsesWithInResponseTo' => true,
                'destinationStrictlyMatches' => true, 'signatureAlgorithm' => XMLSecurityKey::RSA_SHA256, 'digestAlgorithm' => XMLSecurityDSig::SHA256,
                'rejectDeprecatedAlgorithm' => true]];
    }

    /** Where to send the browser to sign in, with the request's ID to keep for the answer. @return array{0: string, 1: string} */
    public function samlStart(SignInProvider $provider): array
    {
        $auth = new SamlAuth($this->samlSettings($provider));
        $url = $auth->login(null, [], false, false, true);

        return [$url, (string) $auth->getLastRequestID()];
    }

    /**
     * Finish a SAML sign-in from the answer the identity provider posted: the account, or null for a request for one.
     *
     * @param  string|null  $requestId  the ID of the request this browser made, taken out of its session
     * @param  string  $answer  the posted SAMLResponse, base64 as sent
     */
    public function samlFinish(SignInProvider $provider, ?string $requestId, string $answer): ?User
    {
        $provider->is_active || throw new AccountException(__('This way of signing in is switched off.'));
        $requestId || throw new AccountException(__('This browser did not start a sign-in with that provider, or it was used already. Start again.'));
        self::samlGuard($answer);
        // php-saml checks the answer's Destination against the address it was posted to, which it reads from $_SERVER;
        // behind the proxy that is the inside address, so it is given this provider's answer address instead.
        $acs = parse_url(route('sso.saml.acs', $provider));
        SamlUtils::setSelfProtocol($acs['scheme']);
        SamlUtils::setSelfHost($acs['host']);
        SamlUtils::setSelfPort($acs['port'] ?? ($acs['scheme'] === 'https' ? 443 : 80));
        [$previous, $server] = [$_POST, $_SERVER];
        $_POST = ['SAMLResponse' => $answer];
        $_SERVER['REQUEST_URI'] = $acs['path'];
        unset($_SERVER['QUERY_STRING']);
        try {
            $auth = new SamlAuth($this->samlSettings($provider));
            $auth->processResponse($requestId);
        } catch (AccountException $e) {
            throw $e;
        } catch (\Exception $e) {
            // php-saml refuses some answers by throwing (a document type, a malformed answer), not through getErrors():
            // a refusal like the others, not a server error (1 January 2027).
            throw new AccountException(__('The provider\'s answer was not accepted: :why', ['why' => mb_substr($e->getMessage(), 0, 300)]));
        } finally {
            [$_POST, $_SERVER] = [$previous, $server];
        }
        $auth->getErrors() === [] || throw new AccountException(__('The provider\'s answer was not accepted: :why', ['why' => mb_substr((string) $auth->getLastErrorReason(), 0, 300)]));
        $auth->isAuthenticated() || throw new AccountException(__('The provider did not say who signed in.'));
        $attributes = $auth->getAttributes() + $auth->getAttributesWithFriendlyName();
        $first = fn (?string $name, string $default) => (string) ($this->samlValues($attributes, $name ?: $default)[0] ?? '');
        $subject = $provider->saml_subject_attribute ? $first($provider->saml_subject_attribute, '') : (string) $auth->getNameId();
        $subject !== '' || throw new AccountException(__('The provider did not say who signed in.'));
        // An identity provider asserts the address in a signed assertion, so it counts as verified for matching by email.
        $email = $first($provider->saml_email_attribute, 'mail');
        $name = $first($provider->saml_name_attribute, 'displayName');
        $roles = $provider->roles_claim ? $this->samlValues($attributes, $provider->roles_claim) : [];

        return $this->identify($provider, $subject, $email, $email !== '', $name, $roles);
    }

    /**
     * Refuse an answer before any XML library reads it: too large, or carrying a key value. xmlseclibs 4.0.2 does not
     * limit the size of an RSA key given in a message (GHSA-c6f7-963g-57x7, no fixed 4.x release on 29 December 2026);
     * RelaRiC checks signatures only against the certificate in the metadata, so a key value in a message is never
     * needed, and refusing it closes that advisory here.
     */
    public static function samlGuard(string $answer): void
    {
        $xml = strlen($answer) <= self::SAML_MAX_BYTES * 2 ? base64_decode($answer, true) : false;
        ($xml !== false && strlen($xml) <= self::SAML_MAX_BYTES) || throw new AccountException(__('The provider\'s answer was not accepted: it is not a SAML answer of a size RelaRiC reads.'));
        preg_match('/KeyValue\b/', $xml) === 0 || throw new AccountException(__('The provider\'s answer was not accepted: it carries a key of its own, which RelaRiC does not read.'));
    }

    /** @return list<string> an attribute's values, found by its name, its friendly name or the OID federations use for it */
    private function samlValues(array $attributes, string $name): array
    {
        foreach (array_filter([$name, self::SAML_OIDS[$name] ?? null, array_search($name, self::SAML_OIDS, true) ?: null]) as $key) {
            if (isset($attributes[$key])) {
                return array_values(array_map('strval', (array) $attributes[$key]));
            }
        }

        return [];
    }

    /** What the institution registers with its identity provider or federation: this installation's SAML metadata. */
    public function samlMetadata(SignInProvider $provider): string
    {
        $settings = new Settings($this->samlSettings($provider), true);
        $metadata = $settings->getSPMetadata();
        $settings->validateMetadata($metadata) === [] || throw new AccountException(__('The service provider metadata did not validate.'));

        return $metadata;
    }

    /** Link the identity a request was made from to the account its approval made. */
    public function linkApproved(RegistrationRequest $request, User $account): void
    {
        if ($request->provider_id && $request->subject) {
            UserIdentity::updateOrCreate(['provider_id' => $request->provider_id, 'subject' => $request->subject], ['user_id' => $account->id, 'email' => $request->email]);
        }
    }

    public function save(Institution $institution, array $data, User $actor, ?SignInProvider $provider = null): SignInProvider
    {
        $label = trim((string) ($data['label'] ?? '')) ?: throw new InvalidArgumentException(__('Give the provider a name for its button.'));
        $protocol = Concept::choices(Vocab::BASE.'sign-in-protocol/')->where('notation', (string) ($data['protocol'] ?? ($provider?->protocol?->notation ?? 'oidc')))->first()
            ?? throw new InvalidArgumentException(__(':value is not in the list', ['value' => $data['protocol'] ?? '']));
        if ($protocol->notation === 'saml') {
            return $this->saveSaml($institution, $data, $actor, $provider, $label, $protocol);
        }
        $issuer = rtrim(trim((string) ($data['issuer_url'] ?? '')), '/');
        (str_starts_with($issuer, 'https://') && Webhooks::publicUrl($issuer))
            || throw new InvalidArgumentException(__('The issuer is the provider\'s public https address, such as https://login.microsoftonline.com/<tenant>/v2.0.'));
        $clientId = trim((string) ($data['client_id'] ?? '')) ?: throw new InvalidArgumentException(__('Give the client ID the provider issued.'));
        $secret = trim((string) ($data['client_secret'] ?? ''));
        ($secret !== '' || $provider?->client_secret) || throw new InvalidArgumentException(__('Give the client secret the provider issued.'));
        [$match, $map] = [$this->match($data), $this->roleMap($institution, $data)];
        $scopes = array_values(array_unique(['openid', ...array_filter(preg_split('/[\s,]+/', (string) ($data['scopes'] ?? 'email profile')))]));
        $fields = ['label' => $label, 'protocol_id' => $protocol->id, 'issuer_url' => $issuer, 'client_id' => $clientId, 'scopes' => $scopes, 'match_id' => $match->id,
            'roles_claim' => trim((string) ($data['roles_claim'] ?? '')) ?: null, 'role_map' => $map ?: null,
            'accepts_requests' => ! empty($data['accepts_requests']), 'is_active' => ! empty($data['is_active'])] + ($secret !== '' ? ['client_secret' => $secret] : []);

        return AuditLog::actingAs($actor, fn () => $provider ? tap($provider)->update($fields)
            : SignInProvider::create($fields + ['institution_id' => $institution->id, 'created_by_id' => $actor->id]));
    }

    /** A SAML provider: the identity provider's entity ID, address and certificates read from the metadata pasted in. */
    private function saveSaml(Institution $institution, array $data, User $actor, ?SignInProvider $provider, string $label, Concept $protocol): SignInProvider
    {
        $xml = trim((string) ($data['saml_metadata'] ?? ''));
        $fields = [];
        if ($xml !== '') {
            strlen($xml) <= 1048576 || throw new InvalidArgumentException(__('The metadata is larger than RelaRiC reads (1 MB). Paste the metadata of the one identity provider, not a whole federation.'));
            try {
                $idp = IdPMetadataParser::parseXML($xml, trim((string) ($data['saml_entity_id'] ?? '')) ?: null, null, Saml::BINDING_HTTP_REDIRECT)['idp'] ?? [];
            } catch (\Throwable) {
                $idp = [];
            }
            $url = (string) ($idp['singleSignOnService']['url'] ?? '');
            $certificates = array_values(array_filter((array) ($idp['x509certMulti']['signing'] ?? [$idp['x509cert'] ?? ''])));
            (($idp['entityId'] ?? '') !== '' && $certificates !== [])
                || throw new InvalidArgumentException(__('That metadata names no identity provider with a signing certificate.'));
            (str_starts_with($url, 'https://') && Webhooks::publicUrl($url))
                || throw new InvalidArgumentException(__('The identity provider\'s single sign-on address must be a public https address, for the HTTP-Redirect binding.'));
            $fields = ['saml_entity_id' => $idp['entityId'], 'saml_sso_url' => $url, 'saml_certificates' => $certificates];
        } elseif (! $provider?->saml_entity_id) {
            throw new InvalidArgumentException(__('Paste the identity provider\'s SAML metadata.'));
        }
        $attribute = fn (string $key) => trim((string) ($data[$key] ?? '')) ?: null;
        $fields += ['label' => $label, 'protocol_id' => $protocol->id, 'issuer_url' => null, 'client_id' => null, 'client_secret' => null, 'scopes' => [],
            'match_id' => $this->match($data)->id, 'roles_claim' => $attribute('roles_claim'), 'role_map' => $this->roleMap($institution, $data) ?: null,
            'saml_subject_attribute' => $attribute('saml_subject_attribute'), 'saml_email_attribute' => $attribute('saml_email_attribute'),
            'saml_name_attribute' => $attribute('saml_name_attribute'), 'accepts_requests' => ! empty($data['accepts_requests']), 'is_active' => ! empty($data['is_active'])];

        return AuditLog::actingAs($actor, fn () => $provider ? tap($provider)->update($fields)
            : SignInProvider::create($fields + ['institution_id' => $institution->id, 'created_by_id' => $actor->id]));
    }

    private function match(array $data): Concept
    {
        return Concept::choices(Vocab::BASE.'sign-in-match/')->where('notation', (string) ($data['match'] ?? 'subject'))->first()
            ?? throw new InvalidArgumentException(__(':value is not in the list', ['value' => $data['match'] ?? '']));
    }

    /** @return array<string, string> each claim or attribute value and the role it gives */
    private function roleMap(Institution $institution, array $data): array
    {
        $map = [];
        foreach (preg_split('/\R/', (string) ($data['role_map'] ?? '')) as $line) {
            if (trim($line) === '') {
                continue;
            }
            [$value, $role] = array_map('trim', explode('=', $line, 2) + [1 => '']);
            $map[$value] = Role::where('institution_id', $institution->id)->where('is_system', false)->get()->first(fn ($r) => $r->id === $role || mb_strtolower((string) $r->name()) === mb_strtolower($role))?->id
                ?? throw new InvalidArgumentException(__('No role here is called :role.', ['role' => $role]));
        }

        return $map;
    }
}
