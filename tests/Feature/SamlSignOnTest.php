<?php

// RelaRiC - SAML 2.0 sign-on (openric/relaric#75). The identity provider is played here: it has a key and a
// self-signed certificate, publishes metadata naming them, and signs the assertions it posts back, so php-saml checks
// the signature, audience, destination, times and the request answered as it would against the SAFIRE hub. A sign-in
// nobody knows asks for an account and signs in once approved, by the attribute the provider is set to read; roles
// come from an attribute; a forged, replayed, unsolicited or key-carrying answer is refused.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Tests\Feature;

use App\Access\RoleService;
use App\Accounts\AccountException;
use App\Accounts\AccountService;
use App\Accounts\RegistrationService;
use App\Accounts\SingleSignOn;
use App\Models\Institution;
use App\Models\RegistrationRequest;
use App\Models\Role;
use App\Models\SignInProvider;
use App\Models\User;
use App\Models\UserIdentity;
use App\Vocabulary\SkosImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use InvalidArgumentException;
use OneLogin\Saml2\Utils as SamlUtils;
use Tests\TestCase;

class SamlSignOnTest extends TestCase
{
    use RefreshDatabase;

    private const IDP = 'https://idp.example.org/idp/shibboleth';

    private Institution $institution;

    private User $admin;

    private SignInProvider $provider;

    /** @var array{key: string, cert: string} PEM */
    private array $idp;

    protected function setUp(): void
    {
        parent::setUp();
        config(['workspace.webhooks_check_hosts' => false]);
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->loadBundledVocabularies();
        app(SkosImporter::class)->import(file_get_contents(base_path('tests/Fixtures/role-type.ttl')));
        $this->institution = Institution::create(['name' => 'Riverside Archives', 'base_iri' => 'https://archives.example.org']);
        app(RoleService::class)->seedDefaults($this->institution);
        $this->admin = app(AccountService::class)->create($this->institution, 'Admin', 'admin@example.org', 'correct horse battery staple');
        app(AccountService::class)->grantTemplateRole($this->admin, 'administrator');
        $this->idp = $this->keyAndCertificate();
        $editor = Role::where('institution_id', $this->institution->id)->get()->first(fn ($r) => $r->name() === 'Editor');
        $this->provider = app(SingleSignOn::class)->save($this->institution, ['protocol' => 'saml', 'label' => 'SAFIRE', 'saml_metadata' => $this->metadata($this->idp['cert']),
            'saml_subject_attribute' => 'eduPersonPrincipalName', 'match' => 'subject', 'roles_claim' => 'eduPersonEntitlement',
            'role_map' => 'urn:mace:example.org:archive-editors = '.$editor->name(), 'accepts_requests' => 1, 'is_active' => 1], $this->admin);
    }

    /** @return array{key: string, cert: string} */
    private function keyAndCertificate(): array
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $cert = openssl_csr_sign(openssl_csr_new(['commonName' => 'idp.example.org'], $key), null, $key, 30, ['digest_alg' => 'sha256']);
        openssl_pkey_export($key, $keyPem);
        openssl_x509_export($cert, $certPem);

