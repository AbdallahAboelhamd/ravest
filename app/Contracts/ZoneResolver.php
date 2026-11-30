<?php

namespace App\Contracts;

interface ZoneResolver
{
    /** Nearest zone center within radius. Called when saving an address (Identity);
     *  result is stored in addresses.service_zone_id. */
    public function resolve(string $lat, string $lng): ?int;
}
