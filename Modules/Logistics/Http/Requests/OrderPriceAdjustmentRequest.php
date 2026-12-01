<?php

namespace Modules\Logistics\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;
use Modules\Orders\Models\Order;

class OrderPriceAdjustmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        $routeOrder = $this->route('order');
        $order = $routeOrder instanceof Order ? $routeOrder : Order::query()->find($routeOrder);

        return $order !== null && Gate::allows('laundry-operate-order', $order);
    }

    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'min:5', 'max:2000'],
            'actuals' => ['required', 'array', 'min:1', 'max:100'],
            'actuals.*.order_item_id' => ['required', 'integer', 'distinct'],
            'actuals.*.actual_quantity' => ['nullable', 'numeric', 'gt:0', 'decimal:0,3'],
            'actuals.*.actual_weight_kg' => ['nullable', 'numeric', 'gt:0', 'decimal:0,3'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            $actuals = $this->input('actuals', []);
            if (! is_array($actuals)) {
                return;
            }
            foreach ($actuals as $index => $actual) {
                if (! is_array($actual)) {
                    $validator->errors()->add("actuals.{$index}", 'Each actual must be an object.');

                    continue;
                }
                $hasQuantity = isset($actual['actual_quantity']);
                $hasWeight = isset($actual['actual_weight_kg']);
                if ($hasQuantity === $hasWeight) {
                    $validator->errors()->add("actuals.{$index}", 'Supply exactly one of actual_quantity or actual_weight_kg.');
                }
            }
        }];
    }
}
