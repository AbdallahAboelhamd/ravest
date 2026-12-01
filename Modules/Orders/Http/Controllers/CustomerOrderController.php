<?php

namespace Modules\Orders\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Modules\Orders\Http\Requests\StoreOrderRequest;
use Modules\Orders\Http\Resources\OrderResource;
use Modules\Orders\Services\OrderCreationService;

class CustomerOrderController
{
    public function store(StoreOrderRequest $request, OrderCreationService $orders): JsonResponse
    {
        $result = $orders->create((int) $request->user()->id, (string) $request->idempotencyKey(), $request->validated());

        return response()->json([
            'data' => (new OrderResource($result['order']))->resolve(),
            'payment' => [
                'payment_id' => $result['payment']->paymentId ?: null,
                'checkout_url' => $result['payment']->checkoutUrl ?: null,
            ],
        ], 201)->header('Idempotency-Key', (string) $request->idempotencyKey());
    }
}
