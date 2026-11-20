<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Mail\PasswordChangedEmail;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules;
use Inertia\Inertia;
use Inertia\Response;

class PasswordResetController extends Controller
{
    public function create(): Response
    {
        return Inertia::render('auth/forgot-password');
    }

    // every email gets the same answer, so the form does not tell who has an account.
    // the provider => null credential skips google accounts: they sign in without a password.
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
        ]);

        Password::sendResetLink(['email' => Str::lower($validated['email']), 'provider' => null]);

        return back()->with('success', 'auth:reset_link_sent');
    }

    public function edit(Request $request, string $token): Response
    {
        return Inertia::render('auth/reset-password', [
            'token' => $token,
            'email' => (string) $request->query('email', ''),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'token' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
        ]);

        // the email comes from our own link, as stored, so it is not lowercased here
        $status = Password::reset(
            [...$validated, 'provider' => null],
            function (User $user, string $password) {
                $user->password = $password;
                // logs out every "remember me" cookie of the old password
                $user->setRememberToken(Str::random(60));
                $user->save();

                Mail::to($user->email)->queue(new PasswordChangedEmail($user));
            },
        );

        // one message for a wrong email, a used token and an expired token
        if ($status !== Password::PASSWORD_RESET) {
            return back()->with('error', 'auth:reset_link_invalid');
        }

        return redirect()->route('login')->with('success', 'auth:password_reset_done');
    }
}
