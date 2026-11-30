<?php

namespace App\Support\Fakes;

use RuntimeException;

/**
 * Phase-0 stub implementations for module-owned contracts.
 * Each throws until the owning module (Codex/Mistral) binds the real
 * implementation in its own ServiceProvider.
 */
trait PendingImplementation
{
    private function pending(string $owner): never
    {
        throw new RuntimeException("Contract not implemented yet — owned by {$owner}");
    }
}
