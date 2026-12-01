<?php

namespace Tests\Feature\Notifications;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Modules\Notifications\Services\FcmClient;
use Tests\TestCase;

class FcmClientTest extends TestCase
{
    private string $credentialsPath;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();

        // Generate a throwaway RSA key so openssl_sign works in tests.
        // Windows PHP often needs an explicit openssl.cnf path.
        $opensslCnf = 'C:/php/extras/ssl/openssl.cnf';
        $hasCnf = is_file($opensslCnf);
        $key = $hasCnf
            ? openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA, 'config' => $opensslCnf])
            : openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $this->assertNotFalse($key, 'openssl_pkey_new failed — check openssl.cnf');
        $exported = $hasCnf
            ? openssl_pkey_export($key, $privateKeyPem, null, ['config' => $opensslCnf])
            : openssl_pkey_export($key, $privateKeyPem);
        $this->assertTrue($exported, 'openssl_pkey_export failed');

        $this->credentialsPath = storage_path('app/testing-fcm-sa.json');
        file_put_contents($this->credentialsPath, json_encode([
            'project_id' => 'test-project',
            'client_email' => 'test@test.iam.gserviceaccount.com',
            'private_key' => $privateKeyPem,
        ]));

        config(['services.fcm.credentials_path' => $this->credentialsPath, 'services.fcm.credentials_json' => '']);
    }

    protected function tearDown(): void
    {
        @unlink($this->credentialsPath);
        parent::tearDown();
    }

    public function test_not_configured_without_credentials(): void
    {
        config(['services.fcm.credentials_path' => '', 'services.fcm.credentials_json' => '']);

        $this->assertFalse(app(FcmClient::class)->isConfigured());
    }

    public function test_sends_v1_message_with_oauth_token(): void
    {
        Http::fake([
            'https://oauth2.googleapis.com/*' => Http::response(['access_token' => 'ya29.test', 'expires_in' => 3600]),
            'https://fcm.googleapis.com/*' => Http::response(['name' => 'projects/test/messages/1'], 200),
        ]);

        $result = app(FcmClient::class)->sendToToken('device-token-1', 'Title', 'Body', ['type' => 'order'], 'android');

        $this->assertSame('sent', $result);

        Http::assertSent(fn ($request) => str_contains($request->url(), 'fcm.googleapis.com/v1/projects/test-project/messages:send'));
        Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Bearer ya29.test'));
        Http::assertSent(fn ($request) => str_contains($request->url(), 'messages:send')
            && ($request->data()['message']['token'] ?? null) === 'device-token-1'
            && ($request->data()['message']['notification']['title'] ?? null) === 'Title'
            && ($request->data()['message']['data']['type'] ?? null) === 'order');
    }

    public function test_unregistered_token_reports_invalid(): void
    {
        Http::fake([
            'https://oauth2.googleapis.com/*' => Http::response(['access_token' => 'ya29.test']),
            'https://fcm.googleapis.com/*' => Http::response([
                'error' => ['details' => [['errorCode' => 'UNREGISTERED']]],
            ], 404),
        ]);

        $this->assertSame('invalid_token', app(FcmClient::class)->sendToToken('dead-token', 'T', 'B'));
    }

    public function test_oauth_token_is_cached(): void
    {
        Http::fake([
            'https://oauth2.googleapis.com/*' => Http::response(['access_token' => 'ya29.cached']),
            'https://fcm.googleapis.com/*' => Http::response([], 200),
        ]);

        $client = app(FcmClient::class);
        $client->sendToToken('t1', 'T', 'B');
        $client->sendToToken('t2', 'T', 'B');

        Http::assertSentCount(3); // 1 OAuth + 2 sends — token fetched once
    }
}
