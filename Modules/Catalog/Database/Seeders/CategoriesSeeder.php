<?php

namespace Modules\Catalog\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Catalog\Models\Category;

class CategoriesSeeder extends Seeder
{
    public function run(): void
    {
        $categories = [
            ['name_ar' => 'غسيل وكي', 'name_en' => 'Wash and Iron', 'icon' => 'wash-iron', 'sort_order' => 1],
            ['name_ar' => 'تنظيف جاف', 'name_en' => 'Dry Cleaning', 'icon' => 'dry-clean', 'sort_order' => 2],
            ['name_ar' => 'كي فقط', 'name_en' => 'Ironing', 'icon' => 'iron', 'sort_order' => 3],
            ['name_ar' => 'عناية خاصة', 'name_en' => 'Special Care', 'icon' => 'special-care', 'sort_order' => 4],
        ];

        foreach ($categories as $category) {
            Category::query()->updateOrCreate(
                ['name_en' => $category['name_en']],
                [...$category, 'is_active' => true],
            );
        }
    }
}
