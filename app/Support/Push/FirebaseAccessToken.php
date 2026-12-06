<?php

namespace App\Support\Push;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Exchanges a Firebase service account for an OAuth 2.0 access token using the
 * HTTP v1 API's JWT bearer grant, and caches the token until it expires.
 */
class FirebaseAccessToken
{
    private const SCOPE = 'https://www.googleapis.com/auth/firebase.messaging';

    private const TOKEN_URI = 'https://oauth2.googleapis.com/token';

    /**
     * Access token lifetime requested from Google, in seconds.
     */
    private const LIFETIME = 3600;

    /**
     * @var array<string, mixed>|null
     */
    private ?array $credentials = null;

    public function token(): string
    {
        $credentials = $this->credentials();
        $cacheKey = 'firebase:access-token:'.sha1((string) $credentials['client_email']);
        $cached = Cache::get($cacheKey);

        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $response = Http::asForm()->post(
            (string) ($credentials['token_uri'] ?? self::TOKEN_URI),
            [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $this->signedAssertion($credentials),
            ],
        );

        if (! $response->successful()) {
            throw new FirebaseNotConfigured(sprintf(
                'Firebase rejected the service account credentials (HTTP %d).',
                $response->status(),
            ));
        }

        $token = $response->json('access_token');

        if (! is_string($token) || $token === '') {
            throw new FirebaseNotConfigured('Firebase did not return an access token.');
        }

        $expiresIn = (int) $response->json('expires_in', self::LIFETIME);

        Cache::put($cacheKey, $token, now()->addSeconds(max(60, $expiresIn - 60)));

        return $token;
    }

    public function projectId(): string
    {
        $configured = config('push.project_id');

        if (is_string($configured) && $configured !== '') {
            return $configured;
        }

        $projectId = $this->credentials()['project_id'] ?? null;

        if (! is_string($projectId) || $projectId === '') {
            throw new FirebaseNotConfigured('The service account file has no project_id.');
        }

        return $projectId;
    }

    /**
     * Read the service account file once per process, without logging it.
     *
     * @return array<string, mixed>
     */
    private function credentials(): array
    {
        if ($this->credentials !== null) {
            return $this->credentials;
        }

        $path = (string) config('push.credentials');
        $resolved = is_file($path) ? $path : base_path($path);

        if ($path === '' || ! is_file($resolved)) {
            throw new FirebaseNotConfigured(
                'The Firebase service account file was not found at '.($path !== '' ? $resolved : 'an empty path').'.',
            );
        }

        $decoded = json_decode((string) file_get_contents($resolved), true);

        if (! is_array($decoded)
            || ! is_string($decoded['client_email'] ?? null)
            || ! is_string($decoded['private_key'] ?? null)) {
            throw new FirebaseNotConfigured('The Firebase service account file is not valid JSON with client_email and private_key.');
        }

        return $this->credentials = $decoded;
    }

    /**
     * @param  array<string, mixed>  $credentials
     */
    private function signedAssertion(array $credentials): string
    {
        $issuedAt = time();

        $header = ['alg' => 'RS256', 'typ' => 'JWT'];
        $claims = [
            'iss' => $credentials['client_email'],
            'scope' => self::SCOPE,
            'aud' => (string) ($credentials['token_uri'] ?? self::TOKEN_URI),
            'iat' => $issuedAt,
            'exp' => $issuedAt + self::LIFETIME,
        ];

        $segments = [
            $this->base64UrlEncode((string) json_encode($header)),
            $this->base64UrlEncode((string) json_encode($claims)),
        ];

        $signature = '';

        if (! openssl_sign(implode('.', $segments), $signature, (string) $credentials['private_key'], OPENSSL_ALGO_SHA256)) {
            throw new FirebaseNotConfigured('The service account private key could not sign the Firebase assertion.');
        }

        return implode('.', [...$segments, $this->base64UrlEncode($signature)]);
    }

    private function base64UrlEncode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
