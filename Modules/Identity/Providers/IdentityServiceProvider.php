<?php

namespace Modules\Identity\Providers;

use App\Models\Address;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\ServiceProvider;
use Modules\Identity\Console\PrunePendingRegistrations;
use Modules\Identity\Policies\AddressPolicy;

class IdentityServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // OTP send: 3 per 15 minutes per (email + IP), plus a per-IP ceiling
        // so rotating emails can't flood the mail provider — docs/conventions.md
        // Rate-limit keys must survive malformed input — email can be an
        // array/object before validation runs, so never cast blindly.
        $emailKey = function (Request $request): string {
            $email = $request->input('email');

            return is_string($email) ? mb_strtolower($email) : 'invalid';
        };

        RateLimiter::for('otp-send', function (Request $request) use ($emailKey) {
            return [
                Limit::perMinutes(15, 3)
                    ->by($emailKey($request).'|'.$request->ip()),
                // Per-email ceiling independent of IP — rotating IPs must not
                // let an attacker keep invalidating a victim's OTP or flood
                // their inbox (red-team L3).
                Limit::perMinutes(15, 5)->by('email:'.$emailKey($request)),
                Limit::perMinutes(15, 60)->by($request->ip()),
            ];
        });

        // Login: 5 failed attempts per minute per IP *and* per email — the
        // email key survives IP rotation (botnets) while the IP key survives
        // password spraying across many accounts. after() counts only failed
        // responses (>=400), so successful logins never consume the quota.
        RateLimiter::for('login', function (Request $request) use ($emailKey) {
            $onlyFailures = fn ($response) => $response->getStatusCode() >= 400;

            return [
                Limit::perMinute(5)->by($request->ip())->after($onlyFailures),
                Limit::perMinute(5)
                    ->by('email:'.$emailKey($request))
                    ->after($onlyFailures)
                    ->response(fn () => response()->json(['message' => 'Too many login attempts.'], 429)),
            ];
        });

        Gate::policy(Address::class, AddressPolicy::class);

        $this->commands([PrunePendingRegistrations::class]);
        Schedule::command('identity:prune-pending-registrations')->daily();
    }
}
