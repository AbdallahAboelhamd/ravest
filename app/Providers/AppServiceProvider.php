<?php

namespace App\Providers;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->register(ContractsServiceProvider::class);

        // Auto-discover module service providers: Modules/<Name>/Providers/<Name>ServiceProvider.php
        foreach (glob(base_path('Modules/*/Providers/*ServiceProvider.php')) ?: [] as $file) {
            $fqcn = 'Modules\\'.basename(dirname(dirname($file))).'\\Providers\\'.class_basename($file, '.php');
            if (class_exists($fqcn)) {
                $this->app->register($fqcn);
            }
        }
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Core morph map — modules add their own entries in their ServiceProviders
        // with Relation::morphMap([...], enforceMorphMap: true).
        Relation::morphMap([
            'user' => User::class,
            'setting' => Setting::class,
        ]);

        // Auto-load module routes: Modules/<Name>/routes/api.php under /api/v1
        foreach (glob(base_path('Modules/*/routes/api.php')) ?: [] as $file) {
            $module = basename(dirname(dirname($file)));
            Route::middleware('api')
                ->prefix('api/v1')
                ->name(strtolower($module).'.')
                ->group($file);
        }
    }
}
