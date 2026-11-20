<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Jobs\SendVerificationEmailJob;
use App\Models\AuditLog;
use App\Models\User;
use App\Models\UserInvitation;
use Exception;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

class RegisteredUserController extends Controller
{
    private $rateKey;

    // ?invite= is a link from an admin (UserInvitation): the account skips the approval
    public function show(Request $request): Response|RedirectResponse
    {
        $token = $request->query('invite');
        $invitation = is_string($token) && $token !== '' ? UserInvitation::findOpen($token) : null;

        if ($token !== null && ! $invitation) {
            return redirect()->route('login')->with('error', 'auth:invitation_invalid');
        }

        return Inertia::render('auth/register', [
            'turnstileSiteKey' => $this->turnstileActive() ? config('services.turnstile.site_key') : null,
            'invitation' => $invitation ? [
                'token' => $token,
                'role' => $invitation->role->name,
                'color' => $invitation->role->color,
            ] : null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        // rate limiting to prevent spam registrations
        $this->rateKey = 'register:'.$request->ip();
        if (RateLimiter::tooManyAttempts($this->rateKey, 10)) {
            return back()->withErrors(['email' => 'Too many registration attempts. Please try again later.']);
        }

        // validate input
        $validated = $request->validate([
            'name' => 'required|string|min:3|max:30|regex:/^[a-zA-Z0-9_\-\s]+$/',
            'email' => 'required|string|lowercase|email|max:255',
            'password' => ['required', 'confirmed', Password::defaults()],
            'turnstile_token' => [$this->turnstileActive() ? 'required' : 'nullable', 'string'],
            'invite' => ['nullable', 'string', 'max:255'],
        ], [
            'name.regex' => 'Name contains invalid characters.',
            'turnstile_token.required' => 'Please complete the captcha.',
        ]);

        // block bots before touching the users table
        if ($this->turnstileActive() && ! $this->verifyTurnstile($validated['turnstile_token'], $request->ip())) {
            return back()->withErrors(['turnstile_token' => 'Captcha verification failed. Please try again.']);
        }

        $invitation = null;
        if (! empty($validated['invite'])) {
            $invitation = UserInvitation::findOpen($validated['invite']);

            if (! $invitation) {
                return redirect()->route('login')->with('error', 'auth:invitation_invalid');
            }
        }

        try {

            // normalize email to lowercase
            $validated['email'] = Str::lower($validated['email']);

            // double-check uniqueness to prevent race conditions
            $existing = User::where('email', $validated['email'])
                ->orWhere('name', $validated['name'])
                ->first();

            if ($existing) {
                if ($existing->email === $validated['email']) {
                    // check if collision is with a google account
                    if (! is_null($existing->provider)) {
                        return back()->withErrors(['email' => 'This email is registered with Google. Please sign in with Google.']);
                    }

                    return back()->withErrors(['email' => 'This email is already registered.']);
                }

                return back()->withErrors(['name' => 'This username is already taken.']);
            }

            // without an invitation the account stays pending (accepted_at is null)
            // until an admin approves it. the link is claimed in the same transaction,
            // so a failed create gives it back and two parallel sign-ups never share it.
            $user = DB::transaction(function () use ($validated, $invitation) {
                if ($invitation && ! $invitation->claim()) {
                    return null;
                }

                $user = User::create([
                    'name' => $validated['name'],
                    'email' => $validated['email'],
                    'password' => Hash::make($validated['password']),
                    'accepted_at' => $invitation ? now() : null,
                ]);

                if ($invitation) {
                    $user->syncRoles([$invitation->role->name]);
                }

                return $user;
            });

            if (! $user) {
                return redirect()->route('login')->with('error', 'auth:invitation_invalid');
            }

            SendVerificationEmailJob::dispatch($user);

            RateLimiter::clear($this->rateKey);
        } catch (Exception $e) {
            RateLimiter::hit($this->rateKey, 60);

            return back()->withErrors(['email' => 'Registration failed. Please try again.']);
        }

        if ($invitation) {
            Auth::login($user);
            $request->session()->regenerate();

            AuditLog::record('user.joined', $invitation, $invitation->inviter->name, ['roles' => [$invitation->role->name]]);

            return redirect()->route('dashboard');
        }

        return redirect()->route('login')->with('success', 'auth:account_pending');
    }

    // on when enabled and both keys are set, so a half-configured server never
    // demands a captcha the page cannot show.
    private function turnstileActive(): bool
    {
        return config('services.turnstile.enabled')
            && filled(config('services.turnstile.site_key'))
            && filled(config('services.turnstile.secret'));
    }

    // a token is single-use: siteverify consumes it on the first check.
    private function verifyTurnstile(string $token, ?string $ip): bool
    {
        try {
            $response = Http::asForm()
                ->timeout(5)
                ->post('https://challenges.cloudflare.com/turnstile/v0/siteverify', [
                    'secret' => config('services.turnstile.secret'),
                    'response' => $token,
                    'remoteip' => $ip,
                ]);

            return $response->successful() && $response->json('success') === true;
        } catch (Exception $e) {
            return false;
        }
    }
}