        return ['key' => $keyPem, 'cert' => $certPem];
    }

    private function metadata(string $certPem): string
    {
        $cert = trim(preg_replace('/-----[A-Z ]+-----|\s+/', '', $certPem));

        return '<md:EntityDescriptor xmlns:md="urn:oasis:names:tc:SAML:2.0:metadata" xmlns:ds="http://www.w3.org/2000/09/xmldsig#" entityID="'.self::IDP.'">'
            .'<md:IDPSSODescriptor protocolSupportEnumeration="urn:oasis:names:tc:SAML:2.0:protocol">'
            .'<md:KeyDescriptor use="signing"><ds:KeyInfo><ds:X509Data><ds:X509Certificate>'.$cert.'</ds:X509Certificate></ds:X509Data></ds:KeyInfo></md:KeyDescriptor>'
            .'<md:SingleSignOnService Binding="urn:oasis:names:tc:SAML:2.0:bindings:HTTP-Redirect" Location="https://idp.example.org/idp/profile/SAML2/Redirect/SSO"/>'
            .'</md:IDPSSODescriptor></md:EntityDescriptor>';
    }

    /** Off to the identity provider: the ID of the request it was sent. */
    private function start(): string
    {
        $location = $this->get(route('sso.start', $this->provider))->assertRedirect()->headers->get('Location');
        $this->assertStringStartsWith('https://idp.example.org/idp/profile/SAML2/Redirect/SSO?SAMLRequest=', $location);
        parse_str(parse_url($location, PHP_URL_QUERY), $query);
        preg_match('/ID="([^"]+)"/', gzinflate(base64_decode($query['SAMLRequest'])), $m);

        return $m[1];
    }

    /**
     * A signed answer to a request, as the identity provider posts it, base64.
     *
     * @param  array<string, list<string>>  $attributes  by friendly name; each is sent under its OID as federations do
     */
    private function answer(?string $inResponseTo, array $attributes, array $as = []): string
    {
        $oids = ['eduPersonPrincipalName' => 'urn:oid:1.3.6.1.4.1.5923.1.1.1.6', 'mail' => 'urn:oid:0.9.2342.19200300.100.1.3',
            'displayName' => 'urn:oid:2.16.840.1.113730.3.1.241', 'eduPersonEntitlement' => 'urn:oid:1.3.6.1.4.1.5923.1.1.1.7'];
        $shift = isset($as['expired']) ? -7200 : 0;
        $now = gmdate('Y-m-d\TH:i:s\Z', time() + $shift);
        $later = gmdate('Y-m-d\TH:i:s\Z', time() + 300 + $shift);
        $acs = route('sso.saml.acs', $this->provider);
        $audience = $as['audience'] ?? route('sso.saml.metadata', $this->provider);
        $reply = $inResponseTo === null ? '' : ' InResponseTo="'.$inResponseTo.'"';
        $statements = '';
        foreach ($attributes as $name => $values) {
            $statements .= '<saml:Attribute Name="'.$oids[$name].'" FriendlyName="'.$name.'" NameFormat="urn:oasis:names:tc:SAML:2.0:attrname-format:uri">'
                .implode('', array_map(fn ($v) => '<saml:AttributeValue>'.htmlspecialchars($v).'</saml:AttributeValue>', $values)).'</saml:Attribute>';
        }
        $assertion = '<saml:Assertion xmlns:saml="urn:oasis:names:tc:SAML:2.0:assertion" ID="_a'.bin2hex(random_bytes(8)).'" Version="2.0" IssueInstant="'.$now.'">'
            .'<saml:Issuer>'.self::IDP.'</saml:Issuer>'
            .'<saml:Subject><saml:NameID Format="urn:oasis:names:tc:SAML:2.0:nameid-format:transient">_t'.bin2hex(random_bytes(6)).'</saml:NameID>'
            .'<saml:SubjectConfirmation Method="urn:oasis:names:tc:SAML:2.0:cm:bearer"><saml:SubjectConfirmationData NotOnOrAfter="'.$later.'" Recipient="'.$acs.'"'.$reply.'/></saml:SubjectConfirmation></saml:Subject>'
            .'<saml:Conditions NotBefore="'.gmdate('Y-m-d\TH:i:s\Z', time() - 60 + $shift).'" NotOnOrAfter="'.$later.'"><saml:AudienceRestriction><saml:Audience>'.$audience.'</saml:Audience></saml:AudienceRestriction></saml:Conditions>'
            .'<saml:AuthnStatement AuthnInstant="'.$now.'" SessionIndex="_s1"><saml:AuthnContext><saml:AuthnContextClassRef>urn:oasis:names:tc:SAML:2.0:ac:classes:PasswordProtectedTransport</saml:AuthnContextClassRef></saml:AuthnContext></saml:AuthnStatement>'
            .'<saml:AttributeStatement>'.$statements.'</saml:AttributeStatement></saml:Assertion>';
        $signer = $as['signer'] ?? $this->idp;
        $signed = preg_replace('/^<\?xml[^>]*>\s*/', '', SamlUtils::addSign($assertion, $signer['key'], $signer['cert']));
        // php-saml puts the signature first in an assertion; the schema wants it after the Issuer. Moving an enveloped
        // signature does not change what it signs.
        $signed = preg_replace('#(<ds:Signature\b.*?</ds:Signature>)(<saml:Issuer>.*?</saml:Issuer>)#s', '$2$1', $signed, 1);
        if (isset($as['unsigned'])) {
            $signed = $assertion;
        }
        if (isset($as['wrap'])) {
            // Signature wrapping: an unsigned assertion naming someone else, beside the signed one.
            $signed = str_replace($as['wrap'][0], $as['wrap'][1], $assertion).$signed;
        }
        if (isset($as['tamper'])) {
            $signed = str_replace($as['tamper'][0], $as['tamper'][1], $signed);
        }
        $response = '<samlp:Response xmlns:samlp="urn:oasis:names:tc:SAML:2.0:protocol" xmlns:saml="urn:oasis:names:tc:SAML:2.0:assertion" ID="_r'.bin2hex(random_bytes(8)).'"'
            .' Version="2.0" IssueInstant="'.$now.'" Destination="'.$acs.'"'.$reply.'><saml:Issuer>'.self::IDP.'</saml:Issuer>'
            .'<samlp:Status><samlp:StatusCode Value="urn:oasis:names:tc:SAML:2.0:status:Success"/></samlp:Status>'.$signed.'</samlp:Response>';

        return base64_encode($response);
    }

    private function postAnswer(string $answer)
    {
        return $this->post(route('sso.saml.acs', $this->provider), ['SAMLResponse' => $answer]);
    }

    private const THANDI = ['eduPersonPrincipalName' => ['thandi@riverside.ac.za'], 'mail' => ['Thandi@Riverside.ac.za'], 'displayName' => ['Thandi Nkosi'],
        'eduPersonEntitlement' => ['urn:mace:example.org:archive-editors']];

    public function test_an_unknown_sign_in_asks_for_an_account_and_signs_in_by_its_principal_name_once_approved(): void
    {
        $this->postAnswer($this->answer($this->start(), self::THANDI))->assertRedirect(route('sign-in'))->assertSessionHas('status');
        $this->assertGuest();
        $request = RegistrationRequest::sole();
        $this->assertSame(['Thandi Nkosi', 'thandi@riverside.ac.za', 'thandi@riverside.ac.za'], [$request->name, $request->email, $request->subject]);

        $account = app(RegistrationService::class)->approve($request, [], $this->admin);
        $this->postAnswer($this->answer($this->start(), self::THANDI))->assertRedirect(route('discover.home'));
        $this->assertAuthenticatedAs($account);
        $this->assertSame($account->id, UserIdentity::where(['provider_id' => $this->provider->id, 'subject' => 'thandi@riverside.ac.za'])->value('user_id'));
        $this->assertTrue($account->fresh()->roles->contains(fn ($r) => $r->name() === 'Editor'), 'the role the entitlement maps to');
    }

    public function test_forged_replayed_unsolicited_misaddressed_and_key_carrying_answers_are_refused(): void
    {
        $editor = app(AccountService::class)->create($this->institution, 'Editor', 'thandi@riverside.ac.za', 'correct horse battery staple');
        UserIdentity::create(['provider_id' => $this->provider->id, 'subject' => 'thandi@riverside.ac.za', 'user_id' => $editor->id]);

        // Signed by a key the metadata does not name.
        $this->postAnswer($this->answer($this->start(), self::THANDI, ['signer' => $this->keyAndCertificate()]))->assertSessionHasErrors('email');
        $this->assertGuest();
        // Changed after signing: someone else's name put in.
        $this->postAnswer($this->answer($this->start(), self::THANDI, ['tamper' => ['thandi@riverside.ac.za', 'admin@riverside.ac.za']]))->assertSessionHasErrors('email');
        $this->assertGuest();
        // Not signed at all; signed but expired; or a signed assertion wrapped beside an unsigned one naming someone else.
        $this->postAnswer($this->answer($this->start(), self::THANDI, ['unsigned' => true]))->assertSessionHasErrors('email');
        $this->postAnswer($this->answer($this->start(), self::THANDI, ['expired' => true]))->assertSessionHasErrors('email');
        $this->postAnswer($this->answer($this->start(), self::THANDI, ['wrap' => ['thandi@riverside.ac.za', 'admin@riverside.ac.za']]))->assertSessionHasErrors('email');
        $this->assertGuest();

        // For another service provider.
        $this->postAnswer($this->answer($this->start(), self::THANDI, ['audience' => 'https://elsewhere.example.org/sp']))->assertSessionHasErrors('email');
        $this->assertGuest();
        // Answering no request this browser made, or one already answered.
        $this->postAnswer($this->answer(null, self::THANDI))->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->postAnswer($this->answer('_not-asked', self::THANDI))->assertSessionHasErrors('email');
        $this->assertGuest();
        $answer = $this->answer($this->start(), self::THANDI);
        $this->postAnswer($answer)->assertRedirect(route('discover.home'));
        $this->assertAuthenticatedAs($editor);
        auth()->logout();
        $this->postAnswer($answer)->assertSessionHasErrors('email');
        $this->assertGuest();

        // A key value in the message, or an answer too large, is refused before any XML library reads it.
        foreach ([base64_encode('<samlp:Response><ds:KeyInfo><ds:KeyValue><ds:RSAKeyValue><ds:Modulus>AQAB</ds:Modulus></ds:RSAKeyValue></ds:KeyValue></ds:KeyInfo></samlp:Response>'),
            base64_encode(str_repeat('a', 300000)), str_repeat('*', 10)] as $bad) {
            try {
                SingleSignOn::samlGuard($bad);
                $this->fail('an answer the guard should refuse');
            } catch (AccountException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_metadata_is_read_from_the_paste_and_published_for_the_federation(): void
    {
        $this->assertSame([self::IDP, 'https://idp.example.org/idp/profile/SAML2/Redirect/SSO'], [$this->provider->saml_entity_id, $this->provider->saml_sso_url]);
        $this->assertCount(1, $this->provider->saml_certificates);
        $this->assertTrue($this->provider->fresh()->isSaml());
        $sp = $this->get(route('sso.saml.metadata', $this->provider))->assertOk()->assertHeader('Content-Type', 'application/samlmetadata+xml');
        $this->assertStringContainsString('entityID="'.route('sso.saml.metadata', $this->provider).'"', $sp->getContent());
        $this->assertStringContainsString(route('sso.saml.acs', $this->provider), $sp->getContent());
        $this->get(route('sign-in'))->assertOk()->assertSee('Sign in with SAFIRE');

        // Saving again without new metadata keeps what is there; bad metadata is refused with a reason.
        app(SingleSignOn::class)->save($this->institution, ['protocol' => 'saml', 'label' => 'SAFIRE hub', 'match' => 'subject', 'is_active' => 1], $this->admin, $this->provider);
        $this->assertSame([self::IDP, 'SAFIRE hub'], [$this->provider->fresh()->saml_entity_id, $this->provider->fresh()->label]);
        foreach (['<not-metadata/>', str_replace('https://idp.example.org/idp/profile', 'http://idp.example.org/idp/profile', $this->metadata($this->idp['cert']))] as $bad) {
            try {
                app(SingleSignOn::class)->save($this->institution, ['protocol' => 'saml', 'label' => 'Bad', 'saml_metadata' => $bad, 'match' => 'subject'], $this->admin);
                $this->fail('metadata that should be refused');
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
        // An OpenID Connect provider is untouched by any of this.
        $this->assertFalse(SignInProvider::make()->isSaml());
    }

    public function test_a_comment_inside_a_name_and_a_document_type_do_not_sign_in_as_someone_else(): void
    {
        $editor = app(AccountService::class)->create($this->institution, 'Editor', 'thandi@riverside.ac.za', 'correct horse battery staple');
        UserIdentity::create(['provider_id' => $this->provider->id, 'subject' => 'thandi@riverside.ac.za', 'user_id' => $editor->id]);

        // The comment attack (CVE-2017-11427 and its kin): the provider signs a name the attacker holds, and a comment
        // is put in after signing. Canonical XML drops comments, so the signature still holds; a reader that stops at
        // the first text node would see thandi@riverside.ac.za. RelaRiC must see the whole name, or refuse.
        $held = 'thandi@riverside.ac.za.attacker.example';
        $attacker = ['eduPersonPrincipalName' => [$held], 'mail' => [$held], 'displayName' => ['Attacker']];
        $this->postAnswer($this->answer($this->start(), $attacker, ['tamper' => [$held, 'thandi@riverside.ac.za<!---->.attacker.example']]));
        $this->assertGuest();
        $this->assertNotSame('thandi@riverside.ac.za', RegistrationRequest::query()->latest('id')->value('subject'));

        // A document type in the answer, whether or not it declares an entity, is refused before the answer is read.
        foreach (['<!DOCTYPE samlp:Response>', '<!DOCTYPE samlp:Response [<!ENTITY who "thandi@riverside.ac.za">]>',
            '<!DOCTYPE samlp:Response [<!ENTITY who SYSTEM "file:///etc/passwd">]>'] as $doctype) {
            $answer = base64_encode('<?xml version="1.0"?>'.$doctype.base64_decode($this->answer($this->start(), self::THANDI)));
            $this->postAnswer($answer)->assertSessionHasErrors('email');
            $this->assertGuest();
        }
    }
}
