<?php

namespace Database\Seeders;

use App\Models\Setting;
use App\Support\SettingsRegistry;
use Illuminate\Database\Seeder;

class SettingsSeeder extends Seeder
{
    /**
     * Default settings per docs/module-contracts.md + docs/conventions.md.
     * Each owning module may add its own keys via its own seeder/provider.
     */
    public function run(): void
    {
        $defaults = [
            // platform fee (cash model — set by super admin)
            'platform.fee' => ['value' => 3, 'type' => 'number', 'unit' => 'SAR', 'group' => 'payment', 'min' => 0, 'max' => 1000, 'is_public' => true],
            // driver trip fee (cash paid by laundry to driver per leg)
            'driver.trip_fee' => ['value' => 5, 'type' => 'number', 'unit' => 'SAR', 'group' => 'driver', 'min' => 0, 'max' => 500, 'is_public' => false],
            // commission (suspended under cash model — kept for future % model)
            'commission.default' => ['value' => 15, 'type' => 'percent', 'unit' => 'percent', 'group' => 'commission', 'is_public' => false],
            // driver
            'driver.rate_per_kg' => ['value' => 2.0, 'type' => 'number', 'unit' => 'SAR', 'group' => 'driver', 'min' => 0, 'max' => 100, 'is_public' => false],
            'driver.rate_per_km' => ['value' => 1.5, 'type' => 'number', 'unit' => 'SAR', 'group' => 'driver', 'min' => 0, 'max' => 100, 'is_public' => false],
            'driver.cancel_compensation' => ['value' => 0, 'type' => 'number', 'unit' => 'SAR', 'group' => 'driver', 'min' => 0, 'max' => 1000, 'is_public' => false],
            'driver.offer_expiry_minutes' => ['value' => 2, 'type' => 'number', 'unit' => 'minutes', 'group' => 'driver', 'min' => 1, 'max' => 60, 'is_public' => false],
            // payout
            'payout.min_amount' => ['value' => 50, 'type' => 'number', 'unit' => 'SAR', 'group' => 'payment', 'min' => 0, 'max' => 100000, 'is_public' => false],
            'payout.hold_hours' => ['value' => 0, 'type' => 'number', 'unit' => 'hours', 'group' => 'payment', 'min' => 0, 'max' => 720, 'is_public' => false],
            // loyalty
            'points.per_sar' => ['value' => 100, 'type' => 'number', 'unit' => 'points', 'group' => 'general', 'min' => 1, 'max' => 10000, 'is_public' => false],
            'referral.points_per_use' => ['value' => 500, 'type' => 'number', 'unit' => 'points', 'group' => 'general', 'min' => 0, 'max' => 100000, 'is_public' => false],
            // timeouts
            'offer.expiry_minutes' => ['value' => 30, 'type' => 'number', 'unit' => 'minutes', 'group' => 'general', 'min' => 1, 'max' => 1440, 'is_public' => false],
            'laundry.accept_timeout_minutes' => ['value' => 15, 'type' => 'number', 'unit' => 'minutes', 'group' => 'general', 'min' => 1, 'max' => 1440, 'is_public' => false],
            'payment.pending_expiry_minutes' => ['value' => 15, 'type' => 'number', 'unit' => 'minutes', 'group' => 'payment', 'min' => 1, 'max' => 1440, 'is_public' => false],
            'price_adjustment.auto_approve_threshold_percent' => ['value' => 10, 'type' => 'percent', 'unit' => 'percent', 'group' => 'general', 'min' => 0, 'max' => 100, 'is_public' => false],
            // vat
            'vat.inclusive' => ['value' => true, 'type' => 'boolean', 'group' => 'payment', 'is_public' => true],
            'vat.rate' => ['value' => 15, 'type' => 'percent', 'unit' => 'percent', 'group' => 'payment', 'min' => 0, 'max' => 100, 'is_public' => true],
            // otp
            'otp.length' => ['value' => 6, 'type' => 'number', 'group' => 'general', 'min' => 4, 'max' => 8, 'is_public' => false],
            'otp.ttl_minutes' => ['value' => 10, 'type' => 'number', 'unit' => 'minutes', 'group' => 'general', 'min' => 1, 'max' => 60, 'is_public' => false],
            'otp.max_attempts' => ['value' => 5, 'type' => 'number', 'group' => 'general', 'min' => 1, 'max' => 20, 'is_public' => false],
            // app
            'app.min_version' => ['value' => ['ios' => '1.0.0', 'android' => '1.0.0'], 'type' => 'json', 'group' => 'general', 'is_public' => true],
            'app.maintenance_mode' => ['value' => false, 'type' => 'boolean', 'group' => 'general', 'is_public' => true],
            'support.hours' => ['value' => '09:00-21:00', 'type' => 'string', 'group' => 'support', 'is_public' => true],
        ];

        foreach ($defaults as $key => $def) {
            SettingsRegistry::register([$key => $def], $def['group']);
            Setting::updateOrCreate(
                ['key' => $key],
                [
                    'value' => $def['value'],
                    'type' => $def['type'],
                    'group' => $def['group'],
                    'unit' => $def['unit'] ?? null,
                    'is_public' => $def['is_public'] ?? false,
                    'description' => $def['description'] ?? null,
                ]
            );
        }
    }
}
