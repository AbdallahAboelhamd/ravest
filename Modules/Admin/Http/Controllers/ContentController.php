<?php

namespace Modules\Admin\Http\Controllers;

use App\Http\Controllers\Controller as BaseController;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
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
        return FaqResource::collection(
            Faq::query()
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->get()
        );
    }

    public function policies(Request $request): AnonymousResourceCollection
    {
        // Audience filter: guests and 'all'-audience policies are public;
        // role-targeted policies (e.g. driver earnings policy) only list for
        // users holding that role.
        $user = $request->user() ?? $request->user('sanctum');
        $roles = $user?->getRoleNames() ?? collect();

        return PolicyResource::collection(
            Policy::query()
                ->where('is_current', true)
                ->whereIn('audience', $roles->push('all')->unique()->all())
                ->orderBy('slug')
                ->get()
        );
    }

    public function policy(string $slug): PolicyResource
    {
        return new PolicyResource(
            Policy::query()
                ->where('slug', $slug)
                ->where('is_current', true)
                ->firstOrFail()
        );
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
