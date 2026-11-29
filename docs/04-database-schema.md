# 04 — تصميم قاعدة البيانات (Draft)

> مسودة أولية — هتتعدل مع التطوير. كل الجداول `id` bigint + `timestamps` + `softDeletes` حيث يلزم. دعم i18n عبر `name_en`/`name_ar` أو جدول ترجمات.

## Identity & Users

| جدول | أعمدة أساسية |
|---|---|
| `users` | name, phone (unique), email?, password, locale, status (active/pending/suspended), type (customer/driver/laundry/admin) — أو نستخدم roles منفصلة |
| `user_profiles` | user_id, avatar, gender, national_id?, locale |
| `otp_codes` / `verification_codes` | phone/email, code, expires_at, attempts, consumed_at |
| `devices` | user_id, fcm_token, platform (ios/android), device_id |
| `addresses` | user_id, label (home/work/other), line1, line2, city, district, lat, lng, is_default |
| `payment_methods` | user_id, type (card/apple_pay/mada), gateway_token, last4, brand, expiry — **ممنوع نخزن PAN** |

## Catalog

| جدول | أعمدة أساسية |
|---|---|
| `laundries` | owner_id, name_ar/en, slug, logo, phone, email, lat, lng, address, working_hours (json), is_open, status (pending/approved/suspended), rating_avg |
| `service_areas` | laundry_id, city, district, delivery_fee, is_active |
| `categories` | name_ar/en, icon, sort_order |
| `services` | laundry_id, category_id, name_ar/en, type (wash/iron/dry_clean/furniture/special), unit (kg/piece/order), base_price, min_order_amount, is_active |
| `service_extras` | service_id, name (تعطير، كي ياقة...), price, is_active |
| `offers` | laundry_id, name, discount_type (percent/fixed), value, code?, starts_at, ends_at, usage_limit |
| `laundry_staff` | laundry_id, user_id, role (owner/manager/staff), permissions json |

## Orders

| جدول | أعمدة أساسية |
|---|---|
| `orders` | order_number (CL-89241), customer_id, laundry_id, status (enum 12 حالة), pickup_address_id, delivery_address_id, pickup_scheduled_at, delivery_scheduled_at, subtotal, extras_total, delivery_fee, discount, total, payment_method, payment_status, driver_id (للأخيرة), notes, timeline_at |
| `order_items` | order_id, service_id, item_name, quantity, unit, unit_price, notes, weight_kg? |
| `order_status_history` | order_id, from_status, to_status, actor_type, actor_id, note, created_at |
| `order_pickups` | order_id, driver_id, received_at, pieces_count, weight_kg, pickup_code, photos json, condition_notes |
| `order_deliveries` | order_id, driver_id, delivered_at, otp_verified / signature_url, photos |
| `laundry_order_notes` | order_id, staff_id, internal_notes, price_adjustment?, final_price |
| `laundry_cycles` | order_id, stage (received/inspecting/washing/ironing/packing/ready), staff_id, at |

## Logistics (Drivers)

| جدول | أعمدة أساسية |
|---|---|
| `drivers` | user_id, vehicle_type, plate_number, license_expiry, availability (online/offline/busy), status |
| `driver_documents` | driver_id, type (national_id/license/vehicle), file_url, status, reviewed_by |
| `driver_assignments` | order_id, driver_id, leg (pickup/delivery), assigned_by (auto/manual), status, weight_kg, distance_km, rate_per_kg, rate_per_km, earned_amount |
| `driver_locations` | driver_id, lat, lng, recorded_at — للتوزيع القريب (أو Redis geo) |

## Billing & Commissions

| جدول | أعمدة أساسية |
|---|---|
| `payments` | order_id, user_id, gateway, gateway_ref, amount, currency (SAR), status, paid_at |
| `wallets` / `wallet_transactions` | owner (driver/laundry), balance, ledger entries |
| `commissions` | configurable: scope (platform/driver/laundry), type (percent/fixed), value, service_id?/laundry_id? |
| `payouts` | payee_type, payee_id, amount, status, paid_at, reference |
| `invoices` | order_id/laundry, zatca fields (QR, uuid) — الفوترة الضريبية مذكورة في التصميم |

## Engagement

| جدول | أعمدة أساسية |
|---|---|
| `ratings` | order_id, rater_type, rater_id, laundry_id, driver_id, score, comment |
| `complaints` | user_id, order_id, category, description, status, resolution |
| `referral_codes` | user_id, code (unique), points_per_use, uses_count, is_active |
| `referrals` | referrer_id, referred_user_id, code_id, order_id?, status (pending/qualified/rewarded), rewarded_at |
| `point_transactions` | user_id, order_id?, points (+earn/-redeem), reason (referral_use/order_discount/expiry), balance_after, expires_at? |
| `coupons` | code, discount, points_cost, expires_at, usage |

## Platform Settings (Admin)

| جدول | أعمدة أساسية |
|---|---|
| `settings` | key-value JSON (عمولة المنصة، رسوم توصيل افتراضية، مناطق خدمة، أوقات توصيل) |
| `service_zones` | city, district, polygon/center+radius, delivery_fee |
| `audit_logs` | actor, action, subject, old/new json, ip |

## Order Status Enum (12 حالة — من Figma/PDF)

```php
enum OrderStatus: string {
    case Created = 'created';
    case AwaitingLaundryAccept = 'awaiting_laundry_accept';
    case LaundryAccepted = 'laundry_accepted';
    case AwaitingPickupDriver = 'awaiting_pickup_driver';
    case PickupInTransit = 'pickup_in_transit';      // الملابس في طريقها للمغسلة
    case PickedUp = 'picked_up';                      // تم استلام الملابس
    case Washing = 'washing';
    case Ironing = 'ironing';
    case Ready = 'ready';
    case AwaitingDeliveryDriver = 'awaiting_delivery_driver';
    case OutForDelivery = 'out_for_delivery';
    case Delivered = 'delivered';
    // + cancelled, returned للـ admin
}
```

> كل transition لازم يتسجل في `order_status_history` معActor + notification للأطراف المعنية.

### قواعد الحالة المهمة

- **إلغاء العميل**: مسموح فقط قبل `picked_up` (يعني قبل ما السائق يستلم الملابس فعلياً). بعد `picked_up` → لا يمكن الإلغاء عادي → شكوى/استرجاع.
- **الدفع**: أونلاين عبر بوابة الدفع عند إنشاء الطلب — لو الدفع فشل الطلب لا يتنشأ.
- **التسعير**: نموذج متعدد — **السائق**: أجر بالكيلو + المسافة لكل رحلة، **المغسلة**: سعر بالقطعة. `order_items` محتاج `weight_kg` + `distance_km` + `piece_count` عشان نحسب مستحقات كل طرف.
