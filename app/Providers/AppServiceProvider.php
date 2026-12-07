<?php

namespace App\Providers;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Symfony\Component\Mailer\Bridge\Brevo\Transport\BrevoApiTransport;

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
            $fqcn = 'Modules\\'.basename(dirname(dirname($file))).'\\Providers\\'.basename($file, '.php');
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
        // Fail fast: the fake gateway marks payments 'paid' without moving
        // money — it must never be the active gateway in production.
        if ($this->app->isProduction() && config('payments.gateway') === 'fake') {
            throw new \LogicException('PAYMENT_GATEWAY=fake is not allowed in production.');
        }

        // Brevo Transactional Email API — HTTPS, no IP whitelist required.
        Mail::extend('brevo', fn () => new BrevoApiTransport(config('services.brevo.key')));

        // Factory discovery for module models: Modules/<Name>/Models/<X>
        // -> Modules/<Name>/Database/Factories/<X>Factory, and the reverse
        // mapping so factories resolve their model across module namespaces.
        // App\Models models keep the default Database\Factories mapping.
        Factory::guessFactoryNamesUsing(function (string $modelName): string {
            if (str_starts_with($modelName, 'Modules\\')) {
                $parts = explode('\\', $modelName);

                return $parts[0].'\\'.$parts[1].'\\Database\\Factories\\'.$parts[3].'Factory';
            }

            return 'Database\\Factories\\'.class_basename($modelName).'Factory';
        });
        Factory::guessModelNamesUsing(function ($factory): string {
            if (preg_match('/^Modules\\\\([^\\\\]+)\\\\Database\\\\Factories\\\\(\w+)Factory$/', $factory::class, $m)) {
                return 'Modules\\'.$m[1].'\\Models\\'.$m[2];
            }

            $basename = class_basename($factory::class);
            $model = preg_replace('/Factory$/', '', $basename);
            if (class_exists('App\\Models\\'.$model)) {
                return 'App\\Models\\'.$model;
            }

            return 'App\\'.$model;
        });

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
