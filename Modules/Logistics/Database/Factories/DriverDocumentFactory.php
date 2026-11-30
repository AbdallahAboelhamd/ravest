<?php

namespace Modules\Logistics\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Logistics\Enums\DriverDocumentType;
use Modules\Logistics\Models\Driver;
use Modules\Logistics\Models\DriverDocument;

/** @extends Factory<DriverDocument> */
class DriverDocumentFactory extends Factory
{
    protected $model = DriverDocument::class;

    public function definition(): array
    {
        return [
            'driver_id' => Driver::factory(),
            'type' => DriverDocumentType::License,
            'file_path' => 'driver-documents/'.fake()->uuid().'.pdf',
            'status' => 'pending',
            'is_current' => 1,
        ];
    }
}
