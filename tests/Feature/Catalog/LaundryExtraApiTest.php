<?php

namespace Tests\Feature\Catalog;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Catalog\Database\Factories\LaundryFactory;
use Modules\Catalog\Models\LaundryExtra;
use Modules\Catalog\Models\LaundryStaff;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class LaundryExtraApiTest extends TestCase
{
    use RefreshDatabase;

    private function userWithRole(UserRole $role): User
    {
        $user = User::factory()->create();
        $user->assignRole(Role::findOrCreate($role->value, 'web'));

        return $user;
    }

    public function test_laundry_owner_can_create_extra(): void
    {
        $owner = $this->userWithRole(UserRole::Laundry);
        $laundry = LaundryFactory::new()->create(['owner_id' => $owner->id]);

        $this->actingAs($owner)->postJson('/api/v1/laundry/extras', [
            'laundry_id' => $laundry->id,
            'name_ar' => 'شامبو', 'name_en' => 'Shampoo',
            'price' => '5.00', 'pricing_unit' => 'per_piece',
        ])->assertCreated();

        $this->assertDatabaseHas('laundry_extras', ['laundry_id' => $laundry->id, 'name_ar' => 'شامبو']);
    }

    public function test_cross_tenant_fails(): void
    {
        $owner = $this->userWithRole(UserRole::Laundry);
        $other = $this->userWithRole(UserRole::Laundry);
        $laundry = LaundryFactory::new()->create(['owner_id' => $other->id]);

        $this->actingAs($owner)->postJson('/api/v1/laundry/extras', [
            'laundry_id' => $laundry->id,
            'name_ar' => 'x', 'name_en' => 'x', 'price' => '5.00', 'pricing_unit' => 'per_piece',
        ])->assertForbidden();
    }

    public function test_staff_with_services_manage_can_create(): void
    {
        $owner = $this->userWithRole(UserRole::Laundry);
        $staffUser = $this->userWithRole(UserRole::Laundry);
        $laundry = LaundryFactory::new()->create(['owner_id' => $owner->id]);
        LaundryStaff::query()->create([
            'laundry_id' => $laundry->id, 'user_id' => $staffUser->id,
            'permissions' => ['services.manage'],
        ]);

        $this->actingAs($staffUser)->postJson('/api/v1/laundry/extras', [
            'laundry_id' => $laundry->id,
            'name_ar' => 'x', 'name_en' => 'x', 'price' => '5.00', 'pricing_unit' => 'per_piece',
        ])->assertCreated();
    }

    public function test_index_filters_by_laundry_id(): void
    {
        $owner = $this->userWithRole(UserRole::Laundry);
        $laundry = LaundryFactory::new()->create(['owner_id' => $owner->id]);
        LaundryExtra::query()->create(['laundry_id' => $laundry->id, 'name_ar' => 'e1', 'name_en' => 'e1', 'price' => '5.00', 'pricing_unit' => 'per_piece']);
        LaundryExtra::query()->create(['laundry_id' => $laundry->id, 'name_ar' => 'e2', 'name_en' => 'e2', 'price' => '3.00', 'pricing_unit' => 'per_piece']);

        $other = LaundryFactory::new()->create();
        LaundryExtra::query()->create(['laundry_id' => $other->id, 'name_ar' => 'e3', 'name_en' => 'e3', 'price' => '1.00', 'pricing_unit' => 'per_piece']);

        $this->actingAs($owner)->getJson('/api/v1/laundry/extras?laundry_id='.$laundry->id)
            ->assertOk()->assertJsonCount(2, 'data');
    }

    public function test_update_requires_manage(): void
    {
        $owner = $this->userWithRole(UserRole::Laundry);
        $other = $this->userWithRole(UserRole::Laundry);
        $laundry = LaundryFactory::new()->create(['owner_id' => $owner->id]);
        $extra = LaundryExtra::query()->create(['laundry_id' => $laundry->id, 'name_ar' => 'x', 'name_en' => 'x', 'price' => '5.00', 'pricing_unit' => 'per_piece']);

        $this->actingAs($other)->patchJson("/api/v1/laundry/extras/{$extra->id}", ['price' => '10.00'])
            ->assertForbidden();

        $this->actingAs($owner)->patchJson("/api/v1/laundry/extras/{$extra->id}", ['price' => '10.00'])
            ->assertOk()->assertJsonPath('data.price', '10.00');
    }

    public function test_destroy_requires_manage(): void
    {
        $owner = $this->userWithRole(UserRole::Laundry);
        $other = $this->userWithRole(UserRole::Laundry);
        $laundry = LaundryFactory::new()->create(['owner_id' => $owner->id]);
        $extra = LaundryExtra::query()->create(['laundry_id' => $laundry->id, 'name_ar' => 'x', 'name_en' => 'x', 'price' => '5.00', 'pricing_unit' => 'per_piece']);

        $this->actingAs($other)->deleteJson("/api/v1/laundry/extras/{$extra->id}")
            ->assertForbidden();

        $this->actingAs($owner)->deleteJson("/api/v1/laundry/extras/{$extra->id}")
            ->assertNoContent();

        $this->assertSoftDeleted('laundry_extras', ['id' => $extra->id]);
    }
}
