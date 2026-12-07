<?php

namespace Modules\Identity\Controllers;

use App\Models\Device;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Identity\Http\Requests\DeviceRequest;
use Modules\Identity\Http\Resources\DeviceResource;

class DeviceController extends Controller
{
    public function store(DeviceRequest $request): JsonResponse
    {
        // An FCM token belongs to the physical device — if it is already
        // registered to another account, refuse the rebind instead of
        // silently hijacking that account's push notifications.
        $existing = Device::where('fcm_token', $request->fcm_token)->first();
        abort_if($existing !== null && $existing->user_id !== $request->user()->id, 409,
            'This device token is already registered to another account.');

        try {
            $device = Device::updateOrCreate(
                ['user_id' => $request->user()->id, 'fcm_token' => $request->fcm_token],
                [
                    'platform' => $request->platform,
                    'device_id' => $request->device_id,
                    'last_used_at' => now(),
                ],
            );
        } catch (QueryException) {
            // Two concurrent registrations of the same token race past the
            // pre-check — the unique index wins, report it as a conflict.
            abort(409, 'This device token is already registered to another account.');
        }

        return response()->json(['data' => new DeviceResource($device)], 201);
    }

    public function destroy(Request $request, Device $device): JsonResponse
    {
        abort_unless($device->user_id === $request->user()->id, 403);

        $device->delete();

        return response()->json(['data' => ['message' => 'Device removed.']]);
    }
}
