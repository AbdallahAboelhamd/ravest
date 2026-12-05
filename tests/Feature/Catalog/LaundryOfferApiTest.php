<?php

namespace Tests\Feature\Catalog;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Catalog\Database\Factories\LaundryFactory;
use Modules\Catalog\Database\Factories\OfferFactory;
use Modules\Catalog\Models\LaundryStaff;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class LaundryOfferApiTest extends TestCase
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
            'name_ar' => 'عرض', 'name_en' => 'Offer',
            'discount_type' => 'percent', 'value' => '20.00',
        ], $overrides);
    }

    public function test_owner_can_create_offer(): void
    {
        $owner = $this->userWithRole(UserRole::Laundry);
        $laundry = LaundryFactory::new()->create(['owner_id' => $owner->id]);

        $this->actingAs($owner)->postJson('/api/v1/laundry/offers', $this->payload($laundry->id))
            ->assertCreated()->assertJsonPath('data.discount_type', 'percent');

        $this->assertDatabaseHas('offers', ['laundry_id' => $laundry->id, 'discount_type' => 'percent']);
    }

    public function test_cross_tenant_create_is_forbidden(): void
    {
        $owner = $this->userWithRole(UserRole::Laundry);
        $other = $this->userWithRole(UserRole::Laundry);
        $laundry = LaundryFactory::new()->create(['owner_id' => $other->id]);

        $this->actingAs($owner)->postJson('/api/v1/laundry/offers', $this->payload($laundry->id))
            ->assertForbidden();
    }

    public function test_percent_over_100_is_rejected(): void
    {
        $owner = $this->userWithRole(UserRole::Laundry);
        $laundry = LaundryFactory::new()->create(['owner_id' => $owner->id]);

        $this->actingAs($owner)->postJson('/api/v1/laundry/offers',
            $this->payload($laundry->id, ['value' => '150.00']))->assertUnprocessable();
    }

    public function test_ends_at_must_be_after_starts_at(): void
    {
        $owner = $this->userWithRole(UserRole::Laundry);
        $laundry = LaundryFactory::new()->create(['owner_id' => $owner->id]);

        $this->actingAs($owner)->postJson('/api/v1/laundry/offers', $this->payload($laundry->id, [
            'starts_at' => '2026-12-10', 'ends_at' => '2026-12-01',
        ]))->assertUnprocessable();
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

        $this->actingAs($staffUser)->postJson('/api/v1/laundry/offers', $this->payload($laundry->id))
            ->assertCreated();
    }

    public function test_index_filters_by_laundry_id(): void
    {
        $owner = $this->userWithRole(UserRole::Laundry);
        $laundry = LaundryFactory::new()->create(['owner_id' => $owner->id]);
        OfferFactory::new()->count(2)->create(['laundry_id' => $laundry->id]);
        OfferFactory::new()->create();

        $this->actingAs($owner)->getJson('/api/v1/laundry/offers?laundry_id='.$laundry->id)
            ->assertOk()->assertJsonCount(2, 'data');
    }

    public function test_update_and_destroy_require_manage(): void
    {
        $owner = $this->userWithRole(UserRole::Laundry);
        $other = $this->userWithRole(UserRole::Laundry);
        $laundry = LaundryFactory::new()->create(['owner_id' => $owner->id]);
        $offer = OfferFactory::new()->create(['laundry_id' => $laundry->id]);

        $this->actingAs($other)->patchJson("/api/v1/laundry/offers/{$offer->id}", ['value' => '30.00'])
            ->assertForbidden();
        $this->actingAs($other)->deleteJson("/api/v1/laundry/offers/{$offer->id}")->assertForbidden();

        $this->actingAs($owner)->patchJson("/api/v1/laundry/offers/{$offer->id}", ['value' => '30.00'])
            ->assertOk();
        $this->actingAs($owner)->deleteJson("/api/v1/laundry/offers/{$offer->id}")->assertNoContent();

        $this->assertSoftDeleted('offers', ['id' => $offer->id]);
    }
}
