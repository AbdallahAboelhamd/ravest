<?php

namespace Tests\Feature\Catalog;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Catalog\Database\Factories\LaundryFactory;
use Modules\Catalog\Models\LaundryStaff;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class LaundryStaffApiTest extends TestCase
{
    use RefreshDatabase;

    private function userWithRole(UserRole $role): User
    {
        $user = User::factory()->create();
        $user->assignRole(Role::findOrCreate($role->value, 'web'));

        return $user;
    }

    public function test_owner_can_list_add_update_remove_staff(): void
    {
        $owner = $this->userWithRole(UserRole::Laundry);
        $member = $this->userWithRole(UserRole::Laundry);
        $laundry = LaundryFactory::new()->create(['owner_id' => $owner->id]);

        // index — empty
        $this->actingAs($owner)->getJson('/api/v1/laundry/staff?laundry_id='.$laundry->id)
            ->assertOk()->assertJsonCount(0, 'data');

        // store
        $id = $this->actingAs($owner)->postJson('/api/v1/laundry/staff', [
            'laundry_id' => $laundry->id, 'user_id' => $member->id,
            'role' => 'staff', 'permissions' => ['services.manage'],
        ])->assertCreated()->json('data.id');

        $this->assertDatabaseHas('laundry_staff', ['id' => $id, 'user_id' => $member->id]);

        // index now lists it
        $this->actingAs($owner)->getJson('/api/v1/laundry/staff?laundry_id='.$laundry->id)
            ->assertOk()->assertJsonCount(1, 'data');

        // update
        $this->actingAs($owner)->patchJson("/api/v1/laundry/staff/{$id}", [
            'role' => 'manager', 'permissions' => ['staff.manage'],
        ])->assertOk()->assertJsonPath('data.role', 'manager');

        // destroy
        $this->actingAs($owner)->deleteJson("/api/v1/laundry/staff/{$id}")->assertNoContent();
        $this->assertSoftDeleted('laundry_staff', ['id' => $id]);
    }

    public function test_store_rejects_non_laundry_user(): void
    {
        $owner = $this->userWithRole(UserRole::Laundry);
        $customer = $this->userWithRole(UserRole::Customer);
        $laundry = LaundryFactory::new()->create(['owner_id' => $owner->id]);

        $this->actingAs($owner)->postJson('/api/v1/laundry/staff', [
            'laundry_id' => $laundry->id, 'user_id' => $customer->id,
        ])->assertUnprocessable();
    }

    public function test_store_rejects_duplicate_staff(): void
    {
        $owner = $this->userWithRole(UserRole::Laundry);
        $member = $this->userWithRole(UserRole::Laundry);
        $laundry = LaundryFactory::new()->create(['owner_id' => $owner->id]);

        $payload = ['laundry_id' => $laundry->id, 'user_id' => $member->id];
        $this->actingAs($owner)->postJson('/api/v1/laundry/staff', $payload)->assertCreated();
        $this->actingAs($owner)->postJson('/api/v1/laundry/staff', $payload)->assertUnprocessable();
    }

    public function test_cross_tenant_is_forbidden(): void
    {
        $owner = $this->userWithRole(UserRole::Laundry);
        $other = $this->userWithRole(UserRole::Laundry);
        $member = $this->userWithRole(UserRole::Laundry);
        $laundry = LaundryFactory::new()->create(['owner_id' => $other->id]);

        $this->actingAs($owner)->getJson('/api/v1/laundry/staff?laundry_id='.$laundry->id)
            ->assertForbidden();
        $this->actingAs($owner)->postJson('/api/v1/laundry/staff', [
            'laundry_id' => $laundry->id, 'user_id' => $member->id,
        ])->assertForbidden();
    }

    public function test_staff_without_staff_manage_cannot_manage(): void
    {
        $owner = $this->userWithRole(UserRole::Laundry);
        $staffUser = $this->userWithRole(UserRole::Laundry);
        $laundry = LaundryFactory::new()->create(['owner_id' => $owner->id]);
        LaundryStaff::query()->create([
            'laundry_id' => $laundry->id, 'user_id' => $staffUser->id,
            'permissions' => ['services.manage'],
        ]);

        $this->actingAs($staffUser)->postJson('/api/v1/laundry/staff', [
            'laundry_id' => $laundry->id, 'user_id' => $staffUser->id,
        ])->assertForbidden();
    }

    public function test_staff_cannot_edit_their_own_permissions(): void
    {
        $owner = $this->userWithRole(UserRole::Laundry);
        $member = $this->userWithRole(UserRole::Laundry);
        $laundry = LaundryFactory::new()->create(['owner_id' => $owner->id]);

        $id = $this->actingAs($owner)->postJson('/api/v1/laundry/staff', [
            'laundry_id' => $laundry->id, 'user_id' => $member->id,
            'role' => 'staff', 'permissions' => ['staff.manage'],
        ])->assertCreated()->json('data.id');

        $this->actingAs($member)->patchJson("/api/v1/laundry/staff/{$id}", [
            'permissions' => null,
        ])->assertForbidden();

        $this->assertDatabaseHas('laundry_staff', ['id' => $id, 'permissions' => json_encode(['staff.manage'])]);
    }

    public function test_staff_cannot_grant_permissions_they_do_not_hold(): void
    {
        $owner = $this->userWithRole(UserRole::Laundry);
        $member = $this->userWithRole(UserRole::Laundry);
        $newStaff = $this->userWithRole(UserRole::Laundry);
        $laundry = LaundryFactory::new()->create(['owner_id' => $owner->id]);

        // Member can manage staff but only holds staff.manage.
        $this->actingAs($owner)->postJson('/api/v1/laundry/staff', [
            'laundry_id' => $laundry->id, 'user_id' => $member->id,
            'role' => 'staff', 'permissions' => ['staff.manage'],
        ])->assertCreated();

        // Granting orders.manage (which member lacks) is rejected.
        $this->actingAs($member)->postJson('/api/v1/laundry/staff', [
            'laundry_id' => $laundry->id, 'user_id' => $newStaff->id,
            'role' => 'staff', 'permissions' => ['orders.manage'],
        ])->assertUnprocessable();

        // Granting staff.manage (which member holds) is allowed.
        $this->actingAs($member)->postJson('/api/v1/laundry/staff', [
            'laundry_id' => $laundry->id, 'user_id' => $newStaff->id,
            'role' => 'staff', 'permissions' => ['staff.manage'],
        ])->assertCreated();
    }

    public function test_omitting_permissions_field_is_treated_as_null_and_requires_full_perms(): void
    {
        $owner = $this->userWithRole(UserRole::Laundry);
        $member = $this->userWithRole(UserRole::Laundry);
        $newStaff = $this->userWithRole(UserRole::Laundry);
        $laundry = LaundryFactory::new()->create(['owner_id' => $owner->id]);

        // Member has staff.manage only.
        $this->actingAs($owner)->postJson('/api/v1/laundry/staff', [
            'laundry_id' => $laundry->id, 'user_id' => $member->id,
            'role' => 'staff', 'permissions' => ['staff.manage'],
        ])->assertCreated();

        // Sending a request WITHOUT the permissions field -> treated as null (= all).
        // Member (who lacks orders.manage) must be rejected.
        $this->actingAs($member)->postJson('/api/v1/laundry/staff', [
            'laundry_id' => $laundry->id, 'user_id' => $newStaff->id,
            'role' => 'staff',
        ])->assertUnprocessable();

        // Owner (who has full perms) is allowed to omit.
        $this->actingAs($owner)->postJson('/api/v1/laundry/staff', [
            'laundry_id' => $laundry->id, 'user_id' => $newStaff->id,
            'role' => 'staff',
        ])->assertCreated();

        $this->assertNull(LaundryStaff::where('user_id', $newStaff->id)->first()->permissions);
    }

    public function test_update_without_permissions_does_not_change_value(): void
    {
        $owner = $this->userWithRole(UserRole::Laundry);
        $member = $this->userWithRole(UserRole::Laundry);
        $laundry = LaundryFactory::new()->create(['owner_id' => $owner->id]);

        $id = $this->actingAs($owner)->postJson('/api/v1/laundry/staff', [
            'laundry_id' => $laundry->id, 'user_id' => $member->id,
            'role' => 'staff', 'permissions' => ['staff.manage'],
        ])->assertCreated()->json('data.id');

        // Update without permissions field -> value stays as-is.
        $this->actingAs($owner)->patchJson("/api/v1/laundry/staff/{$id}", [
            'role' => 'manager',
        ])->assertOk();

        $this->assertSame(['staff.manage'], LaundryStaff::find($id)->permissions);
    }
}
