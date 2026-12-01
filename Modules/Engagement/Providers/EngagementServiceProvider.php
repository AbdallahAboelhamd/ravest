<?php

namespace Modules\Engagement\Providers;

use App\Contracts\LoyaltyPointsService;
use Illuminate\Support\ServiceProvider;
use Modules\Engagement\Services\ComplaintService;
use Modules\Engagement\Services\PointTransactionService;
use Modules\Engagement\Services\RatingService;
use Modules\Engagement\Services\ReferralService;
use Modules\Engagement\Services\SupportTicketService;

class EngagementServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(RatingService::class);
        $this->app->singleton(ComplaintService::class);
        $this->app->singleton(SupportTicketService::class);
        $this->app->singleton(ReferralService::class);

        // Contract §5.5 — owned by C. Skeleton implementation while points
        // are deferred (client decision); swap the binding when loyalty
        // ships. Not the fake: the ledger is real, the product surface is
        // not exposed yet.
        $this->app->singleton(LoyaltyPointsService::class, PointTransactionService::class);
    }

    public function boot(): void
    {
        //
    }
}
