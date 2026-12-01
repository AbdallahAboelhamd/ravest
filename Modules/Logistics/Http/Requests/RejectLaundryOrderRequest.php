<?php

namespace Modules\Logistics\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Modules\Orders\Models\Order;

class RejectLaundryOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        $routeOrder = $this->route('order');
        $order = $routeOrder instanceof Order ? $routeOrder : Order::query()->find($routeOrder);

        return $order !== null && Gate::allows('laundry-operate-order', $order);
    }

    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'min:5', 'max:2000']];
    }
}
