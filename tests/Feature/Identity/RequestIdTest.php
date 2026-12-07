<?php

namespace Tests\Feature\Identity;

use Tests\Feature\IdentityTestCase;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class RequestIdTest extends IdentityTestCase
{
    public function test_every_api_response_carries_a_request_id(): void
    {
        $response = $this->getJson('/api/v1/auth/me');

        $requestId = $response->headers->get('X-Request-Id');

        $this->assertIsString($requestId);
        $this->assertTrue(Str::isUuid($requestId));
    }

    public function test_audit_rows_written_during_a_request_share_its_request_id(): void
    {
        $email = 'trace@example.com';
        $code = $this->otpCodeFor($email);

        $response = $this->postJson('/api/v1/auth/register', [
            'email' => $email,
            'name' => 'Trace Me',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'otp_code' => $code,
            'role' => 'customer',
        ])->assertCreated();

        $requestId = $response->headers->get('X-Request-Id');

        $this->assertSame(
            $requestId,
            DB::table('audit_logs')->where('action', 'auth.register')->value('request_id'),
        );
    }

    public function test_a_client_supplied_request_id_is_echoed_back(): void
    {
        $requestId = 'client-trace-0001';

        $this->withHeaders(['X-Request-Id' => $requestId])
            ->getJson('/api/v1/auth/me')
            ->assertHeader('X-Request-Id', $requestId);
    }

    public function test_an_invalid_request_id_is_replaced_with_a_fresh_uuid(): void
    {
        $invalid = str_repeat('a', 200);

        $response = $this->withHeaders(['X-Request-Id' => $invalid])
            ->getJson('/api/v1/auth/me');

        $this->assertNotSame($invalid, $response->headers->get('X-Request-Id'));
        $this->assertTrue(Str::isUuid($response->headers->get('X-Request-Id')));
    }
}
