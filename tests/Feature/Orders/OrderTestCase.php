<?php

namespace Tests\Feature\Orders;

use App\Enums\UserRole;
use App\Models\Address;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

abstract class OrderTestCase extends TestCase
{
    use RefreshDatabase;

    protected function userWithRole(UserRole $role): User
    {
        $user = User::factory()->create(['status' => 'active']);
        $user->assignRole(Role::findOrCreate($role->value, 'web'));

        return $user;
    }

    protected function addressFor(User $user, string $lat, string $lng): Address
    {
        return Address::query()->create([
            'user_id' => $user->id, 'label' => 'home', 'line1' => 'King Fahd Road',
            'city' => 'Hail', 'district' => 'Al Salam', 'lat' => $lat, 'lng' => $lng,
        ]);
    }
}
