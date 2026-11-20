<?php

namespace App\Services;

use App\Mail\TwoFactorCodeEmail;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;

/**
 * The second factor of a login. After the credentials pass, signIn() parks the
 * user in the session when they have a method on, and the challenge page
 * verifies a code, a recovery code or a passkey before finish() opens the
 * session. The settings use the same checks to confirm an authenticator app.
 */
class TwoFactor
{
    // minutes a pending login and an email code stay valid
    public const MINUTES = 10;

    public const RECOVERY_CODES = 8;

    public function __construct(private Google2FA $google2fa) {}

    // ------------------------------------------------------------------------------
    // LOGIN
    // ------------------------------------------------------------------------------

    // the one way in once the credentials passed: the challenge when the person
    // has a method on, the session otherwise. nothing is remembered before that.
    public function signIn(Request $request, User $user, bool $remember = true): RedirectResponse
    {
        if (! $user->hasTwoFactor()) {
            return $this->open($request, $user, $remember);
        }

        $request->session()->put('two_factor', [
            'user_id' => $user->id,
            'remember' => $remember,
            'expires_at' => now()->addMinutes(self::MINUTES)->timestamp,
        ]);

        return redirect()->route('two-factor.challenge');
    }

    // the person who passed the password and still owes the second factor
    public function pending(Request $request): ?User
    {
        $pending = $request->session()->get('two_factor');

        if (! is_array($pending) || ($pending['expires_at'] ?? 0) < now()->timestamp) {
            $request->session()->forget('two_factor');

            return null;
        }

        return User::whereNotNull('accepted_at')->find($pending['user_id'] ?? 0);
    }

    public function finish(Request $request, User $user): RedirectResponse
    {
        $remember = (bool) $request->session()->get('two_factor.remember', false);
        $request->session()->forget('two_factor');

        return $this->open($request, $user, $remember);
    }

    private function open(Request $request, User $user, bool $remember): RedirectResponse
    {
        Auth::login($user, $remember);
        $request->session()->regenerate();

        return redirect()->intended(route('dashboard'));
    }

    // ------------------------------------------------------------------------------
    // AUTHENTICATOR APP
    // ------------------------------------------------------------------------------

    public function newSecret(): string
    {
        return $this->google2fa->generateSecretKey();
    }

    public function otpauthUrl(User $user, string $secret): string
    {
        return $this->google2fa->getQRCodeUrl(config('app.name'), $user->email, $secret);
    }

    public function verifyTotp(User $user, string $code): bool
    {
        if (! $user->two_factor_secret) {
            return false;
        }

        // a code works once: the timestamp of the last good one is kept for its window.
        // the 0 default makes google2fa return a timestamp and not a bare true
        $key = "two_factor:totp:{$user->id}";
        $timestamp = $this->google2fa->verifyKeyNewer($user->two_factor_secret, $code, Cache::get($key, 0));

        if ($timestamp === false) {
            return false;
        }

        Cache::put($key, $timestamp, now()->addMinutes(2));

        return true;
    }

    // ------------------------------------------------------------------------------
    // EMAIL CODE
    // ------------------------------------------------------------------------------

    // false when the person asked for too many codes in the last minute
    public function sendEmailCode(User $user): bool
    {
        return RateLimiter::attempt("two_factor:email-send:{$user->id}", 3, function () use ($user) {
            $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

            Cache::put("two_factor:email:{$user->id}", Hash::make($code), now()->addMinutes(self::MINUTES));
            Mail::to($user->email)->queue(new TwoFactorCodeEmail($user, $code));
        }, 60);
    }

    public function verifyEmailCode(User $user, string $code): bool
    {
        $key = "two_factor:email:{$user->id}";
        $hash = Cache::get($key);

        if (! is_string($hash) || ! Hash::check($code, $hash)) {
            return false;
        }

        Cache::forget($key);

        return true;
    }

    // ------------------------------------------------------------------------------
    // RECOVERY CODES
    // ------------------------------------------------------------------------------

    /** @return list<string> */
    public function newRecoveryCodes(): array
    {
        return Collection::times(self::RECOVERY_CODES, fn () => Str::random(10).'-'.Str::random(10))->all();
    }

    // the first method makes the codes; the caller shows them once. null when they exist
    public function recoveryCodesForFirstMethod(User $user): ?array
    {
        if ($user->two_factor_recovery_codes) {
            return null;
        }

        $codes = $this->newRecoveryCodes();
        $user->forceFill(['two_factor_recovery_codes' => $codes])->save();

        return $codes;
    }

    // codes do not outlive the last method: the next first method makes new ones
    public function forgetRecoveryCodesWithoutMethod(User $user): void
    {
        if (! $user->hasTwoFactor()) {
            $user->forceFill(['two_factor_recovery_codes' => null])->save();
        }
    }

    public function verifyRecoveryCode(User $user, string $code): bool
    {
        $codes = $user->two_factor_recovery_codes ?? [];
        $index = array_search($code, $codes, true);

        if ($index === false) {
            return false;
        }

        unset($codes[$index]);
        $user->forceFill(['two_factor_recovery_codes' => array_values($codes)])->save();

        return true;
    }

    // ------------------------------------------------------------------------------
    // SETTINGS
    // ------------------------------------------------------------------------------

    // the changes that weaken the account ask for the password again. a google-only
    // account has no password, so it skips the check
    public function confirmPassword(Request $request): void
    {
        if ($request->user()->provider !== null) {
            return;
        }

        $request->validate(['current_password' => ['required', 'current_password']]);
    }

    // every method and the codes go: for an admin who unlocks a locked-out person
    public function reset(User $user): void
    {
        $user->passkeys()->delete();
        $user->forceFill([
            'two_factor_secret' => null,
            'two_factor_confirmed_at' => null,
            'two_factor_email_enabled_at' => null,
            'two_factor_recovery_codes' => null,
        ])->save();
    }
}
