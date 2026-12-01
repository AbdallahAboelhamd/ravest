<?php

namespace Modules\Catalog\Services;

use App\Contracts\OrderPricingService;
use App\Support\Money;
use App\Support\PricingInput;
use App\Support\PricingResult;
use App\Support\Settings;
use Modules\Catalog\Models\LaundryExtra;
use Modules\Catalog\Models\Offer;
use Modules\Orders\Models\Order;

class CatalogOrderPricingService implements OrderPricingService
{
    public function quote(PricingInput $input): PricingResult
    {
        $itemsSubtotal = Money::zero();
        $extrasTotal = Money::zero();
        $itemLines = [];
        $extraLines = [];

        foreach ($input->items as $item) {
            $price = Money::of($item['unit_price']);
            $lineTotal = $price->mul((string) $item['quantity']);
            $itemsSubtotal = $itemsSubtotal->add($lineTotal);
            $itemLines[] = [...$item, 'line_total' => $lineTotal->toString()];
        }

        $extras = LaundryExtra::query()->whereIn('id', array_column($input->extras, 'laundry_extra_id'))->get()->keyBy('id');
        foreach ($input->extras as $extraInput) {
            $extra = $extras->get($extraInput['laundry_extra_id']);
            if ($extra === null) {
                continue;
            }
            $quantity = $extra->pricing_unit === 'per_piece' ? $extraInput['quantity'] : 1;
            $price = Money::of((string) $extra->price);
            $lineTotal = $price->mul((string) $quantity);
            $extrasTotal = $extrasTotal->add($lineTotal);
            $extraLines[] = [
                'laundry_extra_id' => $extra->id, 'name_ar' => $extra->name_ar, 'name_en' => $extra->name_en,
                'price' => $price->toString(), 'pricing_unit' => $extra->pricing_unit,
                'quantity' => $quantity, 'line_total' => $lineTotal->toString(),
            ];
        }

        $subtotal = $itemsSubtotal->add($extrasTotal);
        $offerDiscount = Money::zero();
        if ($input->offerId !== null && ($offer = Offer::query()->find($input->offerId)) !== null) {
            $offerDiscount = $offer->discount_type === 'percent'
                ? $subtotal->percent((string) $offer->value)
                : Money::of((string) $offer->value);
            if ($offerDiscount->greaterThan($subtotal)) {
                $offerDiscount = $subtotal;
            }
        }

        $pickupFee = Money::of($input->pickupFee);
        $deliveryFee = Money::of($input->deliveryFee);
        $extraFee = Money::of($input->extraFee);
        $preVatTotal = $subtotal->sub($offerDiscount)->add($pickupFee)->add($deliveryFee)->add($extraFee);
        $vatRate = (string) Settings::get('vat.rate', '15');
        $vatInclusive = Settings::bool('vat.inclusive', true);
        $vat = Money::zero();
        $total = $preVatTotal;
        if (bccomp($vatRate, '0', 4) > 0) {
            $vat = $vatInclusive
                ? Money::of(bcdiv(bcmul($preVatTotal->toString(), $vatRate, 6), bcadd('100', $vatRate, 6), 6))
                : $preVatTotal->percent($vatRate);
            if (! $vatInclusive) {
                $total = $preVatTotal->add($vat);
            }
        }

        return new PricingResult($itemsSubtotal, $extrasTotal, $pickupFee, $deliveryFee, $extraFee, $offerDiscount, Money::zero(), $vat, $total, ['items' => $itemLines, 'extras' => $extraLines]);
    }

    public function recordActuals(int $orderId, array $actuals): void
    {
        $order = Order::query()->findOrFail($orderId);

        foreach ($actuals as $actual) {
            $order->items()
                ->whereKey($actual['order_item_id'] ?? 0)
                ->update([
                    'actual_quantity' => $actual['actual_quantity'] ?? null,
                    'actual_weight_kg' => $actual['actual_weight_kg'] ?? null,
                ]);
        }
    }

    public function recalculateFromActuals(int $orderId): PricingResult
    {
        $order = Order::query()->with(['items', 'extras'])->findOrFail($orderId);
        $itemsSubtotal = Money::zero();
        $extrasTotal = Money::zero();
        $itemLines = [];
        $extraLines = [];

        foreach ($order->items as $item) {
            $quantity = (string) ($item->actual_quantity ?? $item->quantity);
            $lineTotal = Money::of((string) $item->unit_price)->mul($quantity);
            $itemsSubtotal = $itemsSubtotal->add($lineTotal);
            $itemLines[] = [
                'service_id' => $item->service_id, 'garment_type_id' => $item->garment_type_id,
                'quantity' => $quantity, 'unit' => $item->unit, 'unit_price' => (string) $item->unit_price,
                'line_total' => $lineTotal->toString(),
            ];
        }
        foreach ($order->extras as $extra) {
            $lineTotal = Money::of((string) $extra->price)->mul((string) $extra->quantity);
            $extrasTotal = $extrasTotal->add($lineTotal);
            $extraLines[] = [
                'laundry_extra_id' => $extra->laundry_extra_id, 'name_ar' => $extra->name_ar,
                'name_en' => $extra->name_en, 'price' => (string) $extra->price,
                'pricing_unit' => $extra->pricing_unit, 'quantity' => $extra->quantity,
                'line_total' => $lineTotal->toString(),
            ];
        }

        $pickupFee = Money::of((string) $order->pickup_fee);
        $deliveryFee = Money::of((string) $order->delivery_fee);
        $extraFee = Money::of((string) $order->extra_fee);
        $preVatTotal = $itemsSubtotal->add($extrasTotal)->add($pickupFee)->add($deliveryFee)->add($extraFee)
            ->sub(Money::of((string) $order->offer_discount))->sub(Money::of((string) $order->points_discount));
        $rate = (string) Settings::get('vat.rate', '15');
        $inclusive = Settings::bool('vat.inclusive', true);
        $vat = Money::zero();
        $total = $preVatTotal;
        if (bccomp($rate, '0', 4) > 0) {
            $vat = $inclusive
                ? Money::of(bcdiv(bcmul($preVatTotal->toString(), $rate, 6), bcadd('100', $rate, 6), 6))
                : $preVatTotal->percent($rate);
            if (! $inclusive) {
                $total = $preVatTotal->add($vat);
            }
        }

        return new PricingResult(
            $itemsSubtotal, $extrasTotal, $pickupFee, $deliveryFee, $extraFee,
            Money::of((string) $order->offer_discount), Money::of((string) $order->points_discount),
            $vat, $total, ['items' => $itemLines, 'extras' => $extraLines],
        );
    }
}
