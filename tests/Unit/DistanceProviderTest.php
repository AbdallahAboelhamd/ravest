<?php

namespace Tests\Unit;

use App\Support\DistanceProvider;
use App\Support\LatLng;
use Tests\TestCase;

class DistanceProviderTest extends TestCase
{
    public function test_falls_back_to_haversine_without_google_key(): void
    {
        config(['services.google.maps_key' => null]);

        // Hail city center → Hail University area, ~3-4 km apart.
        $result = (new DistanceProvider)->distance(
            new LatLng('27.5114', '41.7208'),
            new LatLng('27.4800', '41.7000'),
        );

        $this->assertSame('haversine_fallback', $result->source);
        $this->assertGreaterThan(1.0, (float) $result->km);
        $this->assertLessThan(10.0, (float) $result->km);
    }

    public function test_same_point_is_zero(): void
    {
        config(['services.google.maps_key' => null]);

        $result = (new DistanceProvider)->distance(
            new LatLng('27.5', '41.7'),
            new LatLng('27.5', '41.7'),
        );

        $this->assertSame('0.00', $result->km);
    }

    public function test_known_distance_is_reasonable(): void
    {
        config(['services.google.maps_key' => null]);

        // ~1 degree latitude ≈ 111 km.
        $result = (new DistanceProvider)->distance(
            new LatLng('0.0', '0.0'),
            new LatLng('1.0', '0.0'),
        );

        $km = (float) $result->km;
        $this->assertGreaterThan(110.0, $km);
        $this->assertLessThan(112.0, $km);
    }
}
