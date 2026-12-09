<?php

namespace Modules\Admin\Http\Controllers;

use App\Http\Controllers\Controller as BaseController;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Cache;
use Modules\Admin\Http\Resources\FaqResource;
use Modules\Admin\Http\Resources\PolicyResource;
use Modules\Admin\Models\Faq;
use Modules\Admin\Models\Policy;
use Modules\Admin\Models\PolicyAcceptance;

class ContentController extends BaseController
{
    use AuthorizesRequests;

    public function faqs(): AnonymousResourceCollection
    {
        // Public read-heavy endpoint — cache briefly; admin edits may take
        // up to the TTL to appear.
        $faqs = Cache::remember('content.faqs.active', 300, fn () => Faq::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get());

        return FaqResource::collection($faqs);
    }

    public function policies(Request $request): AnonymousResourceCollection
    {
        // Audience filter: guests and 'all'-audience policies are public;
        // role-targeted policies (e.g. driver earnings policy) only list for
        // users holding that role.
        $user = $request->user() ?? $request->user('sanctum');
        $roles = $user?->getRoleNames() ?? collect();
        $cacheKey = 'content.policies.'.md5($roles->sort()->implode(','));

        $policies = Cache::remember($cacheKey, 300, fn () => Policy::query()
            ->where('is_current', true)
            ->whereIn('audience', $roles->push('all')->unique()->all())
            ->orderBy('slug')
            ->get());

        return PolicyResource::collection($policies);
    }

    public function policy(Request $request, string $slug): PolicyResource
    {
        // Same audience rule as policies(): a role-targeted policy must not
        // be readable by guessing its slug.
        $user = $request->user() ?? $request->user('sanctum');
        $roles = $user?->getRoleNames() ?? collect();
        $cacheKey = 'content.policy.'.$slug.'.'.md5($roles->sort()->implode(','));

        $policy = Cache::remember($cacheKey, 300, fn () => Policy::query()
            ->where('slug', $slug)
            ->where('is_current', true)
            ->whereIn('audience', $roles->push('all')->unique()->all())
            ->first());

        abort_if($policy === null, 404);

        return new PolicyResource($policy);
    }

    /**
     * Record the current-user acceptance of a policy version. UNIQUE
     * (user_id, policy_id): accepting twice is idempotent.
     */
    public function acceptPolicy(Request $request, string $slug): PolicyResource
    {
        $policy = Policy::query()
            ->where('slug', $slug)
            ->where('is_current', true)
            ->firstOrFail();

        PolicyAcceptance::query()->firstOrCreate([
            'user_id' => $request->user()->id,
            'policy_id' => $policy->id,
        ], [
            'accepted_at' => now(),
            'ip' => $request->ip(),
        ]);

        return new PolicyResource($policy);
    }
}
