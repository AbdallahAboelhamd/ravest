<?php

namespace App\Support;

use App\Enums\ActorRole;
use App\Enums\UserRole;
use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * Append-only audit recorder. Writes diffs only (changed fields),
 * strips sensitive fields via the hidden list, links records of one
 * request via request_id.
 */
class Audit
{
    /** Fields never written to old_value/new_value. */
    private const HIDDEN = [
        'password', 'password_confirmation', 'code_hash', 'code',
        'pickup_code', 'delivery_code', 'fcm_token',
        'account_number', 'account_holder_name', 'iban_hash',
        'file_path', 'gateway_ref', 'token', 'api_key', 'secret',
    ];

    /**
     * @param  array<string, mixed>|null  $old
     * @param  array<string, mixed>|null  $new
     */
    public static function record(
        string $action,
        Model|string $subject,
        ?array $old = null,
        ?array $new = null,
        ?Actor $actor = null,
    ): AuditLog {
        $actor ??= self::currentActor();

        [$oldDiff, $newDiff] = self::diff($old, $new);

        return AuditLog::create([
            'actor_user_id' => $actor->userId,
            'actor_role' => $actor->role->value,
            'action' => $action,
            'subject_type' => $subject instanceof Model
                ? $subject->getMorphClass()
                : (string) $subject,
            'subject_id' => $subject instanceof Model ? $subject->getKey() : null,
            'old_value' => $oldDiff ?: null,
            'new_value' => $newDiff ?: null,
            'request_id' => request()->attributes->get('request_id') ?? (string) Str::uuid(),
            'ip' => request()->ip(),
            'user_agent' => Str::limit((string) request()->userAgent(), 1000, ''),
        ]);
    }

    private static function currentActor(): Actor
    {
        $user = Auth::user();
        if (! $user) {
            return Actor::system();
        }

        $role = $user->roles->first()?->name ?? UserRole::Customer->value;

        return new Actor(ActorRole::tryFrom($role) ?? ActorRole::Customer, $user->id);
    }

    /**
     * Keep only changed fields; drop hidden keys recursively (top level).
     *
     * @return array{0: array|null, 1: array|null}
     */
    private static function diff(?array $old, ?array $new): array
    {
        if ($old === null && $new === null) {
            return [null, null];
        }

        $old = self::strip($old ?? []);
        $new = self::strip($new ?? []);
        $keys = array_unique(array_merge(array_keys($old), array_keys($new)));

        $oldDiff = [];
        $newDiff = [];
        foreach ($keys as $key) {
            $o = $old[$key] ?? null;
            $n = $new[$key] ?? null;
            if ($o !== $n) {
                $oldDiff[$key] = $o;
                $newDiff[$key] = $n;
            }
        }

        return [$oldDiff ?: null, $newDiff ?: null];
    }

    private static function strip(array $data): array
    {
        foreach (self::HIDDEN as $field) {
            unset($data[$field]);
        }

        return $data;
    }
}
