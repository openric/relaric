<?php

// RelaRiC - passkeys and security keys: registered, listed and removed under Account, Two-factor sign-in, and used as
// the second factor after the password (openric/relaric#41). The ceremonies are App\Accounts\Passkeys.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Http\Controllers;

use App\Accounts\AccountException;
use App\Accounts\Passkeys;
use App\Audit\AuditLog;
use App\Models\Passkey;
use App\Models\User;
use App\Support\Vocab;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;

class PasskeyController extends Controller
{
    /** Minutes the password is good for while the second factor is asked, as SignOnController's. */
    private const PENDING_MINUTES = 10;

    public function __construct(private Passkeys $passkeys) {}

    public function registrationOptions(Request $request): JsonResponse
    {
        try {
            return response()->json($this->passkeys->registrationOptions($request, $request->user()));
        } catch (AccountException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }
    }

    public function register(Request $request): JsonResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:100'], 'response' => ['required', 'array']]);
        try {
            $passkey = $this->passkeys->register($request, $request->user(), $data['name'], $data['response']);
        } catch (InvalidArgumentException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }
        session()->flash('status', __('The passkey :name is registered. It counts as your second factor when you sign in.', ['name' => $passkey->name]));

        return response()->json(['redirect' => route('two-factor.show')]);
    }

    public function remove(Request $request, Passkey $passkey): RedirectResponse
    {
        abort_unless($passkey->user_id === $request->user()->id, 404);
        try {
            $this->passkeys->remove($request->user(), $passkey, $request->user());
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['passkey' => $e->getMessage()]);
        }

        return redirect()->route('two-factor.show')->with('status', __('The passkey :name is removed.', ['name' => $passkey->name]));
    }

    /** The second factor after the password: the options for the browser. */
    public function signInOptions(Request $request): JsonResponse
    {
        $user = $this->pending($request) ?? abort(419);
        try {
            return response()->json($this->passkeys->signInOptions($request, $user));
        } catch (InvalidArgumentException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }
    }

    /** The passkey's signature: then the account is signed in, as with a code. */
    public function signIn(Request $request): JsonResponse
    {
        $user = $this->pending($request) ?? abort(419);
        if (! $this->passkeys->verify($request, $user, (array) $request->input('response'))) {
            AuditLog::record(Vocab::action('sign-in-failed'), $user, null, ['email' => $user->email, 'reason' => 'passkey'], null, $user->institution_id);

            return response()->json(['error' => __('The passkey was not accepted. Try again, or use a code.')], 422);
        }
        $request->session()->forget('two_factor.pending');
        Auth::login($user);
        $request->session()->regenerate();
        AuditLog::record(Vocab::action('sign-in'), $user, null, ['second_factor' => 'passkey']);

        return response()->json(['redirect' => redirect()->intended(route('discover.home'))->getTargetUrl()]);
    }

    private function pending(Request $request): ?User
    {
        $pending = $request->session()->get('two_factor.pending');
        if (! is_array($pending) || now()->getTimestamp() - (int) $pending['at'] > self::PENDING_MINUTES * 60) {
            return null;
        }
        $user = User::find($pending['id']);

        return $user && ! $user->isDisabled() ? $user : null;
    }
}
