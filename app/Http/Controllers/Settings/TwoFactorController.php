<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\TwoFactor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * The viewer's own second factor: the authenticator app, the email code and
 * the recovery codes. Turning a method off and reading the codes ask for the
 * password again (TwoFactor::confirmPassword). Passkeys are in PasskeyController.
 */
class TwoFactorController extends Controller
{
    public function __construct(private TwoFactor $twoFactor) {}

    // ------------------------------------------------------------------------------
    // AUTHENTICATOR APP
    // ------------------------------------------------------------------------------

    // a new secret the person still has to confirm with one code
    public function storeTotp(Request $request): RedirectResponse
    {
        $user = $request->user();

        if ($user->two_factor_confirmed_at) {
            return back();
        }

        $user->forceFill(['two_factor_secret' => $this->twoFactor->newSecret()])->save();

        return back();
    }

    public function confirmTotp(Request $request): RedirectResponse
    {
        $user = $request->user();
        $validated = $request->validate(['code' => ['required', 'digits:6']]);

        if ($user->two_factor_confirmed_at || ! $this->twoFactor->verifyTotp($user, $validated['code'])) {
            throw ValidationException::withMessages(['code' => 'settings:two_factor.invalid_code']);
        }

        $user->forceFill(['two_factor_confirmed_at' => now()])->save();
        AuditLog::record('user.two_factor_enabled', $user, $user->name, ['method' => 'totp']);

        return $this->enabled($user, 'two_factor.totp_on');
    }

    public function destroyTotp(Request $request): RedirectResponse
    {
        $user = $request->user();

        // cancelling a setup that was never confirmed weakens nothing
        if ($user->two_factor_confirmed_at) {
            $this->twoFactor->confirmPassword($request);
            AuditLog::record('user.two_factor_disabled', $user, $user->name, ['method' => 'totp']);
        }

        $user->forceFill(['two_factor_secret' => null, 'two_factor_confirmed_at' => null])->save();
        $this->twoFactor->forgetRecoveryCodesWithoutMethod($user);

        return back()->with('success', 'two_factor.totp_off');
    }

    // ------------------------------------------------------------------------------
    // EMAIL CODE
    // ------------------------------------------------------------------------------

    public function storeEmail(Request $request): RedirectResponse
    {
        $user = $request->user();

        if ($user->two_factor_email_enabled_at) {
            return back();
        }

        $user->forceFill(['two_factor_email_enabled_at' => now()])->save();
        AuditLog::record('user.two_factor_enabled', $user, $user->name, ['method' => 'email']);

        return $this->enabled($user, 'two_factor.email_on');
    }

    public function destroyEmail(Request $request): RedirectResponse
    {
        $user = $request->user();

        if (! $user->two_factor_email_enabled_at) {
            return back();
        }

        $this->twoFactor->confirmPassword($request);

        $user->forceFill(['two_factor_email_enabled_at' => null])->save();
        $this->twoFactor->forgetRecoveryCodesWithoutMethod($user);
        AuditLog::record('user.two_factor_disabled', $user, $user->name, ['method' => 'email']);

        return back()->with('success', 'two_factor.email_off');
    }

    // ------------------------------------------------------------------------------
    // RECOVERY CODES
    // ------------------------------------------------------------------------------

    public function showRecoveryCodes(Request $request): RedirectResponse
    {
        $codes = $request->user()->two_factor_recovery_codes;

        if (! $codes) {
            return back();
        }

        $this->twoFactor->confirmPassword($request);

        return back()->with('recovery_codes', $codes);
    }

    public function storeRecoveryCodes(Request $request): RedirectResponse
    {
        $user = $request->user();

        if (! $user->hasTwoFactor()) {
            return back();
        }

        $this->twoFactor->confirmPassword($request);

        $codes = $this->twoFactor->newRecoveryCodes();
        $user->forceFill(['two_factor_recovery_codes' => $codes])->save();
        AuditLog::record('user.recovery_codes_regenerated', $user, $user->name);

        return back()->with('success', 'two_factor.codes_regenerated')->with('recovery_codes', $codes);
    }

    // ------------------------------------------------------------------------------

    // the first method also hands out the recovery codes, shown once on the page
    private function enabled(User $user, string $toast): RedirectResponse
    {
        $response = back()->with('success', $toast);
        $codes = $this->twoFactor->recoveryCodesForFirstMethod($user);

        return $codes ? $response->with('recovery_codes', $codes) : $response;
    }
}
