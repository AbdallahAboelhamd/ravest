<?php

namespace App\Support;

/**
 * Distance provider: Google Maps first, haversine fallback.
 * Google integration is a stub until API key is configured — always
 * records `distance_source` honestly.
 */
class DistanceProvider
{
    public function distance(LatLng $from, LatLng $to): DistanceResult
    {
        $google = $this->googleDistance($from, $to);
        if ($google !== null) {
            return new DistanceResult($google, 'google');
        }

        return new DistanceResult($this->haversineKm($from, $to), 'haversine_fallback');
    }

    private function googleDistance(LatLng $from, LatLng $to): ?string
    {
        $key = config('services.google.maps_key');
        if (! $key) {
            return null;
        }

        // TODO: call Google Distance Matrix API when key is configured.
        return null;
    }

    private function haversineKm(LatLng $from, LatLng $to): string
    {
        $earthRadiusKm = '6371.0';
        $lat1 = deg2rad((float) $from->lat);
        $lat2 = deg2rad((float) $to->lat);
        $dLat = $lat2 - $lat1;
        $dLng = deg2rad((float) $to->lng - (float) $from->lng);

        $a = sin($dLat / 2) ** 2 + cos($lat1) * cos($lat2) * sin($dLng / 2) ** 2;
        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));

        return bcadd(bcmul((string) ($earthRadiusKm * $c), '1', 6), '0', 2);
    }
}
