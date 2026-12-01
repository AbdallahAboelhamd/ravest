<?php

namespace Modules\Admin\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;
use Modules\Admin\Http\Resources\DailyStatResource;
use Modules\Admin\Models\DailyStat;

class ReportController extends Controller
{
    /**
     * Daily reports from daily_stats (aggregated nightly + on demand via
     * stats:aggregate-daily). One of: ?date=YYYY-MM-DD, ?from=&to= —
     * platform scope is always included; laundry/zone scopes optionally
     * via ?scope=.
     */
    public function daily(Request $request): AnonymousResourceCollection
    {
        $validated = $request->validate([
            'date' => ['sometimes', 'date_format:Y-m-d'],
            'from' => ['sometimes', 'required_with:to', 'date_format:Y-m-d'],
            'to' => ['sometimes', 'required_with:from', 'date_format:Y-m-d'],
            'scope' => ['sometimes', Rule::in(['platform', 'laundry', 'zone', 'all'])],
        ]);

        $scope = $validated['scope'] ?? 'all';

        return DailyStatResource::collection(
            DailyStat::query()
                // whereDate: the date column stores 'Y-m-d H:i:s' on SQLite,
                // an exact string compare would miss on dev/test databases.
                ->when(isset($validated['date']), fn ($q) => $q->whereDate('date', $validated['date']))
                ->when(isset($validated['from']), fn ($q) => $q
                    ->whereDate('date', '>=', $validated['from'])
                    ->whereDate('date', '<=', $validated['to']))
                ->when($scope !== 'all', fn ($q) => $q->where('scope', $scope))
                ->orderBy('date')
                ->orderBy('scope')
                ->orderBy('scope_id')
                ->get()
        );
    }
}
