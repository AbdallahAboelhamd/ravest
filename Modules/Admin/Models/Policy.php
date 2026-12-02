<?php

namespace Modules\Admin\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Modules\Admin\Database\Factories\PolicyFactory;

#[Fillable([
    'slug',
    'title_ar',
    'title_en',
    'content_ar',
    'content_en',
    'version',
    'published_at',
    'effective_from',
    'is_current',
    'audience',
])]
class Policy extends Model
{
    /** @use HasFactory<PolicyFactory> */
    use HasFactory;

    // No soft deletes: corrections are made by publishing a new version row,
    // never by editing or deleting the old one.

    protected function casts(): array
    {
        return [
            'published_at' => 'datetime',
            'effective_from' => 'datetime',
            'is_current' => 'boolean',
        ];
    }
}
