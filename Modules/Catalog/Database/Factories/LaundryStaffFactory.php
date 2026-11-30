<?php

namespace Modules\Catalog\Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Catalog\Models\Laundry;
use Modules\Catalog\Models\LaundryStaff;

/** @extends Factory<LaundryStaff> */
class LaundryStaffFactory extends Factory
{
    protected $model = LaundryStaff::class;

    public function definition(): array
    {
        return [
            'laundry_id' => Laundry::factory(),
            'user_id' => User::factory(),
            'role' => 'staff',
            'permissions' => null,
        ];
    }
}
