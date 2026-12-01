<?php

namespace Modules\Admin\Http\Controllers;

use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Modules\Admin\Http\Resources\AuditLogResource;

class AuditLogController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        return AuditLogResource::collection(
            AuditLog::query()
                ->when($request->filled('action'), fn ($q) => $q->where('action', $request->string('action')))
                ->when($request->filled('subject_type'), fn ($q) => $q->where('subject_type', $request->string('subject_type')))
                ->when($request->filled('actor_user_id'), fn ($q) => $q->where('actor_user_id', (int) $request->input('actor_user_id')))
                ->orderByDesc('id')
                ->paginate(50)
        );
    }
}
