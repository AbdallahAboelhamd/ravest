<?php

namespace Modules\Orders\Services;

use App\Contracts\OrderPricingService;
use App\Contracts\PaymentIntent;
use App\Contracts\PaymentService;
use App\Contracts\ZoneResolver;
use App\Models\Address;
use App\Support\Money;
use App\Support\PricingInput;
use App\Support\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use Modules\Catalog\Models\GarmentType;
use Modules\Catalog\Models\Laundry;
use Modules\Catalog\Models\LaundryExtra;
use Modules\Catalog\Models\LaundryZone;
use Modules\Catalog\Models\Offer;
use Modules\Catalog\Models\Service;
use Modules\Catalog\Models\ServicePrice;
use Modules\Catalog\Models\ServiceZone;
use Modules\Orders\Events\OrderPlaced;
use Modules\Orders\Models\OfferRedemption;
use Modules\Orders\Models\Order;
use Modules\Orders\Models\OrderStatusHistory;

class OrderCreationService
{
    public function __construct(
        private readonly OrderPricingService $pricing,
        private readonly ZoneResolver $zones,
        private readonly PaymentService $payments,
    ) {}

    /** @param array<string, mixed> $data
     * @return array{order: Order, payment: PaymentIntent}
     */
    public function create(int $customerId, string $idempotencyKey, array $data): array
    {
        if (mb_strlen($idempotencyKey) < 8 || mb_strlen($idempotencyKey) > 128) {
            throw ValidationException::withMessages(['idempotency_key' => 'A valid Idempotency-Key between 8 and 128 characters is required.']);
        }

        $order = DB::transaction(function () use ($customerId, $idempotencyKey, $data): Order {
            $existing = Order::query()->where('customer_id', $customerId)->where('idempotency_key', $idempotencyKey)->lockForUpdate()->first();
            if ($existing !== null) {
                return $existing;
            }

            $laundry = Laundry::query()->lockForUpdate()->find($data['laundry_id']);
            if ($laundry === null || $laundry->status !== 'approved' || ! $laundry->is_open) {
                throw ValidationException::withMessages(['laundry_id' => 'The selected laundry is not available.']);
            }

            $pickup = Address::query()->where('user_id', $customerId)->lockForUpdate()->find($data['pickup_address_id']);
            $delivery = Address::query()->where('user_id', $customerId)->lockForUpdate()->find($data['delivery_address_id']);
            if ($pickup === null || $delivery === null) {
                throw ValidationException::withMessages(['addresses' => 'Both addresses must belong to your account.']);
            }

            $pickupZoneId = $this->zones->resolve((string) $pickup->lat, (string) $pickup->lng);
            $deliveryZoneId = $this->zones->resolve((string) $delivery->lat, (string) $delivery->lng);
            if ($pickupZoneId === null || $deliveryZoneId === null) {
                throw ValidationException::withMessages(['addresses' => 'Both addresses must be inside an active service zone.']);
            }

            $zoneIds = array_values(array_unique([$pickupZoneId, $deliveryZoneId]));
            $zones = ServiceZone::query()->whereIn('id', $zoneIds)->where('is_active', true)->get()->keyBy('id');
            $laundryZones = LaundryZone::query()->where('laundry_id', $laundry->id)->whereIn('service_zone_id', $zoneIds)->lockForUpdate()->get()->keyBy('service_zone_id');
            if ($zones->count() !== count($zoneIds) || $laundryZones->count() !== count($zoneIds)) {
                throw ValidationException::withMessages(['addresses' => 'The laundry does not serve both address zones.']);
            }

            $serviceIds = array_values(array_unique(array_column($data['items'], 'service_id')));
            $services = Service::query()->where('laundry_id', $laundry->id)->where('is_active', true)->whereIn('id', $serviceIds)->get()->keyBy('id');
            if ($services->count() !== count($serviceIds)) {
                throw ValidationException::withMessages(['items' => 'Each service must be active and belong to the selected laundry.']);
            }
            $garmentTypeIds = array_values(array_unique(array_filter(array_column($data['items'], 'garment_type_id'))));
            $garments = GarmentType::query()->where('is_active', true)->whereIn('id', $garmentTypeIds)->get()->keyBy('id');
            if ($garments->count() !== count($garmentTypeIds)) {
                throw ValidationException::withMessages(['items' => 'Each garment type must be active.']);
            }
            $prices = ServicePrice::query()->where('laundry_id', $laundry->id)->whereIn('service_id', $serviceIds)
                ->where('is_active', true)->where(function ($query) use ($garmentTypeIds): void {
                    if ($garmentTypeIds !== []) {
                        $query->whereIn('garment_type_id', $garmentTypeIds);
                    }
                    $query->orWhereNull('garment_type_id');
                })->lockForUpdate()->get()->keyBy(fn (ServicePrice $price): string => $price->service_id.':'.($price->garment_type_id ?? 'null'));

            $itemLines = [];
            $subtotals = [];
            $minimums = [];
            foreach ($data['items'] as $input) {
                $service = $services->get($input['service_id']);
                $garmentTypeId = $input['garment_type_id'] ?? null;
                if (($service->unit === 'piece') !== ($garmentTypeId !== null)) {
                    throw ValidationException::withMessages(['items' => 'Garment type is required only for piece-based services.']);
                }

                $price = $prices->get($service->id.':'.($garmentTypeId ?? 'null'));
                if ($price === null) {
                    throw ValidationException::withMessages(['items' => 'A current price is not available for one of the requested services.']);
                }

                $lineSubtotal = Money::of((string) $price->price)->mul((string) $input['quantity']);
                $subtotals[$service->id] = isset($subtotals[$service->id]) ? $subtotals[$service->id]->add($lineSubtotal) : $lineSubtotal;
                $minimums[$service->id] = (string) $service->min_order_amount;
                $garment = $garmentTypeId === null ? null : $garments->get($garmentTypeId);
                $itemLines[] = [
                    'service_id' => $service->id, 'garment_type_id' => $garmentTypeId,
                    'garment_name_ar' => $garment?->name_ar, 'garment_name_en' => $garment?->name_en,
                    'name_ar' => $service->name_ar, 'name_en' => $service->name_en,
                    'quantity' => (string) $input['quantity'], 'unit' => $service->unit,
                    'unit_price' => (string) $price->price,
                ];
            }
            foreach ($subtotals as $serviceId => $subtotal) {
                if (bccomp($subtotal->toString(), $minimums[$serviceId], 2) < 0) {
                    throw ValidationException::withMessages(['items' => 'The order does not meet the service minimum order amount.']);
                }
            }

            $extras = $data['extras'] ?? [];
            $extraIds = array_column($extras, 'laundry_extra_id');
            $activeExtras = LaundryExtra::query()->where('laundry_id', $laundry->id)->where('is_active', true)
                ->whereIn('id', $extraIds)->lockForUpdate()->get();
            if ($activeExtras->count() !== count($extraIds)) {
                throw ValidationException::withMessages(['extras' => 'Each extra must be active and belong to the selected laundry.']);
            }

            $offer = null;
            if (! empty($data['offer_code'])) {
                $offer = Offer::query()->where('laundry_id', $laundry->id)->where('code', $data['offer_code'])->lockForUpdate()->first();
                if ($offer === null || ! $offer->is_active || ($offer->starts_at !== null && $offer->starts_at->isFuture()) || ($offer->ends_at !== null && $offer->ends_at->isPast())) {
                    throw ValidationException::withMessages(['offer_code' => 'This offer is unavailable.']);
                }
                if (($offer->usage_limit !== null && $offer->used_count >= $offer->usage_limit)
                    || $offer->redemptions()->where('user_id', $customerId)->whereNull('released_at')->count() >= $offer->per_user_limit) {
                    throw ValidationException::withMessages(['offer_code' => 'This offer has reached its usage limit.']);
                }
            }

            $pickupFee = (string) $zones[$pickupZoneId]->pickup_fee;
            $deliveryFee = (string) $zones[$deliveryZoneId]->delivery_fee;
            $extraFee = Money::of((string) $laundryZones[$pickupZoneId]->extra_fee)->add(Money::of((string) $laundryZones[$deliveryZoneId]->extra_fee))->toString();
            $pricingItems = array_map(fn (array $line): array => array_intersect_key($line, array_flip(['service_id', 'garment_type_id', 'quantity', 'unit', 'unit_price'])), $itemLines);
            $quote = $this->pricing->quote(new PricingInput($customerId, $laundry->id, $pricingItems, $extras, $offer?->id, pickupFee: $pickupFee, deliveryFee: $deliveryFee, extraFee: $extraFee));
            $platformFee = Settings::money('platform.fee', '3.00');
            if (! $platformFee->greaterThan(Money::zero())) {
                throw ValidationException::withMessages(['platform_fee' => 'Online platform fee must be greater than zero to place an order.']);
            }

            $cashDue = $quote->total;
            $order = new Order;
            $order->fill([
                'customer_id' => $customerId, 'laundry_id' => $laundry->id,
                'pickup_address_id' => $pickup->id, 'delivery_address_id' => $delivery->id,
                'pickup_zone_id' => $pickupZoneId, 'delivery_zone_id' => $deliveryZoneId,
                'pickup_address_snapshot' => $pickup->only(['label', 'line1', 'line2', 'city', 'district', 'lat', 'lng']),
                'delivery_address_snapshot' => $delivery->only(['label', 'line1', 'line2', 'city', 'district', 'lat', 'lng']),
                'contact_phone' => $data['contact_phone'] ?? null,
                'pickup_scheduled_at' => $data['pickup_scheduled_at'] ?? null,
                'delivery_scheduled_at' => $data['delivery_scheduled_at'] ?? null,
                'is_urgent' => $data['is_urgent'] ?? false,
                'platform_fee' => $platformFee->toString(), 'cash_amount_due' => $cashDue->toString(),
                'estimated_total' => $cashDue->toString(), 'total' => $cashDue->toString(),
                'items_subtotal' => $quote->itemsSubtotal->toString(), 'extras_total' => $quote->extrasTotal->toString(),
                'pickup_fee' => $quote->pickupFee->toString(), 'delivery_fee' => $quote->deliveryFee->toString(),
                'extra_fee' => $quote->extraFee->toString(), 'vat_amount' => $quote->vatAmount->toString(),
                'offer_id' => $offer?->id, 'offer_discount' => $quote->offerDiscount->toString(),
                'points_discount' => $quote->pointsDiscount->toString(),
                'payment_expires_at' => now()->addMinutes(Settings::int('payment.pending_expiry_minutes', 15)),
                'idempotency_key' => $idempotencyKey, 'notes' => $data['notes'] ?? null,
            ]);
            $order->pickup_code = (string) random_int(100000, 999999);
            $order->delivery_code = (string) random_int(100000, 999999);
            $order->save();
            $order->order_number = 'CL-'.$order->id;
            $order->save();

            foreach ($quote->lines['items'] as $index => $line) {
                $snapshot = $itemLines[$index];
                $order->items()->create($snapshot + ['line_total' => $line['line_total']]);
            }
            foreach ($quote->lines['extras'] as $line) {
                $order->extras()->create(collect($line)->only(['laundry_extra_id', 'name_ar', 'name_en', 'price', 'pricing_unit', 'quantity'])->all());
            }
            if ($offer !== null) {
                $offer->increment('used_count');
                OfferRedemption::query()->create(['offer_id' => $offer->id, 'user_id' => $customerId, 'order_id' => $order->id]);
            }
            OrderStatusHistory::query()->create([
                'order_id' => $order->id, 'from_status' => null, 'to_status' => 'pending_payment',
                'actor_role' => 'customer', 'actor_user_id' => $customerId, 'note' => 'Order placed',
            ]);
            Event::dispatch(new OrderPlaced($order->id, $customerId, $laundry->id, $cashDue));

            return $order;
        });

        $order->refresh();
        $payment = $order->status->value === 'pending_payment' || $order->payment_status->value === 'paid'
            ? $this->payments->initiateCharge($order->id)
            : new PaymentIntent(0, '');

        return ['order' => $order->refresh()->load(['items', 'extras']), 'payment' => $payment];
    }
}
