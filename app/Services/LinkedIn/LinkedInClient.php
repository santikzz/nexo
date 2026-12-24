<?php

namespace App\Services\LinkedIn;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

/**
 * Thin wrapper around LinkedIn's OAuth and versioned REST API. A member signs in
 * with "Sign In with LinkedIn using OpenID Connect" + "Share on LinkedIn"
 * (w_member_social); the token lasts about 60 days and has no refresh token, so
 * the member reconnects when it runs out.
 */
class LinkedInClient
{
    private const AUTH_URL = 'https://www.linkedin.com/oauth/v2';

    private const API_URL = 'https://api.linkedin.com';

    public const SCOPES = 'openid profile w_member_social';

    public static function configured(): bool
    {
        return filled(config('services.linkedin.client_id'))
            && filled(config('services.linkedin.client_secret'))
            && filled(config('services.linkedin.redirect'));
    }

    public function authorizeUrl(string $state): string
    {
        return self::AUTH_URL.'/authorization?'.http_build_query([
            'response_type' => 'code',
            'client_id' => config('services.linkedin.client_id'),
            'redirect_uri' => config('services.linkedin.redirect'),
            'state' => $state,
            'scope' => self::SCOPES,
        ]);
    }

    /** @return array{token: string, expires_at: ?Carbon} */
    public function exchangeCode(string $code): array
    {
        $response = Http::asForm()->timeout(30)->post(self::AUTH_URL.'/accessToken', [
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => config('services.linkedin.redirect'),
            'client_id' => config('services.linkedin.client_id'),
            'client_secret' => config('services.linkedin.client_secret'),
        ]);

        $data = $this->decode($response);
        $token = $data['access_token'] ?? null;
        if (! is_string($token) || $token === '') {
            throw new LinkedInApiException('LinkedIn did not return an access token.');
        }

        $expiresIn = $data['expires_in'] ?? null;

        return ['token' => $token, 'expires_at' => is_numeric($expiresIn) ? now()->addSeconds((int) $expiresIn) : null];
    }

    /** @return array{id: string, name: ?string, picture: ?string} */
    public function member(string $token): array
    {
        $data = $this->decode(Http::withToken($token)->timeout(30)->get(self::API_URL.'/v2/userinfo'));
        $id = $data['sub'] ?? null;
        if (! is_string($id) || $id === '') {
            throw new LinkedInApiException('LinkedIn did not return the member id.');
        }

        return ['id' => $id, 'name' => $data['name'] ?? null, 'picture' => $data['picture'] ?? null];
    }

    public function get(string $path, string $token): array
    {
        return $this->decode($this->rest($token)->get(self::API_URL.'/rest/'.$path));
    }

    public function post(string $path, array $body, string $token): Response
    {
        $response = $this->rest($token)->post(self::API_URL.'/rest/'.$path, $body);
        $this->decode($response);

        return $response;
    }

    // raw bytes to an upload url linkedin handed out; returns the response for its etag
    public function upload(string $url, string $bytes, string $token): Response
    {
        $response = Http::withToken($token)->timeout(300)
            ->withBody($bytes, 'application/octet-stream')
            ->put($url);
        $this->decode($response);

        return $response;
    }

    private function rest(string $token): PendingRequest
    {
        return Http::withToken($token)->timeout(120)->acceptJson()->withHeaders([
            'LinkedIn-Version' => config('services.linkedin.version'),
            'X-Restli-Protocol-Version' => '2.0.0',
        ]);
    }

    private function decode(Response $response): array
    {
        if ($response->failed()) {
            $message = $response->json('message') ?? $response->json('error_description') ?? $response->reason();

            throw new LinkedInApiException("LinkedIn error: {$message}", $response->status());
        }

        return $response->json() ?? [];
    }
}
