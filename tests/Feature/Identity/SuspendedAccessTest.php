<?php

namespace Tests\Feature\Identity;

use Tests\Feature\IdentityTestCase;

class SuspendedAccessTest extends IdentityTestCase
{
    public function test_suspended_user_token_is_rejected_on_api_calls(): void
    {
        $user = $this->makeUser();
        $token = $user->createToken('api')->plainTextToken;

        // Active token works.
        $this->withToken($token)->getJson('/api/v1/auth/me')->assertOk();

        // Suspend → the SAME token must now be rejected (status was only
        // checked at login before the EnsureUserIsActive middleware).
        $user->update(['status' => 'suspended']);
        // Guards cache the resolved user per app instance — forget them so
        // the next request re-authenticates like a fresh process would.
        $this->app['auth']->forgetGuards();

        $this->withToken($token)->getJson('/api/v1/auth/me')->assertForbidden();
        $this->withToken($token)->getJson('/api/v1/addresses')->assertForbidden();
    }

    public function test_active_user_and_guests_are_unaffected(): void
    {
        $user = $this->makeUser();
        $token = $user->createToken('api')->plainTextToken;

        $this->withToken($token)->getJson('/api/v1/auth/me')->assertOk();

        // Public endpoint still works for guests.
        $this->getJson('/api/v1/faqs')->assertOk();
    }
}
