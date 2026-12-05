<?php

namespace Modules\Admin\Http\Controllers;

use App\Models\User;
use App\Support\Audit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Modules\Admin\Http\Requests\StoreAdminNoteRequest;
use Modules\Admin\Http\Resources\AdminNoteResource;
use Modules\Admin\Models\AdminNote;
use Modules\Orders\Models\Order;
use RuntimeException;

/** Internal admin memos attached to orders or users (polymorphic). */
class AdminNoteController extends Controller
{
    public function orderIndex(Order $order): AnonymousResourceCollection
    {
        return $this->list($order);
    }

    public function userIndex(User $user): AnonymousResourceCollection
    {
        return $this->list($user);
    }

    public function orderStore(StoreAdminNoteRequest $request, Order $order): JsonResponse
    {
        return $this->store($request, $order);
    }

    public function userStore(StoreAdminNoteRequest $request, User $user): JsonResponse
    {
        return $this->store($request, $user);
    }

    public function destroy(AdminNote $note): JsonResponse
    {
        abort_unless($note->user_id === auth()->id(), 403, 'Only the note author can delete it.');

        // Verify permission on the parent entity.
        $notable = $note->notable;
        if ($notable === null) {
            // Parent was permanently deleted — allow deletion but log with type/id only.
            Audit::record('admin_note.deleted', "deleted_entity:{$note->notable_type}:{$note->notable_id}", null,
                ['note_id' => $note->id, 'notable_type' => $note->notable_type, 'notable_id' => $note->notable_id]);
            $note->delete();

            return response()->json(null, 204);
        }

        if ($notable instanceof Order) {
            abort_unless(auth()->user()->can('orders.view'), 403, 'Missing orders.view permission.');
        } elseif ($notable instanceof User) {
            abort_unless(auth()->user()->can('users.view'), 403, 'Missing users.view permission.');
        } else {
            throw new RuntimeException("Unsupported notable type [{$note->notable_type}].");
        }

        Audit::record('admin_note.deleted', $notable, null, ['note_id' => $note->id]);
        $note->delete();

        return response()->json(null, 204);
    }

    private function list(Model $notable): AnonymousResourceCollection
    {
        return AdminNoteResource::collection(
            $notable->adminNotes()->with('author:id,name')->latest('id')->paginate(30)
        );
    }

    private function store(StoreAdminNoteRequest $request, Model $notable): JsonResponse
    {
        $note = $notable->adminNotes()->create([
            'user_id' => $request->user()->id,
            'body' => $request->validated('body'),
        ]);

        Audit::record('admin_note.created', $notable, null,
            ['note_id' => $note->id, 'body' => $note->body]);

        return response()->json(['data' => new AdminNoteResource($note->load('author:id,name'))], 201);
    }
}
