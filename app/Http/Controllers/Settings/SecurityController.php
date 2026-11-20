<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Services\TwoFactor;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Passkeys\Passkey;

/**
 * Settings > Security: the password, the Google link and the second factor.
 * The mutations live in PasswordController, OAuthController, TwoFactorController
 * and PasskeyController.
 */
class SecurityController extends Controller
{
    public function edit(Request $request, TwoFactor $twoFactor): Response
    {
        $user = $request->user();

        // the secret of a pending setup and fresh recovery codes travel in the page:
        // the back button must not bring them up again
        Inertia::encryptHistory();

        return Inertia::render('settings/security', [
            'google' => [
                'linked' => $user->provider_id !== null,
                // a google-only account has no password, so it cannot unlink
                'only' => $user->provider !== null,
            ],
            'twoFactor' => [
                // a google-only account confirms nothing with a password
                'hasPassword' => $user->provider === null,
                'totp' => $user->two_factor_confirmed_at !== null,
                'email' => $user->two_factor_email_enabled_at !== null,
                'passkeys' => $user->passkeys()->latest()->get()->map(fn (Passkey $passkey) => [
                    'id' => $passkey->id,
                    'name' => $passkey->name,
                    'authenticator' => $passkey->authenticator,
                    'last_used_at' => $passkey->last_used_at,
                    'created_at' => $passkey->created_at,
                ]),
                'hasRecoveryCodes' => ! empty($user->two_factor_recovery_codes),
                // the setup the person started and has not confirmed yet: the dialog opens on it
                'setup' => $user->two_factor_secret && ! $user->two_factor_confirmed_at ? [
                    'secret' => $user->two_factor_secret,
                    'url' => $twoFactor->otpauthUrl($user, $user->two_factor_secret),
                ] : null,
            ],
            // flashed once, right after the first method goes on or the codes are shown or remade
            'recoveryCodes' => $request->session()->get('recovery_codes'),
        ]);
    }
}
