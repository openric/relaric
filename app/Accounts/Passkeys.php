<?php

// RelaRiC - passkeys and security keys (WebAuthn Level 2, FIDO2) as a second factor of sign-in, beside the codes of an
// authenticator app (openric/relaric#41; ADR 0021 for the codes). The ceremonies are checked by lbuchs/webauthn (MIT):
// the challenge, which is kept in the session and good once; the type of the ceremony; the relying party, which is the
// host the account signs in on; the signature; and the signature counter, which must rise when the key keeps one. The
// origin is checked here as well, exactly, against the address the request came to. Attestation is not asked for
// (conveyance "none"), so no maker's certificate is needed or kept: only the credential's id and public key are.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Accounts;

use App\Audit\AuditLog;
use App\Models\Passkey;
use App\Models\User;
use App\Support\Vocab;
use Illuminate\Http\Request;
use InvalidArgumentException;
use lbuchs\WebAuthn\Binary\ByteBuffer;
use lbuchs\WebAuthn\WebAuthn;
use lbuchs\WebAuthn\WebAuthnException;

class Passkeys
{
    /** Seconds the browser has for a ceremony. */
    public const TIMEOUT = 120;

    private const SESSION = 'passkey.challenge';

    public function __construct(private TwoFactor $twoFactor) {}

    /** The options for navigator.credentials.create(), the challenge kept in the session. */
    public function registrationOptions(Request $request, User $user): object
    {
        $user->isDemo() && throw new AccountException(__('The demonstration account cannot be changed: it is the same for every visitor, and the demonstration is reset each night.'));
        $webauthn = $this->webauthn($request);
        $existing = $user->passkeys()->pluck('credential_id')->map(fn ($id) => ByteBuffer::fromBase64Url($id)->getBinaryString())->all();
        $options = $webauthn->getCreateArgs(hash('sha256', $user->id, true), $user->email, $user->name, self::TIMEOUT, false, 'preferred', null, $existing);
        $this->remember($request, 'create', $user, $webauthn);

        return $options;
    }

    /**
     * Register what the browser sent back, named by the account.
     *
     * @param  array{clientDataJSON?: string, attestationObject?: string}  $response  base64url, as the page sends them
     */
    public function register(Request $request, User $user, string $name, array $response): Passkey
    {
        $name = trim($name);
        ($name !== '' && mb_strlen($name) <= 100) || throw new InvalidArgumentException(__('Give the passkey a name of up to 100 characters, such as the device it is on.'));
        $challenge = $this->challenge($request, 'create', $user);
        $clientData = $this->decode($response['clientDataJSON'] ?? '');
        $this->origin($request, $clientData);
        try {
            $data = $this->webauthn($request)->processCreate($clientData, $this->decode($response['attestationObject'] ?? ''), $challenge, false, true, false);
        } catch (WebAuthnException $e) {
            throw new InvalidArgumentException(__('The passkey could not be checked: :why', ['why' => $e->getMessage()]));
        }
        $credentialId = rtrim(strtr(base64_encode($data->credentialId), '+/', '-_'), '=');
        Passkey::where('credential_id', $credentialId)->exists() && throw new InvalidArgumentException(__('That passkey is registered already.'));

        return AuditLog::actingAs($user, function () use ($user, $name, $credentialId, $data, $request) {
            $first = ! $this->twoFactor->enabled($user);
            $passkey = Passkey::create(['user_id' => $user->id, 'name' => $name, 'credential_id' => $credentialId, 'public_key' => $data->credentialPublicKey,
                'sign_count' => (int) ($data->signatureCounter ?? 0), 'relying_party' => $request->getHost()]);
            AuditLog::record(Vocab::action('create'), $user, null, ['passkey' => $passkey->name, 'passkey_id' => $passkey->id], $user, $user->institution_id);
            // The first second factor brings recovery codes with it, as an authenticator app does.
            if ($first && empty($user->two_factor_recovery_codes)) {
                session()->flash('recovery_codes', $this->twoFactor->regenerate($user->refresh()));
            }

            return $passkey;
        });
    }

    /** The options for navigator.credentials.get(), for the account's own passkeys on this host. */
    public function signInOptions(Request $request, User $user): object
    {
        $webauthn = $this->webauthn($request);
        $ids = $user->passkeys()->where('relying_party', $request->getHost())->pluck('credential_id')->map(fn ($id) => ByteBuffer::fromBase64Url($id)->getBinaryString())->all();
        $ids !== [] || throw new InvalidArgumentException(__('No passkey of this account works on this address.'));
        $options = $webauthn->getGetArgs($ids, self::TIMEOUT, true, true, true, true, true, 'preferred');
        $this->remember($request, 'get', $user, $webauthn);

        return $options;
    }

