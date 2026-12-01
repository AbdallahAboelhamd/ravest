<?php

namespace Modules\Identity\Controllers;

use App\Models\Device;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Identity\Http\Requests\DeviceRequest;
use Modules\Identity\Http\Resources\DeviceResource;

class DeviceController extends Controller
{
    public function store(DeviceRequest $request): JsonResponse
    {
        $device = Device::updateOrCreate(
            ['fcm_token' => $request->fcm_token],
            [
                'user_id' => $request->user()->id,
                'platform' => $request->platform,
                'device_id' => $request->device_id,
                'last_used_at' => now(),
            ],
        );

        return response()->json(['data' => new DeviceResource($device)], 201);
    }

    public function destroy(Request $request, Device $device): JsonResponse
    {
        abort_unless($device->user_id === $request->user()->id, 403);

        $device->delete();

        return response()->json(['data' => ['message' => 'Device removed.']]);
    }
}
