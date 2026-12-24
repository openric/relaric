<?php

// RelaRiC - passkeys and security keys as a second factor (openric/relaric#41), with a software authenticator made
// here: a P-256 key, its credential in CBOR as WebAuthn's "none" attestation, and signed assertions. Registration,
// sign-in, the signature counter, a replayed or foreign answer, the policy, removal, and the audit trail.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Tests\Feature;

use App\Access\RoleService;
use App\Accounts\AccountService;
use App\Accounts\TwoFactor;
use App\Models\Institution;
use App\Models\Passkey;
use App\Models\User;
use App\Vocabulary\SkosImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use OpenSSLAsymmetricKey;
use Tests\TestCase;

class PasskeyTest extends TestCase
{
    use RefreshDatabase;

    private Institution $institution;

    private User $admin;

    private OpenSSLAsymmetricKey $key;

    private string $credentialId;

    private int $counter = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->loadBundledVocabularies();
        app(SkosImporter::class)->import(file_get_contents(base_path('tests/Fixtures/role-type.ttl')));
        $this->institution = Institution::create(['name' => 'Riverside Archives', 'base_iri' => 'https://archives.example.org']);
        app(RoleService::class)->seedDefaults($this->institution);
        $this->admin = app(AccountService::class)->create($this->institution, 'Admin', 'admin@example.org', 'correct horse battery staple');
        app(AccountService::class)->grantTemplateRole($this->admin, 'administrator');
        $this->key = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
        $this->credentialId = random_bytes(32);
    }

    public function test_a_passkey_is_registered_and_signs_in_as_the_second_factor(): void
    {
        $this->actingAs($this->admin)->get(route('two-factor.show'))->assertOk()->assertSee('Add a passkey or security key');
        $registered = $this->register('Office YubiKey');
        $this->assertSame(200, $registered->status(), (string) $registered->getContent());
        $registered->assertJson(['redirect' => route('two-factor.show')]);
        $passkey = Passkey::sole();
        $this->assertSame(['Office YubiKey', $this->host()], [$passkey->name, $passkey->relying_party]);
        $this->assertStringContainsString('BEGIN PUBLIC KEY', $passkey->public_key, 'only the public key is kept');
        $this->assertCount(10, $this->admin->fresh()->two_factor_recovery_codes, 'the first second factor brings recovery codes');
        $this->assertTrue(app(TwoFactor::class)->enabled($this->admin->fresh()));
        $this->actingAs($this->admin)->get(route('two-factor.show'))->assertSee('Office YubiKey');
        $this->register('Same key again')->assertStatus(422);

        // The password is half: the passkey is the other.
        auth()->logout();
        $this->post(route('sign-in'), ['email' => 'admin@example.org', 'password' => 'correct horse battery staple'])->assertRedirect(route('two-factor.challenge'));
        $this->assertGuest();
        $this->get(route('two-factor.challenge'))->assertOk()->assertSee('Use a passkey or security key');
        $answer = $this->assertion($this->challenge(route('two-factor.passkey.options')));
        $this->postJson(route('two-factor.passkey'), ['response' => $answer])->assertOk()->assertJsonStructure(['redirect']);
        $this->assertAuthenticatedAs($this->admin);
        $this->assertSame(1, $passkey->fresh()->sign_count);
        $this->assertNotNull($passkey->fresh()->last_used_at);

        // The same answer again: its challenge was good once.
        auth()->logout();
        $this->post(route('sign-in'), ['email' => 'admin@example.org', 'password' => 'correct horse battery staple']);
        $this->postJson(route('two-factor.passkey'), ['response' => $answer])->assertStatus(422);
        // A key that counts backwards may be a copy.
        $this->counter = 0;
        $this->postJson(route('two-factor.passkey'), ['response' => $this->assertion($this->challenge(route('two-factor.passkey.options')))])->assertStatus(422);
        // A page at another address.
        $this->counter = 5;
        $this->postJson(route('two-factor.passkey'), ['response' => $this->assertion($this->challenge(route('two-factor.passkey.options')), 'https://elsewhere.example.org')])->assertStatus(422);
        $this->assertGuest();
        $this->postJson(route('two-factor.passkey'), ['response' => $this->assertion($this->challenge(route('two-factor.passkey.options')))])->assertOk();
        $this->assertAuthenticatedAs($this->admin);

        $actions = DB::table('audit_log')->where('subject_id', $this->admin->id)->pluck('after')->map(fn ($a) => array_keys((array) json_decode((string) $a, true)))->flatten()->all();
        $this->assertContains('passkey', $actions, 'the registration is audited');
        $this->assertContains('passkey_used', $actions, 'each use is audited');
        $this->assertContains('second_factor', $actions);
    }

    public function test_the_policy_keeps_the_last_factor_and_removal_is_audited(): void
    {
        $this->actingAs($this->admin)->register('Laptop');
        $passkey = Passkey::sole();
        $this->institution->update(['two_factor_policy_id' => DB::table('concepts')->where('iri', 'like', '%two-factor-policy/required')->value('id'), 'two_factor_policy_since' => now()]);
        $this->actingAs($this->admin->fresh())->post(route('passkeys.remove', $passkey))->assertSessionHasErrors('passkey');
        $this->assertModelExists($passkey);

        // Another account's passkey is not found from here.
        $other = app(AccountService::class)->create($this->institution, 'Reader', 'reader@example.org', 'correct horse battery staple');
        $this->actingAs($other)->post(route('passkeys.remove', $passkey))->assertNotFound();

        $this->institution->update(['two_factor_policy_id' => DB::table('concepts')->where('iri', 'like', '%two-factor-policy/optional')->value('id')]);
        $this->actingAs($this->admin->fresh())->post(route('passkeys.remove', $passkey))->assertRedirect(route('two-factor.show'));
        $this->assertModelMissing($passkey);
        $this->assertNull($this->admin->fresh()->two_factor_recovery_codes, 'no second factor left, no recovery codes');
        $this->assertSame(1, DB::table('audit_log')->where('subject_id', $this->admin->id)->whereNotNull('before')->where('before', 'like', '%Laptop%')->count());

        // An administrator turning two-factor off for an account that lost its devices removes its passkeys too.
        $this->actingAs($this->admin)->register('Phone');
        $this->actingAs($this->admin)->post(route('accounts.two-factor.reset', $this->admin))->assertRedirect();
        $this->assertSame(0, Passkey::count());
        $this->assertFalse(app(TwoFactor::class)->enabled($this->admin->fresh()));
    }

    public function test_a_registration_from_another_address_or_without_its_challenge_is_refused(): void
    {
        $challenge = $this->actingAs($this->admin)->challenge(route('passkeys.options'));
        $this->postJson(route('passkeys.register'), ['name' => 'Key', 'response' => $this->attestation($challenge, 'https://elsewhere.example.org')])
            ->assertStatus(422)->assertJson(['error' => 'The passkey was asked for by another address.']);
        $this->actingAs($this->admin)->postJson(route('passkeys.register'), ['name' => 'Key', 'response' => $this->attestation($challenge)])->assertStatus(422);
        $this->assertSame(0, Passkey::count());
    }

    private function register(string $name): TestResponse
    {
        return $this->postJson(route('passkeys.register'), ['name' => $name, 'response' => $this->attestation($this->challenge(route('passkeys.options')))]);
    }

    private function challenge(string $url): string
    {
        return $this->postJson($url)->assertOk()->json('publicKey.challenge');
    }

    /** @return array{clientDataJSON: string, attestationObject: string} */
    private function attestation(string $challenge, ?string $origin = null): array
    {
        $origin ??= $this->origin();
        $ec = openssl_pkey_get_details($this->key)['ec'];
        $cose = self::map([1 => 2, 3 => -7, -1 => 1, -2 => self::bytes(str_pad($ec['x'], 32, "\0", STR_PAD_LEFT)), -3 => self::bytes(str_pad($ec['y'], 32, "\0", STR_PAD_LEFT))])->cbor;
        $authData = hash('sha256', $this->host(), true)."\x41".pack('N', 0).str_repeat("\0", 16).pack('n', strlen($this->credentialId)).$this->credentialId.$cose;
        $clientData = json_encode(['type' => 'webauthn.create', 'challenge' => $challenge, 'origin' => $origin]);

        return ['clientDataJSON' => self::b64($clientData), 'attestationObject' => self::b64(self::map(['fmt' => 'none', 'attStmt' => self::map([]), 'authData' => self::bytes($authData)])->cbor)];
    }

    /** @return array{id: string, clientDataJSON: string, authenticatorData: string, signature: string} */
    private function assertion(string $challenge, ?string $origin = null): array
    {
        $origin ??= $this->origin();
        $authData = hash('sha256', $this->host(), true)."\x01".pack('N', ++$this->counter);
        $clientData = json_encode(['type' => 'webauthn.get', 'challenge' => $challenge, 'origin' => $origin]);
        openssl_sign($authData.hash('sha256', $clientData, true), $signature, $this->key, OPENSSL_ALGO_SHA256);

        return ['id' => self::b64($this->credentialId), 'clientDataJSON' => self::b64($clientData), 'authenticatorData' => self::b64($authData), 'signature' => self::b64($signature)];
    }

    /** The address the test's requests go to, as the browser would give it: scheme, host and any port. */
    private function origin(): string
    {
        $url = parse_url((string) config('app.url'));

        return $url['scheme'].'://'.$url['host'].(isset($url['port']) ? ':'.$url['port'] : '');
    }

    private function host(): string
    {
        return (string) parse_url((string) config('app.url'), PHP_URL_HOST);
    }

    private static function b64(string $binary): string
    {
        return rtrim(strtr(base64_encode($binary), '+/', '-_'), '=');
    }

    /** A CBOR head: major type and length (RFC 8949 3). */
    private static function cborHead(int $major, int $length): string
    {
        return match (true) {
            $length < 24 => chr(($major << 5) | $length),
            $length < 256 => chr(($major << 5) | 24).chr($length),
            default => chr(($major << 5) | 25).pack('n', $length),
        };
    }

    /** A CBOR byte string, marked so map() does not take it for text. */
    private static function bytes(string $binary): object
    {
        return (object) ['cbor' => self::cborHead(2, strlen($binary)).$binary];
    }

    /** A CBOR map, as an item like bytes(); a string value is text. @param array<int|string, int|string|object> $entries */
    private static function map(array $entries): object
    {
        $item = fn (int|string|object $v) => match (true) {
            is_object($v) => $v->cbor,
            is_int($v) => $v >= 0 ? self::cborHead(0, $v) : self::cborHead(1, -1 - $v),
            default => self::cborHead(3, strlen($v)).$v,
        };
        $out = self::cborHead(5, count($entries));
        foreach ($entries as $key => $value) {
            $out .= $item($key).$item($value);
        }

        return (object) ['cbor' => $out];
    }
}
