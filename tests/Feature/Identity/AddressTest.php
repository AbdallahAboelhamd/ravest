<?php

namespace Tests\Feature\Identity;

use Tests\Feature\IdentityTestCase;

use App\Models\Address;

class AddressTest extends IdentityTestCase
{
    public function test_addresses_crud_with_ownership(): void
    {
        $user = $this->makeUser();
        $other = $this->makeUser();
        $token = $user->createToken('api')->plainTextToken;

        $res = $this->withToken($token)->postJson('/api/v1/addresses', [
            'label' => 'home',
            'line1' => 'King Fahd Rd',
            'city' => 'Hail',
            'district' => 'Al Salam',
            'lat' => 27.5,
            'lng' => 41.7,
            'is_default' => true,
        ])->assertCreated();

        $addressId = $res->json('data.id');
        $this->assertDatabaseHas('addresses', ['id' => $addressId, 'is_default' => 1]);

        // Second default address clears the first.
        $this->withToken($token)->postJson('/api/v1/addresses', [
            'label' => 'work',
            'line1' => 'Other St',
            'city' => 'Hail',
            'district' => 'Al Rehab',
            'lat' => 27.6,
            'lng' => 41.8,
            'is_default' => true,
        ])->assertCreated();

        $this->assertSame(1, Address::where('is_default', true)->where('user_id', $user->id)->count());

        // Other user cannot touch it. Forget cached guards so the second
        // token actually re-resolves to the other user.
        $otherToken = $other->createToken('api')->plainTextToken;
        $this->app['auth']->forgetGuards();
        $this->withToken($otherToken)->patchJson("/api/v1/addresses/{$addressId}", [
            'label' => 'work',
        ])->assertForbidden();

        $this->app['auth']->forgetGuards();
        $this->withToken($token)->deleteJson("/api/v1/addresses/{$addressId}")->assertOk();
        $this->assertSoftDeleted('addresses', ['id' => $addressId]);
    }
}
