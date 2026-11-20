<?php

namespace App\Services;

use Exception;
use Firebase\JWT\JWT;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class Agent
{
    private string $jwtSecret;

    private string $jwtAlgorithm;

    private int $jwtExpiration;

    private string $apiBaseUrl;

    private const CACHE_KEY = 'ai_agent_jwt_token';

    /**
     * @throws RuntimeException if required config values are missing
     */
    public function __construct()
    {
        $this->jwtSecret = (string) config('services.agent.jwt_secret', '');
        $this->jwtAlgorithm = (string) config('services.agent.jwt_algorithm', 'HS256');
        $this->jwtExpiration = (int) config('services.agent.jwt_expiration', 86400);
        $this->apiBaseUrl = rtrim((string) config('services.agent.api_base_url', ''), '/');

        if (empty($this->jwtSecret)) {
            throw new RuntimeException('AGENT_JWT_SECRET is not configured');
        }

        if (empty($this->apiBaseUrl)) {
            throw new RuntimeException('AGENT_API_BASE_URL is not configured');
        }
    }

    /**
     * Returns a cached JWT token, generating a new one if absent.
     */
    private function getAccessToken(): string
    {
        return Cache::get(self::CACHE_KEY) ?? $this->generateToken();
    }

    /**
     * Generates a new service-to-service JWT and caches it.
     *
     * @throws RuntimeException on encoding failure
     */
    private function generateToken(): string
    {
        $payload = [
            'uid' => (int) config('services.agent.service_uid', 0),
            'iat' => time(),
            'exp' => time() + $this->jwtExpiration,
        ];

        try {
            $token = JWT::encode($payload, $this->jwtSecret, $this->jwtAlgorithm);
            Cache::put(self::CACHE_KEY, $token, $this->jwtExpiration);

            return $token;
        } catch (Exception $e) {
            Log::error('Agent: failed to generate JWT', ['error' => $e->getMessage()]);
            throw new RuntimeException('Failed to generate JWT token', 0, $e);
        }
    }

    /**
     * Clears the cached JWT, forcing a new token on the next request.
     */
    private function clearToken(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /**
     * Makes an authenticated HTTP request to the agent API.
     * Retries once with a fresh token on 401.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     *
     * @throws Exception on non-successful response
     */
    private function request(string $method, string $path, array $data = [], bool $retry = true): array
    {
        $url = $this->apiBaseUrl.'/'.ltrim($path, '/');

        /** @var Response $response */
        $response = Http::withToken($this->getAccessToken())
            ->acceptJson()
            ->timeout(60)
            ->{strtolower($method)}($url, $data);

        if ($response->status() === 401 && $retry) {
            $this->clearToken();

            return $this->request($method, $path, $data, retry: false);
        }

        if (! $response->successful()) {
            Log::error('Agent API error', ['status' => $response->status(), 'body' => $response->body()]);
            throw new Exception("Agent request failed ({$response->status()}): {$response->body()}");
        }

        return $response->json() ?? [];
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private function get(string $path, array $params = []): array
    {
        return $this->request('GET', $path, $params);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function post(string $path, array $data = []): array
    {
        return $this->request('POST', $path, $data);
    }

    // -------------------------------------------------------------------------

    /**
     * Checks if the agent API is reachable.
     */
    public function health(): bool
    {
        try {
            return ($this->get('/health')['status'] ?? '') === 'ok';
        } catch (Exception $e) {
            Log::error('Agent health check failed', ['error' => $e->getMessage()]);

            return false;
        }
    }

    /**
     * Sends a message to the agent within a session thread.
     * If no thread ID is provided, the agent auto-generates one and returns it.
     * Use the returned thread_id in subsequent calls to continue the conversation.
     *
     * @return array{response: string, thread_id: string}
     *
     * @throws Exception on API failure
     */
    public function send(string $message, ?string $threadId = null, ?string $context = null): array
    {
        $payload = array_filter([
            'message' => $message,
            'thread_id' => $threadId,
            'context' => $context,
        ], fn ($v) => $v !== null);

        return $this->post('/api/chat', $payload);
    }

    /**
     * Sends a one-shot message with no memory stored or returned.
     * Suitable for document analysis or any task that doesn't need history.
     *
     * @return array{response: string, thread_id: null}
     *
     * @throws Exception on API failure
     */
    public function analyze(string $message): array
    {
        return $this->post('/api/chat', [
            'message' => $message,
            'stateless' => true,
        ]);
    }

    /**
     * Returns the full conversation history for a thread.
     *
     * @return array{thread_id: string, messages: array<int, array{role: string, content: string}>}
     *
     * @throws Exception on API failure
     */
    public function history(string $threadId): array
    {
        return $this->get("/api/chat/history/{$threadId}");
    }
}
