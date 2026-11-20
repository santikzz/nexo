<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Laravel\Passkeys\Actions\GenerateRegistrationOptions;
use Laravel\Passkeys\Actions\GenerateVerificationOptions;
use Laravel\Passkeys\Actions\StorePasskey;
use Laravel\Passkeys\Actions\VerifyPasskey;
use Laravel\Passkeys\Passkey;
use Laravel\Passkeys\Support\WebAuthn;
use Throwable;
use Webauthn\PublicKeyCredential;
use Webauthn\PublicKeyCredentialCreationOptions;
use Webauthn\PublicKeyCredentialRequestOptions;

/**
 * The two WebAuthn ceremonies over laravel/passkeys. The options go to the
 * browser and wait in the session; the credential comes back as json and
 * becomes a stored or a verified passkey. A controller validates the shape
 * of the json with rules() and hands the rest to this class.
 */
class Passkeys
{
    public function __construct(
        private GenerateRegistrationOptions $registrationOptions,
        private GenerateVerificationOptions $verificationOptions,
        private StorePasskey $store,
        private VerifyPasskey $verify,
    ) {}

    // the shape of a credential the browser sends; the content is checked by the ceremony
    public static function rules(): array
    {
        return [
            'credential' => ['required', 'array'],
            'credential.id' => ['required', 'string', 'max:2000'],
            'credential.rawId' => ['required', 'string', 'max:2000'],
            'credential.type' => ['required', 'in:public-key'],
            'credential.response' => ['required', 'array'],
        ];
    }

    public function registrationOptions(Request $request, User $user): array
    {
        $options = ($this->registrationOptions)($user);
        $request->session()->put('passkey.registration_options', WebAuthn::toJson($options));

        return WebAuthn::toBrowserArray($options);
    }

    // throws a validation error (422) when the credential does not match the options
    public function register(Request $request, User $user, string $name, array $credential): Passkey
    {
        $options = $this->pull($request, 'passkey.registration_options', PublicKeyCredentialCreationOptions::class);

        return ($this->store)($user, $name, $this->credential($credential), $options);
    }

    public function verificationOptions(Request $request, User $user): array
    {
        $options = ($this->verificationOptions)($user);
        $request->session()->put('passkey.verification_options', WebAuthn::toJson($options));

        return WebAuthn::toBrowserArray($options);
    }

    // throws a validation error (422) when the passkey is not one of this user's or does not verify
    public function verify(Request $request, User $user, array $credential): Passkey
    {
        $options = $this->pull($request, 'passkey.verification_options', PublicKeyCredentialRequestOptions::class);

        return ($this->verify)($this->credential($credential), $options, $user);
    }

    // the options of the ceremony that started, once: a reply without them is a replay or a timeout
    private function pull(Request $request, string $key, string $class): object
    {
        $json = $request->session()->pull($key);

        if (! is_string($json)) {
            throw ValidationException::withMessages(['credential' => 'auth:two_factor.passkey_expired']);
        }

        return WebAuthn::fromJson($json, $class);
    }

    private function credential(array $credential): PublicKeyCredential
    {
        try {
            return WebAuthn::fromJson(json_encode($credential, JSON_THROW_ON_ERROR), PublicKeyCredential::class);
        } catch (Throwable) {
            throw ValidationException::withMessages(['credential' => 'auth:two_factor.passkey_invalid']);
        }
    }
}
