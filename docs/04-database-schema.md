# 04 — تصميم قاعدة البيانات (Draft)

> مسودة أولية — هتتعدل مع التطوير. كل الجداول `id` bigint + `timestamps` + `softDeletes` حيث يلزم. دعم i18n عبر `name_en`/`name_ar` أو جدول ترجمات.

## Identity & Users

| جدول | أعمدة أساسية |
|---|---|
| `users` | name, phone (unique), email?, password, locale, status (active/pending/suspended), type (customer/driver/laundry/admin) — أو نستخدم roles منفصلة |
| `user_profiles` | user_id, avatar, gender, national_id?, locale |
| `otp_codes` / `verification_codes` | phone/email, code, expires_at, attempts, consumed_at |
| `devices` | user_id, fcm_token, platform (ios/android), device_id |
| `addresses` | user_id, label (home/work/other), line1, line2, city, district, lat, lng, is_default, service_zone_id (nullable, يحسب عند الحفظ: أقرب zone داخل radius), softDeletes |
| `payment_methods` | user_id, type (card/apple_pay/mada), gateway_token, last4, brand, expiry — **ممنوع نخزن PAN** |

## Catalog

| جدول | أعمدة أساسية |
|---|---|
| `laundries` | owner_id, name_ar/en, slug (unique), logo, phone, email, address_line, lat, lng, working_hours (json), is_open, status (pending/approved/rejected/suspended), rating_avg, rating_count, softDeletes |
| `laundry_staff` | laundry_id, user_id, role (manager|staff), permissions (json, null=full), UNIQUE(laundry_id, user_id) |
| `service_zones` | city, district, center_lat, center_lng, radius_km, pickup_fee, delivery_fee, is_active |
| `laundry_zones` | laundry_id, service_zone_id, extra_fee, UNIQUE(laundry_id, service_zone_id) |
| `categories` | name_ar/en, icon, sort_order, is_active |
| `services` | laundry_id, category_id, name_ar/en, unit (piece|kg|order), min_order_amount, sort_order, is_active, softDeletes |
| `garment_types` | name_ar/en, icon, sort_order, is_active |
| `service_prices` | laundry_id, service_id, garment_type_id (nullable), price, is_active, UNIQUE(service_id, garment_type_id) — Form Request يتأكد service.laundry_id == laundry_id |
| `laundry_extras` | laundry_id, name_ar/en, price, pricing_unit (per_order|per_piece), is_active |
| `offers` | laundry_id, name_ar/en, discount_type (percent|fixed), value, code (nullable), starts_at, ends_at, usage_limit, used_count, is_active |

> ملاحظات التنفيذ:
> - `service_prices.laundry_id` مكرر — `service_id` يوصل للمغسلة، بس محفوظ للـ queries السريعة. Form Request لازم يتأكد `service.laundry_id == laundry_id`.
> - `garment_type_id` nullable: لو `unit=kg`، السعر موحد بالكيلو وغير مرتبط بنوع القطعة. لو `unit=piece`، السعر حسب النوع. UNIQUE مع NULL بيتعامل بحذر في MySQL — لازم validation يدوي للتكرار.
> - `services.name` مش لازم يكرر `categories.name` — لو الخدمة مجرد تصنيف (غسيل/كي) ممكن نكتفي بـ `categories` + `service_prices`. لو فيه تمييز فعلي (غسيل سريع/عادي) يبقى لازم.

> `service_prices.garment_type_id` nullable لدعم `unit=kg` — السعر موحد بالكيلو، أو `unit=piece` مع سعر حسب نوع القطعة. UNIQUE في MySQL بيتعامل مع NULL بحذر، لازم validation للتكرار.

## Orders

