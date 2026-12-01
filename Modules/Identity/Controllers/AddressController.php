<?php

namespace Modules\Identity\Controllers;

use App\Models\Address;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\Identity\Http\Requests\AddressRequest;
use Modules\Identity\Http\Resources\AddressResource;

class AddressController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $addresses = $request->user()->addresses()->latest()->get();

        return response()->json([
            'data' => AddressResource::collection($addresses),
        ]);
    }

    public function store(AddressRequest $request): JsonResponse
    {
        $address = DB::transaction(function () use ($request) {
            $this->clearDefaultIfNeeded($request->user()->id, $request->boolean('is_default'));

            return $request->user()->addresses()->create($request->validated());
        });

        return response()->json(['data' => new AddressResource($address)], 201);
    }

    public function update(AddressRequest $request, Address $address): JsonResponse
    {
        $this->authorize('update', $address);

        DB::transaction(function () use ($request, $address) {
            $this->clearDefaultIfNeeded($request->user()->id, $request->boolean('is_default'));

            $address->update($request->validated());
        });

        return response()->json(['data' => new AddressResource($address->fresh())]);
    }

    public function destroy(Request $request, Address $address): JsonResponse
    {
        $this->authorize('delete', $address);

        $address->delete();

        return response()->json(['data' => ['message' => 'Address deleted.']]);
    }

    private function clearDefaultIfNeeded(int $userId, bool $isDefault): void
    {
        if ($isDefault) {
            Address::where('user_id', $userId)->update(['is_default' => false]);
        }
    }
}
