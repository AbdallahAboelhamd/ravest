<?php

namespace Modules\Logistics\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Modules\Orders\Models\Order;

class LaundryAdjustmentsIndexRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $routeOrder = $this->route('order');
        $order = $routeOrder instanceof Order ? $routeOrder : Order::query()->find($routeOrder);

        return $order !== null && Gate::allows('laundry-operate-order', $order);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return ['per_page' => ['sometimes', 'integer', 'min:1', 'max:50']];
    }
}
