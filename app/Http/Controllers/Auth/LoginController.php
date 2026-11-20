<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\TwoFactor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class LoginController extends Controller
{
    public function show(): Response
    {
        return Inertia::render('auth/login');
    }

    public function store(Request $request, TwoFactor $twoFactor): RedirectResponse
    {
        $request->validate([
            'email' => 'required|email',
            'password' => 'required|string',
        ]);

        $throttleKey = 'login:'.Str::lower($request->email).'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            return back()->withErrors(['email' => 'Too many login attempts. Please try again later.']);
        }

        // check if this email belongs to a google-only account
        $user = User::where('email', Str::lower($request->email))->first();
        if ($user && ! is_null($user->provider)) {
            return back()->withErrors(['email' => 'This account uses Google Sign-In. Please use the Google button below.']);
        }

        // the password is checked on the row that signs in, without opening a session: a
        // person with a second factor gets no session and no remember cookie before the challenge
        if (! $user || ! Hash::check($request->password, $user->password)) {
            RateLimiter::hit($throttleKey, 60);

            return back()->withErrors(['email' => 'Invalid email or password.']);
        }

        // block accounts that an admin has not approved yet
        if (! $user->isAccepted()) {
            return redirect()->route('login')->with('success', 'auth:account_pending');
        }

        RateLimiter::clear($throttleKey);

        return $twoFactor->signIn($request, $user, remember: true);
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        // after the invalidate, so the flag lives in the new session: the back button
        // must not show the pages of the signed-out user (vault secrets included)
        Inertia::clearHistory();

        return redirect()->route('home');
    }
}
