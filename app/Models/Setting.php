<?php

namespace App\Models;

use App\Support\Settings;
use Illuminate\Database\Eloquent\Model;

class Setting extends Model
{
    protected $fillable = [
        'key', 'value', 'type', 'group', 'description', 'unit', 'is_public', 'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'value' => 'json',
            'is_public' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saved(fn () => Settings::flush());
        static::deleted(fn () => Settings::flush());
    }

    /** Cast the raw JSON value according to the declared type. */
    public function castValue(): mixed
    {
        return match ($this->type) {
            'number', 'percent' => is_numeric($this->value) ? $this->value + 0 : $this->value,
            'boolean' => (bool) $this->value,
            'json' => $this->value,
            default => (string) $this->value,
        };
    }
}
