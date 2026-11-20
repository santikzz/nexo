<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\User;
use App\Services\TwoFactor;
use Exception;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Laravel\Socialite\Contracts\User as SocialiteUser;
use Laravel\Socialite\Facades\Socialite;

class OAuthController extends Controller
{
    public function redirectToGoogleOAuth()
    {
        return Socialite::driver('google')->redirect();
    }

    // google sends every flow back to the one callback url, so a session flag marks a link
    public function linkGoogle(Request $request)
    {
        if ($request->user()->provider_id !== null) {
            return to_route('security.edit');
        }

        $request->session()->put('google_link', true);

        return Socialite::driver('google')->with(['prompt' => 'select_account'])->redirect();
    }

    public function unlinkGoogle(Request $request): RedirectResponse
    {
        $user = $request->user();

        // a google-only account has no password to fall back on
        if ($user->provider !== null) {
            return back()->with('error', 'settings:security.google_only');
        }

        if ($user->provider_id === null) {
            return back();
        }

        $user->update(['provider_id' => null]);
        AuditLog::record('user.google_unlinked', $user, $user->name);

        return back()->with('success', 'settings:security.google_unlinked');
    }

    public function handleGoogleCallback(Request $request, TwoFactor $twoFactor)
    {
        $linking = $request->user() !== null && $request->session()->pull('google_link', false);

        try {
            $socialiteUser = Socialite::driver('google')->user();

            if ($linking) {
                return $this->linkTo($request->user(), $socialiteUser);
            }

            $localUser = User::where('provider_id', $socialiteUser->getId())->first();

            if (! $localUser) {
                // check if a password-based account already exists with this email
                $existingUser = User::where('email', $socialiteUser->getEmail())->whereNull('provider')->first();
                if ($existingUser) {
                    return redirect()->route('login')
                        ->with('error', 'An account with this email already exists. Please sign in with your password.');
                }

                $localUser = User::create([
                    'name' => $socialiteUser->getName() ?? $socialiteUser->getNickname() ?? $socialiteUser->getId(),
                    'email' => $socialiteUser->getEmail(),
                    'provider' => 'google',
                    'provider_id' => $socialiteUser->getId(),
                    'password' => bcrypt(uniqid()),
                ]);

                if ($avatarUrl = $socialiteUser->getAvatar()) {
                    $localUser->setAvatarFromUrl($avatarUrl);
                    $localUser->save();
                }
            }

            // email_verified_at is not fillable, so it is set here and not in create().
            // this also fixes google accounts that an older version saved unverified.
            // a linked google account can have another email, which proves nothing about this one.
            $sameEmail = Str::lower((string) $socialiteUser->getEmail()) === $localUser->email;
            if (! $localUser->hasVerifiedEmail() && $sameEmail && ($socialiteUser->getRaw()['email_verified'] ?? false) === true) {
                $localUser->markEmailAsVerified();
            }

            // new google accounts also need admin approval before signing in
            if (! $localUser->isAccepted()) {
                return redirect()->route('login')->with('success', 'auth:account_pending');
            }

            // google proved the first factor; a second factor the person turned on still applies
            return $twoFactor->signIn($request, $localUser, remember: true);

        } catch (Exception $e) {
            Log::error('Google OAuth Error: '.$e->getMessage());

            if ($linking) {
                return to_route('security.edit')->with('error', 'settings:security.google_failed');
            }

            return redirect()->route('login')->with('error', 'Google sign-in failed. Please try again.');
        }
    }

    private function linkTo(User $user, SocialiteUser $googleUser): RedirectResponse
    {
        if (User::where('provider_id', $googleUser->getId())->whereKeyNot($user->id)->exists()) {
            return to_route('security.edit')->with('error', 'settings:security.google_taken');
        }

        $user->update(['provider_id' => $googleUser->getId()]);
        AuditLog::record('user.google_linked', $user, $user->name);

        return to_route('security.edit')->with('success', 'settings:security.google_linked');
    }
}