| جدول | أعمدة أساسية |
|---|---|
| `orders` | order_number (unique, يتولد بعد insert مثل "CL-{id}"), customer_id, laundry_id, status (enum 12 حالة), pickup_address_id, delivery_address_id, pickup_zone_id, delivery_zone_id, pickup_scheduled_at, delivery_scheduled_at, estimated_total, final_total, pickup_fee, delivery_fee, extra_fee, offer_id, offer_discount, points_discount, subtotal, total, payment_method, payment_status, notes, timeline_at, softDeletes |
| `order_items` | order_id, service_id, garment_type_id, name_ar, name_en, quantity, unit, unit_price, notes, weight_kg? — snapshots كاملة |
| `order_extras` | order_id, laundry_extra_id, name_ar, name_en, price, pricing_unit, quantity — الإضافات على مستوى الطلب (تعطير +3 ر.س) |
| `order_status_history` | order_id, from_status, to_status, actor_type, actor_id, note, created_at |
| `order_pickups` | order_id, driver_id, received_at, pieces_count, weight_kg, pickup_code, photos json, condition_notes |
| `order_deliveries` | order_id, driver_id, delivered_at, otp_verified / signature_url, photos |
| `laundry_order_notes` | order_id, staff_id, internal_notes, price_adjustment?, final_price, adjustment_reason |
| `laundry_cycles` | order_id, stage (received/inspecting/washing/ironing/packing/ready), staff_id, at |
| `offer_redemptions` | offer_id, user_id, order_id, redeemed_at — لمنع استخدام نفس العرض مرتين |

> Snapshots في orders: `pickup_fee`, `delivery_fee`, `extra_fee`, `offer_discount`, `points_discount`, `total` تنسخ وقت الطلب عشان تغييرات الأسعار لاحقاً ما تكسرش الطلبات القديمة.
> `pickup_zone_id` و`delivery_zone_id` منفصلين لأن الاستلام والتسليم ممكن يكونوا في منطقتين مختلفتين.
> `driver_id` مش في `orders` — السائقين في `driver_assignments` (الخطوة 4).

> ملاحظات التنفيذ:
> - التحقيق وقت الإنشاء: المغسلة تغطي منطقة الاستلام والتسليم (`laundry_zones`)، `approved` و`is_open`، الحد الأدنى `min_order_amount`، العرض صالح ولم يتجاوز `usage_limit` والعميل ما استخدمهوش قبل كده (`offer_redemptions`) — كل ده داخل transaction مع `lockForUpdate` على العرض.
> - `estimated_total` (وقت الطلب) و`final_total` (بعد وزن المغسلة) — الفرق يتسجل في `laundry_order_notes` مع السبب. السؤال المفتوح: الفرق بين التقديري والنهائي — يحصل أو يترد تلقائياً؟ ولا موافقة العميل؟
> - الدفع قبل الإنشاء: الطلب يتنشأ بحالة `pending_payment` داخلياً ويتحول لـ `created` بعد تأكيد الـ webhook — لأن مفيش بوابة دفع atomic. `payment_status` مستقل عن الـ 12 حالة.
> - `cancelled` و`returned` حالات إدارية خارج الـ 12 حالة — في `order_status_history` مع `cancelled_by` و`cancel_reason`.
> - Indexes: `(customer_id, status)`, `(laundry_id, status)`, `created_at`, unique على `order_number`.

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
- **الدفع**: أونلاين عبر بوابة الدفع عند إنشاء الطلب — الطلب يتنشأ بحالة `pending_payment` داخلياً ويتحول لـ `created` بعد تأكيد الـ webhook. لو الدفع فشل، الطلب ما يتحولش.
- **التسعير**: نموذج متعدد — **السائق**: أجر بالكيلو + المسافة لكل رحلة، **المغسلة**: سعر بالقطعة. `order_items` محتاج `weight_kg` + `distance_km` + `piece_count` عشان نحسب مستحقات كل طرف.
- **الفرق بين التقديري والنهائي**: يُسجل في `laundry_order_notes` مع السبب. التصرف (حصيل/رد) يعتمد على قرار العميل (سؤال #19 في 07-open-questions).
