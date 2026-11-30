<?php

namespace Modules\Catalog\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Catalog\Database\Factories\LaundryStaffFactory;

class LaundryStaff extends Model
{
    /** @use HasFactory<LaundryStaffFactory> */
    use HasFactory;

    use SoftDeletes;

    protected $fillable = ['laundry_id', 'user_id', 'role', 'permissions'];

    protected function casts(): array
    {
        return ['permissions' => 'array'];
    }

    protected static function newFactory(): LaundryStaffFactory
    {
        return LaundryStaffFactory::new();
    }

    public function laundry(): BelongsTo
    {
        return $this->belongsTo(Laundry::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
