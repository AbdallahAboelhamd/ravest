<?php

namespace Tests\Feature\Catalog;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Catalog\Database\Factories\LaundryFactory;
use Modules\Catalog\Models\LaundryStaff;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class LaundryProfileApiTest extends TestCase
{
    use RefreshDatabase;

    private function userWithRole(UserRole $role): User
    {
        $user = User::factory()->create();
        $user->assignRole(Role::findOrCreate($role->value, 'web'));

        return $user;
    }

    public function test_owner_can_show_and_update_profile(): void
    {
        $owner = $this->userWithRole(UserRole::Laundry);
        $laundry = LaundryFactory::new()->create(['owner_id' => $owner->id]);

        $this->actingAs($owner)->getJson('/api/v1/laundry/profile?laundry_id='.$laundry->id)
            ->assertOk()->assertJsonPath('data.id', $laundry->id);

        $this->actingAs($owner)->patchJson('/api/v1/laundry/profile', [
            'laundry_id' => $laundry->id, 'name_ar' => 'اسم جديد', 'is_open' => false,
        ])->assertOk()->assertJsonPath('data.is_open', false);

        $this->assertDatabaseHas('laundries', ['id' => $laundry->id, 'name_ar' => 'اسم جديد']);
    }

    public function test_cross_tenant_is_forbidden(): void
    {
        $owner = $this->userWithRole(UserRole::Laundry);
        $other = $this->userWithRole(UserRole::Laundry);
        $laundry = LaundryFactory::new()->create(['owner_id' => $other->id]);

        $this->actingAs($owner)->getJson('/api/v1/laundry/profile?laundry_id='.$laundry->id)
            ->assertForbidden();
        $this->actingAs($owner)->patchJson('/api/v1/laundry/profile', [
            'laundry_id' => $laundry->id, 'name_ar' => 'x',
        ])->assertForbidden();
    }

    public function test_staff_with_profile_edit_can_view_and_update(): void
    {
        $owner = $this->userWithRole(UserRole::Laundry);
        $staffUser = $this->userWithRole(UserRole::Laundry);
        $laundry = LaundryFactory::new()->create(['owner_id' => $owner->id]);
        LaundryStaff::query()->create([
            'laundry_id' => $laundry->id, 'user_id' => $staffUser->id,
            'permissions' => ['profile.edit'],
        ]);

        $this->actingAs($staffUser)->getJson('/api/v1/laundry/profile?laundry_id='.$laundry->id)
            ->assertOk();
        $this->actingAs($staffUser)->patchJson('/api/v1/laundry/profile', [
            'laundry_id' => $laundry->id, 'phone' => '0500000000',
        ])->assertOk();
    }

    public function test_staff_without_profile_edit_is_forbidden(): void
    {
        $owner = $this->userWithRole(UserRole::Laundry);
        $staffUser = $this->userWithRole(UserRole::Laundry);
        $laundry = LaundryFactory::new()->create(['owner_id' => $owner->id]);
        LaundryStaff::query()->create([
            'laundry_id' => $laundry->id, 'user_id' => $staffUser->id,
            'permissions' => ['services.manage'],
        ]);

        $this->actingAs($staffUser)->getJson('/api/v1/laundry/profile?laundry_id='.$laundry->id)
            ->assertForbidden();
        $this->actingAs($staffUser)->patchJson('/api/v1/laundry/profile', [
            'laundry_id' => $laundry->id, 'phone' => '0500000000',
        ])->assertForbidden();
    }

    public function test_lat_lng_validation(): void
    {
        $owner = $this->userWithRole(UserRole::Laundry);
        $laundry = LaundryFactory::new()->create(['owner_id' => $owner->id]);

        $this->actingAs($owner)->patchJson('/api/v1/laundry/profile', [
            'laundry_id' => $laundry->id, 'lat' => '999',
        ])->assertUnprocessable();
    }

    public function test_unauthenticated_is_rejected(): void
    {
        $this->getJson('/api/v1/laundry/profile?laundry_id=1')->assertUnauthorized();
    }
}
