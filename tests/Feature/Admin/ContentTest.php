<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Admin\Database\Factories\FaqFactory;
use Modules\Admin\Database\Factories\PolicyFactory;
use Modules\Admin\Models\PolicyAcceptance;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ContentTest extends TestCase
{
    use RefreshDatabase;

    public function test_faqs_endpoint_lists_only_active_faqs_without_auth(): void
    {
        FaqFactory::new()->create(['question_en' => 'Active question', 'is_active' => true]);
        FaqFactory::new()->create(['question_en' => 'Hidden question', 'is_active' => false]);

        $this->getJson('/api/v1/faqs')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.question_en', 'Active question');
    }

    public function test_policies_endpoint_returns_only_current_versions(): void
    {
        PolicyFactory::new()->slug('terms')->create(['version' => '1']);
        PolicyFactory::new()->slug('terms')->superseded()->create(['version' => '0']);
        PolicyFactory::new()->slug('privacy')->create(['version' => '4']);

        $this->getJson('/api/v1/policies')
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $this->getJson('/api/v1/policies/terms')
            ->assertOk()
            ->assertJsonPath('data.version', '1');
    }

    public function test_policies_filter_by_audience_for_the_signed_in_role(): void
    {
        PolicyFactory::new()->slug('terms')->create();
        PolicyFactory::new()->slug('driver_earnings')->create(['audience' => 'driver']);
        Role::findOrCreate('customer', 'web');
        Role::findOrCreate('driver', 'web');
        $customer = User::factory()->create();
        $customer->assignRole('customer');
        $driver = User::factory()->create();
        $driver->assignRole('driver');

        // Guests only see 'all' policies.
        $this->getJson('/api/v1/policies')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.slug', 'terms');

        // Customers still only see 'all'.
        $this->actingAs($customer)->getJson('/api/v1/policies')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        // Drivers additionally see driver-targeted policies.
        $this->actingAs($driver)->getJson('/api/v1/policies')
            ->assertOk()
            ->assertJsonCount(2, 'data');
    }

    public function test_accepting_a_policy_records_the_acceptance(): void
    {
        $user = User::factory()->create();
        PolicyFactory::new()->slug('terms')->create(['version' => '2']);

        $this->actingAs($user)
            ->postJson('/api/v1/policies/terms/accept')
            ->assertOk();

        $this->assertSame(1, PolicyAcceptance::where('user_id', $user->id)->count());
    }

    public function test_accepting_a_policy_twice_is_idempotent(): void
    {
        $user = User::factory()->create();
        PolicyFactory::new()->slug('terms')->create(['version' => '2']);

        $this->actingAs($user)->postJson('/api/v1/policies/terms/accept')->assertOk();
        $this->actingAs($user)->postJson('/api/v1/policies/terms/accept')->assertOk();

        $this->assertSame(1, PolicyAcceptance::where('user_id', $user->id)->count(), 'UNIQUE (user_id, policy_id)');
    }

    public function test_accepting_a_policy_requires_authentication(): void
    {
        PolicyFactory::new()->slug('terms')->create(['version' => '2']);

        $this->postJson('/api/v1/policies/terms/accept')->assertUnauthorized();
        $this->assertSame(0, PolicyAcceptance::count());
    }
}
