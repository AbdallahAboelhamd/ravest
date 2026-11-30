<?php

namespace App\Support;

final readonly class DistanceResult
{
    public function __construct(
        public string $km,
        public string $source,
    ) {}
}
