<?php

namespace Tests\Feature\Catalog;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Catalog\Database\Factories\LaundryFactory;
use Modules\Catalog\Database\Factories\ServiceFactory;
use Modules\Catalog\Models\LaundryStaff;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class LaundryServiceApiTest extends TestCase
{
    use RefreshDatabase;

    private function userWithRole(UserRole $role): User
    {
        $user = User::factory()->create();
        $user->assignRole(Role::findOrCreate($role->value, 'web'));

        return $user;
    }

    private function payload(int $laundryId, array $overrides = []): array
    {
        return array_merge([
            'laundry_id' => $laundryId,
            'name_ar' => 'غسيل', 'name_en' => 'Wash',
            'unit' => 'kg', 'min_order_amount' => '10.00',
        ], $overrides);
    }

    public function test_owner_can_create_show_update_destroy_service(): void
    {
        $owner = $this->userWithRole(UserRole::Laundry);
        $laundry = LaundryFactory::new()->create(['owner_id' => $owner->id]);

        $id = $this->actingAs($owner)->postJson('/api/v1/laundry/services', $this->payload($laundry->id))
            ->assertCreated()->json('data.id');

        $this->assertDatabaseHas('services', ['id' => $id, 'laundry_id' => $laundry->id]);

        $this->actingAs($owner)->getJson("/api/v1/laundry/services/{$id}")
            ->assertOk()->assertJsonPath('data.id', $id);

        $this->actingAs($owner)->patchJson("/api/v1/laundry/services/{$id}", ['name_en' => 'Dry Clean'])
            ->assertOk()->assertJsonPath('data.name_en', 'Dry Clean');

        $this->actingAs($owner)->deleteJson("/api/v1/laundry/services/{$id}")->assertNoContent();
        $this->assertSoftDeleted('services', ['id' => $id]);
    }

    public function test_cross_tenant_is_forbidden_everywhere(): void
    {
        $owner = $this->userWithRole(UserRole::Laundry);
        $other = $this->userWithRole(UserRole::Laundry);
        $laundry = LaundryFactory::new()->create(['owner_id' => $other->id]);
        $service = ServiceFactory::new()->create(['laundry_id' => $laundry->id]);

        $this->actingAs($owner)->postJson('/api/v1/laundry/services', $this->payload($laundry->id))
            ->assertForbidden();
        $this->actingAs($owner)->getJson("/api/v1/laundry/services/{$service->id}")
            ->assertForbidden();
        $this->actingAs($owner)->deleteJson("/api/v1/laundry/services/{$service->id}")
            ->assertForbidden();
    }

    public function test_invalid_unit_is_rejected(): void
    {
        $owner = $this->userWithRole(UserRole::Laundry);
        $laundry = LaundryFactory::new()->create(['owner_id' => $owner->id]);

        $this->actingAs($owner)->postJson('/api/v1/laundry/services',
            $this->payload($laundry->id, ['unit' => 'liter']))->assertUnprocessable();
    }

    public function test_staff_with_services_manage_can_manage(): void
    {
        $owner = $this->userWithRole(UserRole::Laundry);
        $staffUser = $this->userWithRole(UserRole::Laundry);
        $laundry = LaundryFactory::new()->create(['owner_id' => $owner->id]);
        LaundryStaff::query()->create([
            'laundry_id' => $laundry->id, 'user_id' => $staffUser->id,
            'permissions' => ['services.manage'],
        ]);

        $this->actingAs($staffUser)->postJson('/api/v1/laundry/services', $this->payload($laundry->id))
            ->assertCreated();
    }

    public function test_unauthenticated_is_rejected(): void
    {
        $this->postJson('/api/v1/laundry/services', [])->assertUnauthorized();
    }
}
