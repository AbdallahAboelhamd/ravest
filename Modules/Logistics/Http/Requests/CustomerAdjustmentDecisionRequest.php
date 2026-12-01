<?php

namespace Modules\Logistics\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Modules\LaundryOps\Models\OrderPriceAdjustment;
use Modules\Orders\Models\Order;

class CustomerAdjustmentDecisionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $routeAdjustment = $this->route('adjustment');
        $adjustment = $routeAdjustment instanceof OrderPriceAdjustment ? $routeAdjustment : OrderPriceAdjustment::query()->find($routeAdjustment);

        $routeOrder = $this->route('order');
        $orderId = $routeOrder instanceof Order ? $routeOrder->id : (int) $routeOrder;

        return $adjustment !== null && $adjustment->order_id === $orderId && $adjustment->order()->where('customer_id', $this->user()?->id)->exists();
    }

    public function rules(): array
    {
        return [];
    }
}
