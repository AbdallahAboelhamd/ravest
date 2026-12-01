<?php

namespace Modules\Logistics\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Modules\Logistics\Models\DriverAssignment;
use Modules\Orders\Models\Order;

class LaundryOrderActionRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $routeOrder = $this->route('order');
        $assignment = $this->route('assignment');
        $order = $routeOrder instanceof Order ? $routeOrder : ($assignment instanceof DriverAssignment ? $assignment->order : Order::query()->find($routeOrder));

        return $order !== null && Gate::allows('laundry-operate-order', $order);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return ['reason' => ['sometimes', 'string', 'min:5', 'max:2000']];
    }
}
