<?php

declare(strict_types=1);

namespace Wr\Core\Client;

use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

/** Talks to the central API and renews the device tokens transparently. */
final class ApiClient
{
    public function __construct(private ClientState $state, private SessionStore $session) {}

    /** Validates a server address. HTTPS is required outside this computer. */
    public static function normalizeUrl(string $url): string
    {
        $url = rtrim(trim($url), '/');
        $parts = parse_url($url);
        $scheme = strtolower($parts['scheme'] ?? '');
        $host = strtolower($parts['host'] ?? '');

        if ($host === '' || ! in_array($scheme, ['http', 'https'], true)
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) {
            throw ValidationException::withMessages(['api_url' => __('wr::client.invalid_url')]);
        }

        if ($scheme === 'http' && ! in_array($host, ['localhost', '127.0.0.1', '[::1]'], true) && ! config('wr-client.allow_insecure')) {
            throw ValidationException::withMessages(['api_url' => __('wr::client.https_required')]);
        }

        return preg_replace('#/api/v1$#', '', $url);
    }

    public function login(string $email, string $password): array
    {
        return $this->send('POST', 'auth/login', [
            'email' => $email,
            'password' => $password,
            'device_name' => $this->state->deviceName(),
        ], authenticated: false);
    }

    public function revokeToken(string $token): void
    {
        try {
            $this->request('POST', 'auth/logout', [], $token);
        } catch (ApiException) {
            // Expires on its own.
        }
    }

    public function get(string $path, array $query = []): array
    {
        return $this->send('GET', $path, $query);
    }

    public function post(string $path, array $data = []): array
    {
        return $this->send('POST', $path, $data);
    }

    public function put(string $path, array $data = []): array
    {
        return $this->send('PUT', $path, $data);
    }

    public function delete(string $path): array
    {
        return $this->send('DELETE', $path);
    }

    public function send(string $method, string $path, array $data = [], bool $authenticated = true): array
    {
        $token = null;

        if ($authenticated) {
            $tokens = $this->session->tokens() ?? throw $this->expired();

            if (CarbonImmutable::parse($tokens['access_expires_at'])->subSeconds(30)->isPast()) {
                $tokens = $this->refresh($tokens['access_token']);
            }

            $token = $tokens['access_token'];
        }

        $response = $this->request($method, $path, $data, $token);

        if ($authenticated && $response->status() === 401) {
            $response = $this->request($method, $path, $data, $this->refresh($token)['access_token']);

            if ($response->status() === 401) {
                throw $this->expired();
            }
        }

        return $this->decode($response);
    }

    /** Rotates the tokens once, even when several processes notice the expiry at the same time. */
    private function refresh(string $staleAccess): array
    {
        return Cache::lock('wr-client:refresh', 60)->block(25, function () use ($staleAccess): array {
            $tokens = $this->session->tokens() ?? throw $this->expired();

            if ($tokens['access_token'] !== $staleAccess) {
                return $tokens;
            }

            $response = $this->request('POST', 'auth/refresh', ['refresh_token' => $tokens['refresh_token']], null);

            if (in_array($response->status(), [401, 422], true)) {
                throw $this->expired();
            }

            $fresh = $this->decode($response);
            $this->session->store($fresh);

            return $this->session->tokens();
        });
    }

    private function request(string $method, string $path, array $data, ?string $token): Response
    {
        $request = Http::baseUrl($this->state->apiUrl().'/api/v1/')
            ->acceptJson()
            ->asJson()
            ->withoutRedirecting()
            ->connectTimeout(config('wr-client.connect_timeout'))
            ->timeout(config('wr-client.timeout'))
            ->withHeaders(['X-Locale' => $this->state->locale()]);

        if ($token !== null) {
            $request = $request->withToken($token);
        }

        try {
            return $method === 'GET'
                ? $request->get($path, $data)
                : $request->send($method, $path, ['json' => $data ?: (object) []]);
        } catch (ConnectionException) {
            throw new ApiException(__('wr::client.offline'));
        }
    }

    private function decode(Response $response): array
    {
        if ($response->successful()) {
            return $response->status() === 204 ? [] : (array) $response->json();
        }

        $status = $response->status();
        $message = match (true) {
            $status === 429 => __('wr::client.too_many_requests'),
            $status >= 500 => __('wr::client.server_error'),
            default => (string) ($response->json('message') ?: __('wr::client.request_failed')),
        };

        throw new ApiException($message, $status >= 500 ? 0 : $status, (array) ($response->json('errors') ?? []));
    }

    private function expired(): ApiException
    {
        $this->session->expire();

        return new ApiException(__('wr::client.session_expired'), 401);
    }
}
