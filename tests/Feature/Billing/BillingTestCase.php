<?php

namespace Tests\Feature\Billing;

use Database\Seeders\SettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Orders\Database\Factories\OrderFactory;
use Modules\Orders\Models\Order;
use Tests\TestCase;

/**
 * Shared setup for Billing feature tests (per-area test files extend this).
 */
abstract class BillingTestCase extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(SettingsSeeder::class);
    }

    protected function makeOrder(array $attrs = []): Order
    {
        return OrderFactory::new()->create($attrs);
    }
}
