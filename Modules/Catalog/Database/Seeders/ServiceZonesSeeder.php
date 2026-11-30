<?php

namespace Modules\Catalog\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Catalog\Models\ServiceZone;

class ServiceZonesSeeder extends Seeder
{
    public function run(): void
    {
        $zones = [
            ['district' => 'حي النقرة', 'center_lat' => '27.5114000', 'center_lng' => '41.7163000'],
            ['district' => 'حي المحطة', 'center_lat' => '27.5320000', 'center_lng' => '41.7032000'],
            ['district' => 'حي السمراء', 'center_lat' => '27.5427000', 'center_lng' => '41.7350000'],
            ['district' => 'حي خضير', 'center_lat' => '27.4945000', 'center_lng' => '41.7044000'],
        ];

        foreach ($zones as $zone) {
            ServiceZone::query()->updateOrCreate(
                ['city' => 'حائل', 'district' => $zone['district']],
                [
                    ...$zone,
                    'radius_km' => '3.00',
                    'pickup_fee' => '5.00',
                    'delivery_fee' => '5.00',
                    'is_active' => true,
                ],
            );
        }
    }
}