    /**
     * Is what the browser sent a signature of this challenge by one of the account's passkeys?
     *
     * @param  array{id?: string, clientDataJSON?: string, authenticatorData?: string, signature?: string}  $response  base64url
     */
    public function verify(Request $request, User $user, array $response): bool
    {
        try {
            $challenge = $this->challenge($request, 'get', $user);
            $passkey = $user->passkeys()->where(['credential_id' => (string) ($response['id'] ?? ''), 'relying_party' => $request->getHost()])->first();
            if ($passkey === null) {
                return false;
            }
            $clientData = $this->decode($response['clientDataJSON'] ?? '');
            $this->origin($request, $clientData);
            $webauthn = $this->webauthn($request);
            $webauthn->processGet($clientData, $this->decode($response['authenticatorData'] ?? ''), $this->decode($response['signature'] ?? ''), $passkey->public_key, $challenge, $passkey->sign_count);
        } catch (WebAuthnException|InvalidArgumentException) {
            return false;
        }
        $passkey->forceFill(['sign_count' => $webauthn->getSignatureCounter() ?? $passkey->sign_count, 'last_used_at' => now()])->save();
        AuditLog::record(Vocab::action('update'), $user, null, ['passkey_used' => $passkey->name, 'passkey_id' => $passkey->id], $user, $user->institution_id);

        return true;
    }

    /** Remove a passkey; refused when it is the last second factor and the institution requires one. */
    public function remove(User $user, Passkey $passkey, User $actor): void
    {
        $passkey->user_id === $user->id || throw new InvalidArgumentException(__('That passkey is not this account\'s.'));
        $last = $user->passkeys()->count() === 1 && $user->two_factor_confirmed_at === null;
        if ($last && $actor->is($user) && $this->twoFactor->required($user)) {
            throw new InvalidArgumentException(__('Your institution requires a second factor: set up another passkey or an authenticator app before removing the last one.'));
        }
        AuditLog::actingAs($actor, function () use ($user, $passkey, $actor, $last) {
            $passkey->delete();
            AuditLog::record(Vocab::action('delete'), $user, ['passkey' => $passkey->name, 'passkey_id' => $passkey->id], null, $actor, $user->institution_id);
            // With no second factor left, the recovery codes go too, as when the codes of an app are turned off.
            $last && $user->forceFill(['two_factor_recovery_codes' => null])->save();
        });
    }

    private function webauthn(Request $request): WebAuthn
    {
        return new WebAuthn(config('app.name'), $request->getHost(), ['none', 'packed', 'fido-u2f', 'apple', 'android-key', 'tpm'], true);
    }

    private function remember(Request $request, string $ceremony, User $user, WebAuthn $webauthn): void
    {
        $request->session()->put(self::SESSION, ['ceremony' => $ceremony, 'user' => $user->id, 'challenge' => bin2hex($webauthn->getChallenge()->getBinaryString()), 'at' => now()->getTimestamp()]);
    }

    /** The challenge given for this ceremony and account, taken from the session so that it is good once. */
    private function challenge(Request $request, string $ceremony, User $user): string
    {
        $kept = $request->session()->pull(self::SESSION);
        $good = is_array($kept) && $kept['ceremony'] === $ceremony && $kept['user'] === $user->id && now()->getTimestamp() - (int) $kept['at'] <= self::TIMEOUT + 30;

        return $good ? (string) hex2bin($kept['challenge']) : throw new InvalidArgumentException(__('The passkey took too long, or was asked for elsewhere: try again.'));
    }

    /** The page that asked must be this address, scheme and port included. */
    private function origin(Request $request, string $clientData): void
    {
        $origin = json_decode($clientData, true)['origin'] ?? null;
        $origin === $request->getSchemeAndHttpHost() || throw new InvalidArgumentException(__('The passkey was asked for by another address.'));
    }

    private function decode(string $value): string
    {
        $binary = base64_decode(strtr($value, '-_', '+/'), true);

        return $binary === false || $binary === '' ? throw new InvalidArgumentException(__('The browser sent no passkey.')) : $binary;
    }
}
