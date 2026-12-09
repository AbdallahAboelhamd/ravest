<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;

/**
 * Typed settings accessor. Values are cast per the `type` column and
 * validated against SettingsRegistry bounds. Cached under `settings:all`,
 * invalidated on any write via Setting model events.
 */
class Settings
{
    private const CACHE_KEY = 'settings:all';

    private const CACHE_TTL = 300;

    public static function get(string $key, mixed $default = null): mixed
    {
        $all = Cache::remember(self::CACHE_KEY, self::CACHE_TTL, fn () => Setting::all()
            ->mapWithKeys(fn (Setting $s) => [$s->key => $s->castValue()])
            ->all());

        return $all[$key] ?? $default;
    }

    public static function money(string $key, string $default = '0'): Money
    {
        return Money::of((string) (self::get($key, $default) ?? $default));
    }

    public static function int(string $key, int $default = 0): int
    {
        return (int) (self::get($key, $default) ?? $default);
    }

    public static function bool(string $key, bool $default = false): bool
    {
        return (bool) (self::get($key, $default) ?? $default);
    }

    public static function string(string $key, string $default = ''): string
    {
        return (string) (self::get($key, $default) ?? $default);
    }

    public static function flush(): void
    {
        Cache::forget(self::CACHE_KEY);
        // The public /config endpoint caches the same rows under its own key.
        Cache::forget('content.public-config');
    }
}
