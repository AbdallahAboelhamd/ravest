<?php

namespace Modules\Engagement\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Modules\Engagement\Enums\RatingsTargetType;
use Modules\Engagement\Http\Requests\StoreRatingRequest;
use Modules\Engagement\Http\Resources\RatingResource;
use Modules\Engagement\Models\Rating;
use Modules\Engagement\Services\RatingService;
use Modules\Orders\Models\Order;

class OrderRatingController extends Controller
{
    public function __construct(private RatingService $ratings) {}

    public function store(StoreRatingRequest $request, Order $order): RatingResource
    {
        abort_unless((int) $order->customer_id === (int) $request->user()->id, 403);

        $rating = $this->ratings->submit(
            orderId: $order->id,
            customerId: (int) $request->user()->id,
            targetType: RatingsTargetType::from($request->validated('target_type')),
            score: (int) $request->validated('score'),
            comment: $request->validated('comment'),
        );

        return new RatingResource($rating);
    }

    public function show(Order $order, Request $request): AnonymousResourceCollection
    {
        abort_unless((int) $order->customer_id === (int) $request->user()->id, 403);

        return RatingResource::collection(
            Rating::query()->where('order_id', $order->id)->where('rater_id', $request->user()->id)->get()
        );
    }
}
