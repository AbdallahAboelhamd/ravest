<?php

namespace Tests\Feature\Catalog;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Catalog\Database\Factories\FavoriteFactory;
use Modules\Catalog\Database\Factories\LaundryFactory;
use Modules\Catalog\Models\Favorite;
use Tests\TestCase;

class CatalogFavoritesTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_cannot_manage_favorites(): void
    {
        $laundry = LaundryFactory::new()->create(['status' => 'approved']);

        $this->getJson('/api/v1/customer/favorites')->assertUnauthorized();
        $this->postJson('/api/v1/customer/favorites', ['laundry_id' => $laundry->id])->assertUnauthorized();
        $this->deleteJson("/api/v1/customer/favorites/{$laundry->id}")->assertUnauthorized();
    }

    public function test_customer_can_add_list_and_remove_favorite_laundry(): void
    {
        $user = User::factory()->create();
        $laundry = LaundryFactory::new()->create(['status' => 'approved']);
        LaundryFactory::new()->create(['status' => 'approved']); // not favorited

        $this->actingAs($user)->postJson('/api/v1/customer/favorites', ['laundry_id' => $laundry->id])
            ->assertCreated()
            ->assertJsonPath('data.laundry_id', $laundry->id);

        $this->assertDatabaseHas('favorites', ['user_id' => $user->id, 'laundry_id' => $laundry->id]);

        $list = $this->actingAs($user)->getJson('/api/v1/customer/favorites')->assertOk();
        $this->assertCount(1, $list->json('data'));
        $this->assertSame($laundry->id, $list->json('data.0.id'));

        $this->actingAs($user)->deleteJson("/api/v1/customer/favorites/{$laundry->id}")->assertNoContent();
        $this->assertDatabaseMissing('favorites', ['user_id' => $user->id, 'laundry_id' => $laundry->id]);
    }

    public function test_adding_same_laundry_twice_is_idempotent(): void
    {
        $user = User::factory()->create();
        $laundry = LaundryFactory::new()->create(['status' => 'approved']);

        $this->actingAs($user)->postJson('/api/v1/customer/favorites', ['laundry_id' => $laundry->id])->assertCreated();
        $this->actingAs($user)->postJson('/api/v1/customer/favorites', ['laundry_id' => $laundry->id])->assertOk();

        $this->assertSame(1, Favorite::where('user_id', $user->id)->count());
    }

    public function test_cannot_favorite_unapproved_or_missing_laundry(): void
    {
        $user = User::factory()->create();
        $pending = LaundryFactory::new()->create(['status' => 'pending']);

        $this->actingAs($user)->postJson('/api/v1/customer/favorites', ['laundry_id' => $pending->id])
            ->assertUnprocessable();
        $this->actingAs($user)->postJson('/api/v1/customer/favorites', ['laundry_id' => 99999])
            ->assertUnprocessable();
    }

    public function test_favorites_are_per_user(): void
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create();
        $laundry = LaundryFactory::new()->create(['status' => 'approved']);

        FavoriteFactory::new()->create(['user_id' => $userA->id, 'laundry_id' => $laundry->id]);

        $this->actingAs($userB)->getJson('/api/v1/customer/favorites')->assertOk()->assertJsonCount(0, 'data');

        $this->actingAs($userB)->deleteJson("/api/v1/customer/favorites/{$laundry->id}")->assertNoContent();
        $this->assertDatabaseHas('favorites', ['user_id' => $userA->id, 'laundry_id' => $laundry->id]);
    }

    public function test_browse_marks_is_favorite_for_authenticated_user(): void
    {
        $user = User::factory()->create();
        $fav = LaundryFactory::new()->create(['status' => 'approved']);
        $plain = LaundryFactory::new()->create(['status' => 'approved']);
        FavoriteFactory::new()->create(['user_id' => $user->id, 'laundry_id' => $fav->id]);

        $response = $this->actingAs($user)->getJson('/api/v1/customer/laundries')->assertOk();

        $byId = collect($response->json('data'))->keyBy('id');
        $this->assertTrue($byId[$fav->id]['is_favorite']);
        $this->assertFalse($byId[$plain->id]['is_favorite']);
    }

    public function test_guest_browse_has_no_is_favorite(): void
    {
        LaundryFactory::new()->create(['status' => 'approved']);

        $response = $this->getJson('/api/v1/customer/laundries')->assertOk();

        $this->assertArrayNotHasKey('is_favorite', $response->json('data.0'));
    }
}
