<?php

namespace App\Support\Fakes;

use App\Contracts\ZoneResolver;

class FakeZoneResolver implements ZoneResolver
{
    use PendingImplementation;

    public function resolve(string $lat, string $lng): ?int
    {
        $this->pending('Agent Codex (Catalog)');
    }
}
