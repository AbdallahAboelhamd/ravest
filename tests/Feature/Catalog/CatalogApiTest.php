<?php

namespace Tests\Feature\Catalog;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Modules\Catalog\Database\Factories\LaundryFactory;
use Modules\Catalog\Database\Factories\ServiceFactory;
use Modules\Catalog\Events\LaundryApproved;
use Modules\Catalog\Models\GarmentType;
use Modules\Catalog\Models\LaundryStaff;
use Modules\Catalog\Models\ServicePrice;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CatalogApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $connection = $this->app['db']->connection();
        if ($connection->getDriverName() === 'sqlite') {
            $pdo = $connection->getPdo();
            $pdo->sqliteCreateFunction('RADIANS', 'deg2rad');
            $pdo->sqliteCreateFunction('SIN', 'sin');
            $pdo->sqliteCreateFunction('COS', 'cos');
            $pdo->sqliteCreateFunction('SQRT', 'sqrt');
            $pdo->sqliteCreateFunction('POWER', 'pow');
            $pdo->sqliteCreateFunction('ASIN', 'asin');
        }
    }

    public function test_customer_laundry_browse_sorts_by_distance_and_hides_owner_id(): void
    {
        $far = LaundryFactory::new()->create(['status' => 'approved', 'lat' => '27.7000000', 'lng' => '41.7000000']);
        $near = LaundryFactory::new()->create(['status' => 'approved', 'lat' => '27.5001000', 'lng' => '41.5001000']);
        LaundryFactory::new()->create(['status' => 'pending', 'lat' => '27.5000000', 'lng' => '41.5000000']);

        $response = $this->getJson('/api/v1/customer/laundries?lat=27.5000000&lng=41.5000000');

        $response->assertOk()
            ->assertJsonPath('data.0.id', $near->id)
            ->assertJsonPath('data.1.id', $far->id)
            ->assertJsonMissingPath('data.0.owner_id');
    }

    public function test_laundry_owner_cannot_create_a_service_price_for_another_laundry(): void
    {
        $owner = $this->userWithRole(UserRole::Laundry);
        $firstLaundry = LaundryFactory::new()->create(['owner_id' => $owner->id]);
        $secondLaundry = LaundryFactory::new()->create(['owner_id' => $owner->id]);
        $service = ServiceFactory::new()->create(['laundry_id' => $firstLaundry->id, 'unit' => 'kg']);

        $response = $this->actingAs($owner)->postJson("/api/v1/laundry/services/{$service->id}/prices", [
            'laundry_id' => $secondLaundry->id,
            'garment_type_id' => null,
            'price' => '12.50',
        ]);

        $response->assertUnprocessable();
        $this->assertDatabaseCount('service_prices', 0);
    }

    public function test_customer_cannot_update_a_laundry_service(): void
    {
        $laundry = LaundryFactory::new()->create();
        $service = ServiceFactory::new()->create(['laundry_id' => $laundry->id]);
        $customer = $this->userWithRole(UserRole::Customer);

        $response = $this->actingAs($customer)->patchJson("/api/v1/laundry/services/{$service->id}", ['name_en' => 'Changed']);

        $response->assertForbidden();
        $this->assertDatabaseHas('services', ['id' => $service->id, 'name_en' => $service->name_en]);
    }

    public function test_laundry_staff_without_staff_manage_cannot_change_staff_permissions(): void
    {
        $owner = $this->userWithRole(UserRole::Laundry);
        $laundry = LaundryFactory::new()->create(['owner_id' => $owner->id]);
        $staffUser = $this->userWithRole(UserRole::Laundry);
        $staff = LaundryStaff::factory()->create([
            'laundry_id' => $laundry->id,
            'user_id' => $staffUser->id,
            'permissions' => ['services.manage'],
        ]);

        $response = $this->actingAs($staffUser)->patchJson("/api/v1/laundry/staff/{$staff->id}", [
            'permissions' => null,
        ]);

        $response->assertForbidden();
        $this->assertDatabaseHas('laundry_staff', [
            'id' => $staff->id,
            'permissions' => json_encode(['services.manage']),
        ]);
    }

    public function test_admin_zone_management_requires_zones_manage_permission(): void
    {
        $customer = $this->userWithRole(UserRole::Customer);

        $this->actingAs($customer)->getJson('/api/v1/admin/zones')->assertForbidden();
    }

    public function test_duplicate_null_garment_type_prices_are_rejected_for_kg_services(): void
    {
        $owner = $this->userWithRole(UserRole::Laundry);
        $laundry = LaundryFactory::new()->create(['owner_id' => $owner->id]);
        $service = ServiceFactory::new()->create(['laundry_id' => $laundry->id, 'unit' => 'kg']);
        $this->actingAs($owner)->postJson("/api/v1/laundry/services/{$service->id}/prices", [
            'laundry_id' => $laundry->id,
            'garment_type_id' => null,
            'price' => '12.50',
        ])->assertCreated();

        $response = $this->postJson("/api/v1/laundry/services/{$service->id}/prices", [
            'laundry_id' => $laundry->id,
            'garment_type_id' => null,
            'price' => '15.00',
        ]);

        $response->assertUnprocessable();
        $this->assertDatabaseCount('service_prices', 1);
    }

    public function test_approval_requires_permission_and_records_the_approved_event(): void
    {
        $laundry = LaundryFactory::new()->create(['status' => 'pending']);
        $user = $this->userWithPermission(UserRole::Admin, 'laundries.approve');
        Event::fake([LaundryApproved::class]);

        $response = $this->actingAs($user)->patchJson("/api/v1/admin/laundries/{$laundry->id}/approve");

        $response->assertOk()->assertJsonPath('data.status', 'approved');
        $this->assertDatabaseHas('laundries', ['id' => $laundry->id, 'status' => 'approved']);
        $this->assertDatabaseHas('audit_logs', ['subject_type' => 'laundry', 'subject_id' => $laundry->id, 'action' => 'laundry.approved']);
        Event::assertDispatched(LaundryApproved::class, fn (LaundryApproved $event): bool => $event->laundryId === $laundry->id);
    }

    public function test_laundry_owner_onboards_with_pending_status_and_unique_slug(): void
    {
        $owner = $this->userWithRole(UserRole::Laundry);

        $this->actingAs($owner)
            ->postJson('/api/v1/laundry/onboard', [
                'name_ar' => 'مغسلة النور',
                'name_en' => 'Al Noor Laundry',
                'phone' => '0500000000',
                'address_line' => 'Prince Sultan Rd',
                'lat' => '27.5000000',
                'lng' => '41.5000000',
            ])
            ->assertCreated()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.is_open', false)
            ->assertJsonPath('data.slug', 'al-noor-laundry');

        $this->assertDatabaseHas('laundries', [
            'owner_id' => $owner->id, 'name_en' => 'Al Noor Laundry', 'status' => 'pending',
        ]);

        // Second onboard for the same owner is rejected.
        $this->actingAs($owner)
            ->postJson('/api/v1/laundry/onboard', [
                'name_ar' => 'مغسلة تانية', 'name_en' => 'Second Laundry',
                'address_line' => 'Road', 'lat' => '27.5', 'lng' => '41.5',
            ])
            ->assertConflict();

        // Customers cannot onboard a laundry.
        $customer = $this->userWithRole(UserRole::Customer);
        $this->actingAs($customer)
            ->postJson('/api/v1/laundry/onboard', [
                'name_ar' => 'x', 'name_en' => 'x', 'address_line' => 'x', 'lat' => 1, 'lng' => 1,
            ])
            ->assertForbidden();
    }

    public function test_suspending_laundry_hides_it_and_freezes_owner_and_staff(): void
    {
        $admin = $this->userWithPermission(UserRole::Admin, 'laundries.manage');
        $owner = $this->userWithRole(UserRole::Laundry);
        $staffUser = $this->userWithRole(UserRole::Laundry);
        $laundry = LaundryFactory::new()->create(['owner_id' => $owner->id, 'status' => 'approved', 'is_open' => true]);
        LaundryStaff::factory()->create(['laundry_id' => $laundry->id, 'user_id' => $staffUser->id]);

        $this->actingAs($admin)
            ->patchJson("/api/v1/admin/laundries/{$laundry->id}/suspend", ['reason' => 'complaints'])
            ->assertOk()
            ->assertJsonPath('data.status', 'suspended')
            ->assertJsonPath('data.is_open', false);

        $laundry->refresh();
        $this->assertSame('suspended', $laundry->status);
        $this->assertSame('suspended', $owner->fresh()->status);
        $this->assertSame('suspended', $staffUser->fresh()->status);
        $this->assertDatabaseHas('audit_logs', ['action' => 'laundry.suspended', 'subject_id' => $laundry->id]);

        // Suspended laundries disappear from the customer browse.
        $this->getJson('/api/v1/customer/laundries')->assertOk()->assertJsonCount(0, 'data');

        $this->actingAs($admin)
            ->patchJson("/api/v1/admin/laundries/{$laundry->id}/reactivate")
            ->assertOk()
            ->assertJsonPath('data.status', 'approved');

        $this->assertSame('approved', $laundry->fresh()->status);
        $this->assertSame('active', $owner->fresh()->status);
        $this->assertSame('active', $staffUser->fresh()->status);
    }

    public function test_admin_can_force_laundry_open_or_closed_without_freezing_accounts(): void
    {
        $admin = $this->userWithPermission(UserRole::Admin, 'laundries.manage');
        $owner = $this->userWithRole(UserRole::Laundry);
        $laundry = LaundryFactory::new()->create(['owner_id' => $owner->id, 'status' => 'approved', 'is_open' => true]);

        $this->actingAs($admin)
            ->patchJson("/api/v1/admin/laundries/{$laundry->id}/open", ['is_open' => false])
            ->assertUnprocessable();

        $this->actingAs($admin)
            ->patchJson("/api/v1/admin/laundries/{$laundry->id}/open", ['is_open' => false, 'reason' => 'Health inspection'])
            ->assertOk()
            ->assertJsonPath('data.is_open', false);

        $this->assertFalse($laundry->fresh()->is_open);
        $this->assertSame('approved', $laundry->fresh()->status);
        $this->assertSame('active', $owner->fresh()->status);
        $this->assertDatabaseHas('audit_logs', ['action' => 'laundry.open_changed', 'subject_id' => $laundry->id]);

        $this->actingAs($admin)
            ->patchJson("/api/v1/admin/laundries/{$laundry->id}/open", ['is_open' => true, 'reason' => 'Inspection passed'])
            ->assertOk()
            ->assertJsonPath('data.is_open', true);
    }

    public function test_suspend_requires_approved_status(): void
    {
        $admin = $this->userWithPermission(UserRole::Admin, 'laundries.manage');
        $laundry = LaundryFactory::new()->create(['status' => 'pending']);

        $this->actingAs($admin)
            ->patchJson("/api/v1/admin/laundries/{$laundry->id}/suspend", ['reason' => 'complaints'])
            ->assertConflict();
    }

    public function test_admin_can_crud_categories_and_garment_types(): void
    {
        $admin = $this->userWithPermission(UserRole::Admin, 'content.manage');

        // Categories.
        $this->actingAs($admin)->postJson('/api/v1/admin/catalog/categories', [
            'name_ar' => 'ملابس',
        ])->assertUnprocessable();

        $created = $this->actingAs($admin)->postJson('/api/v1/admin/catalog/categories', [
            'name_ar' => 'ملابس', 'name_en' => 'Clothes', 'sort_order' => 1,
        ])->assertCreated()->assertJsonPath('data.name_en', 'Clothes');
        $categoryId = $created->json('data.id');
        $this->assertDatabaseHas('audit_logs', ['action' => 'catalog.category_created']);

        $this->actingAs($admin)->patchJson("/api/v1/admin/catalog/categories/{$categoryId}", [
            'is_active' => false,
        ])->assertOk()->assertJsonPath('data.is_active', false);

        // Public endpoint hides inactive categories.
        $this->getJson('/api/v1/customer/categories')->assertOk()->assertJsonCount(0, 'data');

        // Garment types.
        $gt = $this->actingAs($admin)->postJson('/api/v1/admin/catalog/garment-types', [
            'name_ar' => 'قميص', 'name_en' => 'Shirt',
        ])->assertCreated();
        $this->assertDatabaseHas('garment_types', ['name_en' => 'Shirt']);

        $this->getJson('/api/v1/customer/garment-types')->assertOk()->assertJsonCount(1, 'data');

        // Delete is blocked when the term is referenced.
        $garment = GarmentType::where('name_en', 'Shirt')->firstOrFail();
        ServicePrice::factory()->create(['garment_type_id' => $garment->id]);
        $this->actingAs($admin)->deleteJson("/api/v1/admin/catalog/garment-types/{$garment->id}")
            ->assertUnprocessable();
    }

    public function test_catalog_crud_requires_content_manage_permission(): void
    {
        $customer = $this->userWithRole(UserRole::Customer);

        $this->actingAs($customer)->getJson('/api/v1/admin/catalog/categories')->assertForbidden();
        $this->actingAs($customer)->postJson('/api/v1/admin/catalog/categories', ['name_ar' => 'x', 'name_en' => 'x'])
            ->assertForbidden();
    }

    private function userWithRole(UserRole $role): User
    {
        $user = User::factory()->create();
        $user->assignRole(Role::findOrCreate($role->value, 'web'));

        return $user;
    }

    private function userWithPermission(UserRole $role, string $permission): User
    {
        $user = $this->userWithRole($role);
        $spatiePermission = Permission::findOrCreate($permission, 'web');
        $user->givePermissionTo($spatiePermission);

        return $user;
    }

    public function test_reactivating_laundry_does_not_unban_a_fraud_suspended_owner(): void
    {
        $admin = $this->userWithPermission(UserRole::Admin, 'laundries.manage');
        $owner = $this->userWithRole(UserRole::Laundry);
        // Owner was banned for fraud BEFORE the laundry was suspended.
        $owner->update(['status' => 'suspended']);
        $staffUser = $this->userWithRole(UserRole::Laundry);
        $laundry = LaundryFactory::new()->create(['owner_id' => $owner->id, 'status' => 'approved', 'is_open' => true]);
        LaundryStaff::factory()->create(['laundry_id' => $laundry->id, 'user_id' => $staffUser->id]);

        $this->actingAs($admin)
            ->patchJson("/api/v1/admin/laundries/{$laundry->id}/suspend", ['reason' => 'complaints'])
            ->assertOk();

        // Reactivate � the fraud ban must survive.
        $this->actingAs($admin)
            ->patchJson("/api/v1/admin/laundries/{$laundry->id}/reactivate")
            ->assertOk();

        $this->assertSame('suspended', $owner->fresh()->status);
        $this->assertNull($owner->fresh()->suspended_laundry_id);
        $this->assertSame('active', $staffUser->fresh()->status);
    }
}
