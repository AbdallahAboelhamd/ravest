<?php

namespace App\Contracts;

use App\Support\Money;
use Illuminate\Http\Request;

interface PaymentGateway
{
    public function name(): string;

    public function createCharge(ChargeRequest $request): GatewayCharge;

    public function refund(string $gatewayRef, Money $amount): GatewayRefund;

    public function verifyWebhook(Request $request): bool;

    public function parseWebhook(Request $request): GatewayEvent;
}
