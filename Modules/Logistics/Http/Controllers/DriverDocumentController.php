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
        $back = $request->file('file_back');
        $store = function ($upload, string $suffix) use ($driver, $request): string {
            return $upload->storeAs(
                "driver-documents/{$driver->id}",
                $request->validated('type').'-'.$suffix.'-'.bin2hex(random_bytes(8)).'.'.$upload->getClientOriginalExtension(),
                'local',
            );
        };
        $path = $store($file, 'front');
        $backPath = $back !== null ? $store($back, 'back') : null;

        // Supersede the previous current document of the same type.
        $driver->documents()
            ->where('type', $request->validated('type'))
            ->where('is_current', 1)
            ->update(['is_current' => 0]);

        $document = $driver->documents()->create([
            'type' => $request->validated('type'),
            'file_path' => $path,
            'file_back_path' => $backPath,
            'document_number' => $request->validated('document_number'),
            'issued_at' => $request->validated('issued_at'),
            'birth_year' => $request->validated('birth_year'),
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

        foreach ([$document->file_path, $document->file_back_path] as $p) {
            if ($p !== null && Storage::disk('local')->exists($p)) {
                Storage::disk('local')->delete($p);
            }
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
