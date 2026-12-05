<?php

namespace Modules\Admin\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Catalog\Models\ServiceZone;

class Broadcast extends Model
{
    public const AUDIENCES = ['customer', 'driver', 'laundry', 'all'];

    protected $fillable = [
        'title_ar', 'title_en', 'body_ar', 'body_en', 'data',
        'audience', 'zone_id', 'status', 'sent_count',
        'created_by', 'sent_at',
    ];

    protected function casts(): array
    {
        return [
            'data' => 'array',
            'sent_at' => 'datetime',
        ];
    }

    public function zone(): BelongsTo
    {
        return $this->belongsTo(ServiceZone::class, 'zone_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
