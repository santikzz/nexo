<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Services\Passkeys;
use App\Services\TwoFactor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The viewer's own passkeys and security keys (WebAuthn), used as a second
 * factor. The browser client (@laravel/passkeys) fetches the options, runs
 * the ceremony and posts the credential as json.
 */
class PasskeyController extends Controller
{
    public function __construct(private TwoFactor $twoFactor, private Passkeys $passkeys) {}

    public function options(Request $request): JsonResponse
    {
        return response()->json(['options' => $this->passkeys->registrationOptions($request, $request->user())]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        $validated = $request->validate(['name' => ['required', 'string', 'max:60'], ...Passkeys::rules()]);

        $passkey = $this->passkeys->register($request, $user, $validated['name'], $validated['credential']);

        AuditLog::record('user.two_factor_enabled', $user, $user->name, ['method' => 'passkey', 'name' => $passkey->name]);

        // the client reloads the page next, so the flashes land there like after a form
        $request->session()->flash('success', 'two_factor.passkey_added');

        if ($codes = $this->twoFactor->recoveryCodesForFirstMethod($user)) {
            $request->session()->flash('recovery_codes', $codes);
        }

        return response()->json(['id' => $passkey->id, 'name' => $passkey->name]);
    }

    public function destroy(Request $request, int $id): RedirectResponse
    {
        $user = $request->user();
        $passkey = $user->passkeys()->findOrFail($id);

        $this->twoFactor->confirmPassword($request);

        $passkey->delete();
        $this->twoFactor->forgetRecoveryCodesWithoutMethod($user);
        AuditLog::record('user.two_factor_disabled', $user, $user->name, ['method' => 'passkey', 'name' => $passkey->name]);

        return back()->with('success', 'two_factor.passkey_removed');
    }
}
