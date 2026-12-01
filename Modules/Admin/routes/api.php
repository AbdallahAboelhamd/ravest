<?php

use Illuminate\Support\Facades\Route;
use Modules\Admin\Http\Controllers\ContentController;

// Public content (no auth): FAQs and current policy versions.
Route::get('faqs', [ContentController::class, 'faqs'])->name('faqs.index');
Route::get('policies', [ContentController::class, 'policies'])->name('policies.index');
Route::get('policies/{slug}', [ContentController::class, 'policy'])->name('policies.show');

// Signed-in customers accept the current version of a policy.
Route::middleware('auth:sanctum')->post('policies/{slug}/accept', [ContentController::class, 'acceptPolicy'])
    ->name('policies.accept');
