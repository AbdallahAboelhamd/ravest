<?php

namespace Modules\Logistics\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Modules\Orders\Enums\LaundryCycleStage;
use Modules\Orders\Models\Order;

class AdvanceLaundryCycleRequest extends FormRequest
{
    public function authorize(): bool
    {
        $routeOrder = $this->route('order');
        $order = $routeOrder instanceof Order ? $routeOrder : Order::query()->find($routeOrder);

        return $order !== null && Gate::allows('laundry-operate-order', $order);
    }

    public function rules(): array
    {
        return ['stage' => ['required', Rule::enum(LaundryCycleStage::class)], 'note' => ['nullable', 'string', 'max:2000']];
    }
}
