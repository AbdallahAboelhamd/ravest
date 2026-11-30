<?php

namespace App\Support;

/**
 * Registry of allowed setting keys with type, bounds, unit and exposure.
 * Modules register their keys from their ServiceProvider via register().
 * Admin writes are validated against this — unknown keys or out-of-bounds
 * values are rejected.
 */
class SettingsRegistry
{
    /** @var array<string, array{type: string, min: float|int|null, max: float|int|null, unit: string|null, is_public: bool, group: string}> */
    private static array $definitions = [];

    /**
     * @param  array<string, array{type?: string, min?: float|int|null, max?: float|int|null, unit?: string|null, is_public?: bool, group?: string}>  $keys
     */
    public static function register(array $keys, string $group = 'general'): void
    {
        foreach ($keys as $key => $def) {
            self::$definitions[$key] = [
                'type' => $def['type'] ?? 'string',
                'min' => $def['min'] ?? null,
                'max' => $def['max'] ?? null,
                'unit' => $def['unit'] ?? null,
                'is_public' => $def['is_public'] ?? false,
                'group' => $def['group'] ?? $group,
            ];
        }
    }

    public static function get(string $key): ?array
    {
        return self::$definitions[$key] ?? null;
    }

    public static function all(): array
    {
        return self::$definitions;
    }

    public static function isKnown(string $key): bool
    {
        return isset(self::$definitions[$key]);
    }

    public static function validate(string $key, mixed $value): ?string
    {
        $def = self::$definitions[$key] ?? null;
        if ($def === null) {
            return "Unknown setting key: {$key}";
        }

        $numeric = is_numeric($value);
        if (in_array($def['type'], ['number', 'percent'], true) && ! $numeric) {
            return "Setting {$key} must be numeric";
        }
        if ($def['type'] === 'boolean' && ! is_bool($value)) {
            return "Setting {$key} must be boolean";
        }

        if ($numeric && ($def['min'] !== null || $def['max'] !== null)) {
            $v = (float) $value;
            if ($def['min'] !== null && $v < $def['min']) {
                return "Setting {$key} below minimum {$def['min']}";
            }
            if ($def['max'] !== null && $v > $def['max']) {
                return "Setting {$key} above maximum {$def['max']}";
            }
        }

        return null;
    }

    public static function publicKeys(): array
    {
        return array_keys(array_filter(self::$definitions, fn ($d) => $d['is_public']));
    }
}
