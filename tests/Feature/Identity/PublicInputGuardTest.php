<?php

namespace Tests\Feature\Identity;

use Tests\Feature\IdentityTestCase;

/**
 * Regression test for the red-team finding: non-string `email` input
 * (arrays/objects) used to crash the rate-limiter key builders with a
 * 500 before validation ever ran. Public endpoints must return 422.
 */
class PublicInputGuardTest extends IdentityTestCase
{
    public function test_array_email_inputs_return_422_not_500(): void
    {
        $cases = [
            '/api/v1/auth/login' => ['password' => 'secret123'],
            '/api/v1/auth/otp/send' => ['purpose' => 'register'],
            '/api/v1/auth/register' => ['password' => 'secret123', 'password_confirmation' => 'secret123', 'name' => 'Test'],
            '/api/v1/auth/password/forgot' => [],
        ];

        foreach ($cases as $uri => $extra) {
            $response = $this->postJson($uri, array_merge(['email' => ['a@b.c']], $extra));

            $this->assertSame(422, $response->status(), "{$uri} should validate, not crash.");
        }
    }
}
