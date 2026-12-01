<?php

namespace Tests\Support;

use App\Contracts\GatewayCharge;
use App\Support\Fakes\FakeGateway;
use Illuminate\Http\Request;

/**
 * Gateway test double that always fails signature verification — used to
 * prove the webhook endpoint rejects unverified callbacks.
 */
class NonVerifyingGateway extends FakeGateway
{
    public function name(): string
    {
        return 'nonverifying';
    }

    public function createCharge($request): GatewayCharge
    {
        return parent::createCharge($request);
    }

    public function verifyWebhook(Request $request): bool
    {
        return false;
    }
}
