<?php

namespace App\Support;

final readonly class LatLng
{
    public function __construct(
        public string $lat,
        public string $lng,
    ) {}
}
