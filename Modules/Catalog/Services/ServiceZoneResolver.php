<?php

namespace Modules\Catalog\Services;

use App\Contracts\ZoneResolver;
use Modules\Catalog\Models\ServiceZone;

class ServiceZoneResolver implements ZoneResolver
{
    public function resolve(string $lat, string $lng): ?int
    {
        $closestId = null;
        $closestDistance = null;
        foreach (ServiceZone::query()->where('is_active', true)->get() as $zone) {
            $distance = $this->distanceKm((float) $lat, (float) $lng, (float) $zone->center_lat, (float) $zone->center_lng);
            if ($distance <= (float) $zone->radius_km && ($closestDistance === null || $distance < $closestDistance)) {
                $closestId = $zone->id;
                $closestDistance = $distance;
            }
        }

        return $closestId;
    }

    private function distanceKm(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $latitudeDelta = deg2rad($lat2 - $lat1);
        $longitudeDelta = deg2rad($lng2 - $lng1);
        $a = sin($latitudeDelta / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($longitudeDelta / 2) ** 2;

        return 6371 * 2 * asin(sqrt($a));
    }
}
