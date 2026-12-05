<?php

namespace Modules\Catalog\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Storage;
use Modules\Catalog\Http\Requests\StoreLaundryDocumentRequest;
use Modules\Catalog\Http\Resources\LaundryDocumentResource;
use Modules\Catalog\Models\Laundry;
use Modules\Catalog\Models\LaundryDocument;

class LaundryDocumentController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        return LaundryDocumentResource::collection(
            $this->laundry($request)->documents()->latest('id')->paginate(30),
        );
    }

    public function store(StoreLaundryDocumentRequest $request): LaundryDocumentResource
    {
        $laundry = $this->laundry($request);
        $store = function ($upload, string $suffix) use ($laundry): string {
            return $upload->storeAs(
                "laundry-documents/{$laundry->id}",
                'commercial_license-'.$suffix.'-'.bin2hex(random_bytes(8)).'.'.$upload->getClientOriginalExtension(),
                'local',
            );
        };

        $document = $laundry->documents()->create([
            'type' => 'commercial_license',
            'file_path' => $store($request->file('file'), 'front'),
            'file_back_path' => ($back = $request->file('file_back')) !== null ? $store($back, 'back') : null,
            'document_number' => $request->validated('document_number'),
            'issued_at' => $request->validated('issued_at'),
            'expires_at' => $request->validated('expires_at'),
            'status' => 'pending',
        ]);

        return new LaundryDocumentResource($document);
    }

    public function destroy(LaundryDocument $document): JsonResponse
    {
        $laundry = $this->laundry(request());
        abort_unless((int) $document->laundry_id === (int) $laundry->id, 404);
        abort_unless(in_array($document->status, ['pending', 'rejected'], true), 409);

        foreach ([$document->file_path, $document->file_back_path] as $p) {
            if ($p !== null && Storage::disk('local')->exists($p)) {
                Storage::disk('local')->delete($p);
            }
        }
        $document->delete();

        return response()->json(['message' => 'Document deleted.']);
    }

    private function laundry(Request $request): Laundry
    {
        $laundry = Laundry::query()->where('owner_id', $request->user()->id)->first();
        abort_unless($laundry !== null && $request->user()->can('update', $laundry), 403);

        return $laundry;
    }
}
