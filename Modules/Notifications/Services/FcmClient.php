<?php

namespace Modules\Notifications\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * FCM HTTP v1 client. Authenticates with a Firebase service-account JSON
 * (RS256 JWT → OAuth2 access token, cached ~1h). The legacy server-key API
 * is dead — v1 is the only supported path for new projects.
 *
 * Credentials: services.fcm.credentials_path (env FCM_CREDENTIALS_PATH)
 * or services.fcm.credentials_json (env FCM_CREDENTIALS_JSON) for hosts
 * where the file can't live on disk.
 */
class FcmClient
{
    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';

    private const SCOPE = 'https://www.googleapis.com/auth/firebase.messaging';

    private const TOKEN_CACHE_KEY = 'fcm:oauth_token';

    /** @var array<string, mixed>|null */
    private ?array $account = null;

    public function isConfigured(): bool
    {
        return $this->account() !== null;
    }

    /**
     * Send to one device token. Returns 'sent' | 'invalid_token' | 'failed'.
     *
     * @param  array<string, string>  $data
     */
    public function sendToToken(string $token, string $title, string $body, array $data = [], string $platform = 'android'): string
    {
        $account = $this->account();
        if ($account === null) {
            return 'failed';
        }

        $accessToken = $this->accessToken($account);
        if ($accessToken === null) {
            return 'failed';
        }

        $projectId = (string) ($account['project_id'] ?? '');

        $message = [
            'token' => $token,
            'notification' => ['title' => $title, 'body' => $body],
            'data' => array_map('strval', $data),
        ];

        if ($platform === 'ios') {
            $message['apns'] = [
                'headers' => ['apns-priority' => '10'],
                'payload' => ['aps' => ['sound' => 'default']],
            ];
        } else {
            $message['android'] = ['priority' => 'HIGH'];
        }

        $response = Http::withToken($accessToken)
            ->post("https://fcm.googleapis.com/v1/projects/{$projectId}/messages:send", [
                'message' => $message,
            ]);

        if ($response->successful()) {
            return 'sent';
        }

        $errorCode = (string) ($response->json('error.details.0.errorCode') ?? '');
        $unregistered = in_array($errorCode, ['UNREGISTERED', 'SENDER_ID_MISMATCH'], true)
            || str_contains((string) $response->body(), 'UNREGISTERED');

        if ($unregistered) {
            return 'invalid_token';
        }

        Log::warning('FCM send failed', [
            'status' => $response->status(),
            'error' => $response->json('error.message'),
        ]);

        return 'failed';
    }

    /** @return array<string, mixed>|null */
    private function account(): ?array
    {
        if ($this->account !== null) {
            return $this->account;
        }

        $json = (string) config('services.fcm.credentials_json', '');
        if ($json !== '') {
            $decoded = json_decode($json, true);
            $this->account = is_array($decoded) ? $decoded : null;

            return $this->account;
        }

        $path = (string) config('services.fcm.credentials_path', '');
        if ($path === '' || ! is_file($path)) {
            return null;
        }

        $decoded = json_decode((string) file_get_contents($path), true);
        $this->account = is_array($decoded) && isset($decoded['private_key'], $decoded['client_email']) ? $decoded : null;

        return $this->account;
    }

    /** @param  array<string, mixed>  $account */
    private function accessToken(array $account): ?string
    {
        return Cache::remember(self::TOKEN_CACHE_KEY, 3300, function () use ($account): ?string {
            $now = time();
            $jwt = $this->signedJwt($account, $now);
            if ($jwt === null) {
                return null;
            }

            $response = Http::asForm()->post(self::TOKEN_URL, [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $jwt,
            ]);

            $token = $response->json('access_token');
            if (! is_string($token) || $token === '') {
                Log::warning('FCM OAuth token exchange failed', ['status' => $response->status()]);

                return null;
            }

            return $token;
        });
    }

    /** @param  array<string, mixed>  $account */
    private function signedJwt(array $account, int $now): ?string
    {
        $privateKey = (string) ($account['private_key'] ?? '');
        if ($privateKey === '') {
            return null;
        }

        $encode = fn (array $data): string => rtrim(strtr(base64_encode((string) json_encode($data)), '+/', '-_'), '=');

        $header = $encode(['alg' => 'RS256', 'typ' => 'JWT']);
        $claims = $encode([
            'iss' => $account['client_email'] ?? '',
            'scope' => self::SCOPE,
            'aud' => self::TOKEN_URL,
            'iat' => $now,
            'exp' => $now + 3600,
        ]);

        $signature = '';
        if (! openssl_sign("{$header}.{$claims}", $signature, $privateKey, OPENSSL_ALGO_SHA256)) {
            return null;
        }

        return "{$header}.{$claims}.".rtrim(strtr(base64_encode($signature), '+/', '-_'), '=');
    }
}
