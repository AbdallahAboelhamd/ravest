<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Catalog\Database\Seeders\CategoriesSeeder;
use Modules\Catalog\Database\Seeders\GarmentTypesSeeder;
use Modules\Catalog\Database\Seeders\ServiceZonesSeeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            RolesAndPermissionsSeeder::class,
            SettingsSeeder::class,
            CategoriesSeeder::class,
            GarmentTypesSeeder::class,
            ServiceZonesSeeder::class,
            ContentSeeder::class,
        ]);
    }
}
