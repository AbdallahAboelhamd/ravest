<?php

namespace Modules\Catalog\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Catalog\Models\GarmentType;

class GarmentTypesSeeder extends Seeder
{
    public function run(): void
    {
        $garmentTypes = [
            ['name_ar' => 'ثوب', 'name_en' => 'Thobe', 'icon' => 'thobe', 'sort_order' => 1],
            ['name_ar' => 'قميص', 'name_en' => 'Shirt', 'icon' => 'shirt', 'sort_order' => 2],
            ['name_ar' => 'بنطال', 'name_en' => 'Trousers', 'icon' => 'trousers', 'sort_order' => 3],
            ['name_ar' => 'عباءة', 'name_en' => 'Abaya', 'icon' => 'abaya', 'sort_order' => 4],
            ['name_ar' => 'فستان', 'name_en' => 'Dress', 'icon' => 'dress', 'sort_order' => 5],
            ['name_ar' => 'سترة', 'name_en' => 'Jacket', 'icon' => 'jacket', 'sort_order' => 6],
            ['name_ar' => 'بطانية', 'name_en' => 'Blanket', 'icon' => 'blanket', 'sort_order' => 7],
        ];

        foreach ($garmentTypes as $garmentType) {
            GarmentType::query()->updateOrCreate(
                ['name_en' => $garmentType['name_en']],
                [...$garmentType, 'is_active' => true],
            );
        }
    }
}
