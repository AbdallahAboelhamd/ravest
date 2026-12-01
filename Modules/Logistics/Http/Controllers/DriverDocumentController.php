<?php

namespace Modules\Logistics\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Storage;
use Modules\Logistics\Http\Requests\StoreDriverDocumentRequest;
use Modules\Logistics\Http\Resources\DriverDocumentResource;
use Modules\Logistics\Models\Driver;
use Modules\Logistics\Models\DriverDocument;

class DriverDocumentController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $driver = $this->driver($request);

        return DriverDocumentResource::collection(
            $driver->documents()->latest('id')->paginate(30)
        );
    }

    public function store(StoreDriverDocumentRequest $request): DriverDocumentResource
    {
        $driver = $this->driver($request);
        $file = $request->file('file');
        $path = $file->storeAs(
            "driver-documents/{$driver->id}",
            $request->validated('type').'-'.bin2hex(random_bytes(8)).'.'.$file->getClientOriginalExtension(),
            'local',
        );

        // Supersede the previous current document of the same type.
        $driver->documents()
            ->where('type', $request->validated('type'))
            ->where('is_current', 1)
            ->update(['is_current' => 0]);

        $document = $driver->documents()->create([
            'type' => $request->validated('type'),
            'file_path' => $path,
            'status' => 'pending',
            'expires_at' => $request->validated('expires_at'),
            'is_current' => 1,
        ]);

        return new DriverDocumentResource($document);
    }

    public function destroy(DriverDocument $document): JsonResponse
    {
        abort_unless((int) $document->driver->user_id === (int) auth()->id(), 403);
        abort_unless(in_array($document->status, ['pending', 'rejected'], true), 409);

        if ($document->file_path !== null && Storage::disk('local')->exists($document->file_path)) {
            Storage::disk('local')->delete($document->file_path);
        }
        $document->delete();

        return response()->json(['message' => 'Document deleted.']);
    }

    private function driver(Request $request): Driver
    {
        abort_unless($request->user()?->hasRole('driver', 'web'), 403);

        return Driver::query()->where('user_id', $request->user()->id)->firstOrFail();
    }
}
