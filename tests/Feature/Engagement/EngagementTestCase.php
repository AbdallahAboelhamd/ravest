<?php

namespace Tests\Feature\Engagement;

use App\Enums\OrderStatus;
use App\Models\User;
use Database\Seeders\SettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Orders\Database\Factories\OrderFactory;
use Modules\Orders\Models\Order;
use Tests\TestCase;

abstract class EngagementTestCase extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(SettingsSeeder::class);
    }

    protected function makeCustomer(array $attrs = []): User
    {
        return User::factory()->create($attrs);
    }

    protected function makeOrder(User $customer, array $attrs = []): Order
    {
        return OrderFactory::new()->create(array_merge([
            'customer_id' => $customer->id,
        ], $attrs));
    }

    protected function deliverOrder(Order $order): Order
    {
        $order->status = OrderStatus::Delivered;
        $order->completed_at = now();
        $order->save();

        return $order;
    }
}
