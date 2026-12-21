<?php

namespace App\Services\Meta;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

/**
 * Thin wrapper around the Meta Graph API for Facebook Login for Business.
 * The login code becomes a long-lived user token (~60 days); page tokens read
 * through that token do not expire, so syncing relies on those.
 */
class MetaClient
{
    public static function configured(): bool
    {
        return filled(config('services.meta.client_id'))
            && filled(config('services.meta.client_secret'))
            && filled(config('services.meta.config_id'))
            && filled(config('services.meta.redirect'));
    }

    public function authorizeUrl(string $state): string
    {
        return 'https://www.facebook.com/'.$this->version().'/dialog/oauth?'.http_build_query([
            'client_id' => config('services.meta.client_id'),
            'redirect_uri' => config('services.meta.redirect'),
            'config_id' => config('services.meta.config_id'),
            'response_type' => 'code',
            'state' => $state,
        ]);
    }

    /** @return array{token: string, expires_at: ?Carbon} */
    public function exchangeCode(string $code): array
    {
        $short = $this->get('oauth/access_token', [
            'client_id' => config('services.meta.client_id'),
            'client_secret' => config('services.meta.client_secret'),
            'redirect_uri' => config('services.meta.redirect'),
            'code' => $code,
        ]);

        $long = $this->get('oauth/access_token', [
            'grant_type' => 'fb_exchange_token',
            'client_id' => config('services.meta.client_id'),
            'client_secret' => config('services.meta.client_secret'),
            'fb_exchange_token' => $this->requireToken($short),
        ]);

        $expiresIn = $long['expires_in'] ?? null;

        return [
            'token' => $this->requireToken($long),
            'expires_at' => is_numeric($expiresIn) ? now()->addSeconds((int) $expiresIn) : null,
        ];
    }

    /** @return array{id: string, name: ?string} */
    public function me(string $token): array
    {
        $me = $this->get('me', ['fields' => 'id,name', 'access_token' => $token]);

        if (empty($me['id'])) {
            throw new MetaApiException('Meta did not return a user id.');
        }

        return ['id' => (string) $me['id'], 'name' => $me['name'] ?? null];
    }

    /**
     * Pages the user granted, each with its page token and linked instagram
     * professional account (if any).
     *
     * @return list<array<string, mixed>>
     */
    public function pages(string $token): array
    {
        $response = $this->get('me/accounts', [
            'fields' => 'id,name,access_token,picture{url},instagram_business_account{id,username,name,profile_picture_url}',
            'limit' => 100,
            'access_token' => $token,
        ]);

        return array_values(array_filter(
            $response['data'] ?? [],
            fn ($page) => is_array($page) && ! empty($page['id']) && ! empty($page['access_token']),
        ));
    }

    // generic read of a graph node or edge with the given token
    public function read(string $path, array $query, string $token): array
    {
        return $this->get($path, [...$query, 'access_token' => $token]);
    }

    // form-encoded POST to a graph node or edge (publishing)
    public function write(string $path, array $params, string $token): array
    {
        $response = $this->http()->asForm()->timeout(120)->post($path, [...$params, 'access_token' => $token]);

        return $this->decode($response);
    }

    private function get(string $path, array $query): array
    {
        $response = $this->http()->get($path, $query);

        return $this->decode($response);
    }

    private function http(): PendingRequest
    {
        return Http::baseUrl('https://graph.facebook.com/'.$this->version())
            ->acceptJson()
            ->timeout(15);
    }

    private function decode(Response $response): array
    {
        if ($response->failed()) {
            $message = $response->json('error.message') ?? 'HTTP '.$response->status();

            throw new MetaApiException('Meta API error: '.$message, (int) $response->json('error.code', 0));
        }

        return $response->json() ?? [];
    }

    private function requireToken(array $payload): string
    {
        if (empty($payload['access_token']) || ! is_string($payload['access_token'])) {
            throw new MetaApiException('Meta did not return an access token.');
        }

        return $payload['access_token'];
    }

    private function version(): string
    {
        return config('services.meta.graph_version') ?: 'v23.0';
    }
}
