<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Passkeys;
use App\Services\TwoFactor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The second step of a login. The person passed the password or Google and
 * waits in the session (TwoFactor::pending) until a code, a recovery code or
 * a passkey proves the second factor. Every route is a guest route: there is
 * no session to protect yet.
 */
class TwoFactorChallengeController extends Controller
{
    public function __construct(private TwoFactor $twoFactor, private Passkeys $passkeys) {}

    public function show(Request $request): Response|RedirectResponse
    {
        $user = $this->twoFactor->pending($request);

        if (! $user) {
            return redirect()->route('login');
        }

        $methods = $user->twoFactorMethods();

        // a person with only the email method gets the code at once, not a button
        if ($methods === ['email'] && ! $request->session()->get('two_factor.email_sent')) {
            $this->sendCode($request, $user);
        }

        return Inertia::render('auth/two-factor-challenge', [
            'methods' => $methods,
            'hasRecoveryCodes' => ! empty($user->two_factor_recovery_codes),
            'email' => $this->maskedEmail($user->email),
            'emailSent' => (bool) $request->session()->get('two_factor.email_sent'),
        ]);
    }

    public function verify(Request $request): RedirectResponse
    {
        $user = $this->twoFactor->pending($request);

        if (! $user) {
            return redirect()->route('login');
        }

        $methods = array_diff($user->twoFactorMethods(), ['passkey']);
        $validated = $request->validate([
            'method' => ['required', Rule::in([...$methods, 'recovery'])],
            'code' => ['required', 'string', 'max:64'],
        ]);

        // per person, so an attacker with many addresses gets the same five tries
        $throttleKey = "two_factor:{$user->id}";

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            throw ValidationException::withMessages(['code' => 'auth:two_factor.throttled']);
        }

        $code = trim($validated['code']);
        $valid = match ($validated['method']) {
            'totp' => $this->twoFactor->verifyTotp($user, $code),
            'email' => $this->twoFactor->verifyEmailCode($user, $code),
            'recovery' => $this->twoFactor->verifyRecoveryCode($user, $code),
        };

        if (! $valid) {
            RateLimiter::hit($throttleKey, 60);

            throw ValidationException::withMessages(['code' => 'auth:two_factor.invalid_code']);
        }

        RateLimiter::clear($throttleKey);

        return $this->twoFactor->finish($request, $user);
    }

    public function sendEmail(Request $request): RedirectResponse
    {
        $user = $this->twoFactor->pending($request);

        if (! $user || ! in_array('email', $user->twoFactorMethods(), true)) {
            return redirect()->route('login');
        }

        return $this->sendCode($request, $user);
    }

    public function passkeyOptions(Request $request): JsonResponse
    {
        $user = $this->pendingWithPasskey($request);

        return response()->json(['options' => $this->passkeys->verificationOptions($request, $user)]);
    }

    // the browser client expects json with the page to go to next
    public function passkey(Request $request): JsonResponse
    {
        $user = $this->pendingWithPasskey($request);
        $validated = $request->validate(Passkeys::rules());

        $this->passkeys->verify($request, $user, $validated['credential']);

        return response()->json(['redirect' => $this->twoFactor->finish($request, $user)->getTargetUrl()]);
    }

    // ------------------------------------------------------------------------------

    private function pendingWithPasskey(Request $request): User
    {
        $user = $this->twoFactor->pending($request);

        abort_unless($user && in_array('passkey', $user->twoFactorMethods(), true), 403);

        return $user;
    }

    private function sendCode(Request $request, User $user): RedirectResponse
    {
        if (! $this->twoFactor->sendEmailCode($user)) {
            return back()->with('error', 'auth:two_factor.email_throttled');
        }

        $request->session()->put('two_factor.email_sent', true);

        return back()->with('success', 'auth:two_factor.email_sent');
    }

    // "s*****@example.com": enough to recognize the inbox, not enough to learn it
    private function maskedEmail(string $email): string
    {
        $at = strpos($email, '@');

        return $at > 1 ? Str::mask($email, '*', 1, $at - 1) : $email;
    }
}
