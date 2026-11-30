<?php

namespace App\Models;

use App\Enums\ActorRole;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class AuditLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'actor_user_id', 'actor_role', 'action', 'subject_type', 'subject_id',
        'old_value', 'new_value', 'request_id', 'ip', 'user_agent', 'created_at',
    ];

    protected function casts(): array
    {
        return [
            'actor_role' => ActorRole::class,
            'old_value' => 'array',
            'new_value' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }
}
