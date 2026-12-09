<?php

namespace Modules\Admin\Http\Controllers;

use App\Models\Setting;
use App\Support\Audit;
use App\Support\Settings;
use App\Support\SettingsRegistry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Cache;
use Modules\Admin\Http\Requests\UpdateSettingRequest;
use Modules\Admin\Http\Resources\SettingResource;

class SettingAdminController extends Controller
{
    /** Admin listing: every setting with its registry bounds. */
    public function index(): AnonymousResourceCollection
    {
        return SettingResource::collection(
            Setting::query()->orderBy('key')->get()
        );
    }

    /**
     * Update one setting. The registry enforces existence, type and
     * bounds; every accepted edit is audited and the settings cache is
     * invalidated (Setting::saved flushes, this is the explicit guard).
     */
    public function update(UpdateSettingRequest $request, string $key): SettingResource
    {
        $setting = Setting::query()->where('key', $key)->first();

        if ($setting === null) {
            abort(404, "Unknown setting: {$key}");
        }

        $error = SettingsRegistry::validate($key, $request->input('value'));
        if ($error !== null) {
            abort(422, $error);
        }

        $old = $setting->only(['value', 'updated_by']);

        $setting->value = $request->input('value');
        $setting->updated_by = (int) auth()->id();
        $setting->save();
        Settings::flush();

        Audit::record('settings.updated', $setting, $old, $setting->only(['value', 'updated_by']));

        return new SettingResource($setting);
    }

    /** Public config: is_public keys only — internals never leave the box. */
    public function publicConfig(): JsonResponse
    {
        // Public, read-heavy — cache briefly; setting edits may take up to
        // the TTL to appear.
        $values = Cache::remember('content.public-config', 300, function () {
            $publicKeys = SettingsRegistry::publicKeys();

            return Setting::query()
                ->whereIn('key', $publicKeys)
                ->where('is_public', true)
                ->get()
                ->mapWithKeys(fn (Setting $s) => [$s->key => $s->castValue()])
                ->all();
        });

        return response()->json(['data' => $values]);
    }
}
