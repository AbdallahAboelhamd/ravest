# 04 — تصميم قاعدة البيانات (Draft)

> مسودة أولية — هتتعدل مع التطوير. كل الجداول `id` bigint + `timestamps` + `softDeletes` حيث يلزم. دعم i18n عبر `name_en`/`name_ar` أو جدول ترجمات.

## Identity & Users

| جدول | أعمدة أساسية |
|---|---|
| `users` | id, name, email (unique), email_verified_at, phone (nullable unique), password, avatar, locale, status (active|pending|suspended), notification_preferences (json), timestamps, softDeletes — Spatie roles هي المصدر الوحيد للحقيقة، مش `type` |
| `roles` / `permissions` / `model_has_roles` | Spatie Permission — الأدوار: customer, driver, laundry_owner, laundry_staff, admin, admin_staff |
| `otp_codes` | id, email, purpose (register|reset_password|verify_email|login), code_hash, expires_at, attempts, consumed_at, ip, created_at, INDEX(email, purpose) — الكود يُخزن hashed |
| `devices` | id, user_id, fcm_token (unique), platform (ios|android|web), device_id, last_used_at — upsert على login، delete على logout |
| `addresses` | id, user_id, label (home|work|other), line1, line2, city, district, lat, lng, is_default, service_zone_id (nullable, يحسب عند الحفظ: أقرب zone داخل radius), softDeletes |
| `user_profiles` | ❌ ملغي — الحقول الفعلية قليلة (name, avatar, locale) موجودة في `users` مباشرة. الحقول الخاصة بالسائق في `drivers` و`driver_documents`. |

## Catalog

| جدول | أعمدة أساسية |
|---|---|
| `laundries` | owner_id, name_ar/en, slug (unique), logo, phone, email, address_line, lat, lng, working_hours (json), is_open, status (pending/approved/rejected/suspended), rating_avg, rating_count, softDeletes |
| `laundry_staff` | laundry_id, user_id, role (manager|staff), permissions (json, null=full), UNIQUE(laundry_id, user_id) |
| `service_zones` | city, district, center_lat, center_lng, radius_km, pickup_fee, delivery_fee, polygon (json nullable, GeoJSON لاحقاً), is_active |
| `laundry_zones` | laundry_id, service_zone_id, extra_fee, UNIQUE(laundry_id, service_zone_id) |
| `categories` | name_ar/en, icon, sort_order, is_active |
| `services` | laundry_id, category_id, name_ar/en, unit (piece|kg|order), min_order_amount, sort_order, is_active, softDeletes |
| `garment_types` | name_ar/en, icon, sort_order, is_active |
| `service_prices` | laundry_id, service_id, garment_type_id (nullable), price, is_active, UNIQUE(service_id, garment_type_id) — Form Request يتأكد service.laundry_id == laundry_id |
| `laundry_extras` | laundry_id, name_ar/en, price, pricing_unit (per_order|per_piece), is_active |
| `offers` | laundry_id, name_ar/en, discount_type (percent|fixed), value, code (nullable), starts_at, ends_at, usage_limit, used_count, per_user_limit (default 1), is_active |

> ملاحظات التنفيذ:
> - `service_prices.laundry_id` مكرر — `service_id` يوصل للمغسلة، بس محفوظ للـ queries السريعة. Form Request لازم يتأكد `service.laundry_id == laundry_id`.
> - `garment_type_id` nullable: لو `unit=kg`، السعر موحد بالكيلو وغير مرتبط بنوع القطعة. لو `unit=piece`، السعر حسب النوع. UNIQUE مع NULL بيتعامل بحذر في MySQL — لازم validation يدوي للتكرار.
> - `services.name` مش لازم يكرر `categories.name` — لو الخدمة مجرد تصنيف (غسيل/كي) ممكن نكتفي بـ `categories` + `service_prices`. لو فيه تمييز فعلي (غسيل سريع/عادي) يبقى لازم.

> `service_prices.garment_type_id` nullable لدعم `unit=kg` — السعر موحد بالكيلو، أو `unit=piece` مع سعر حسب نوع القطعة. UNIQUE في MySQL بيتعامل مع NULL بحذر، لازم validation للتكرار.

## Orders

| جدول | أعمدة أساسية |
|---|---|
| `orders` | order_number (unique, nullable at insert then filled), customer_id, laundry_id, status (pending_payment + 12 حالة + cancelled + returned), pickup_address_id (nullable), delivery_address_id (nullable), pickup_zone_id (nullable), delivery_zone_id (nullable), pickup_address_snapshot (json), delivery_address_snapshot (json), contact_phone (nullable), pickup_scheduled_at, delivery_scheduled_at, estimated_ready_at (nullable), is_urgent, **platform_fee** (snapshot — يحدده سوبر أدمن، افتراض 3 ر.س), **cash_amount_due** (إجمالي الكاش = غسيل + أجرة المشوارين), **platform_fee_paid_at** (nullable), estimated_total (= cash_amount_due practically), final_total (nullable — كاش), items_subtotal, extras_total, pickup_fee, delivery_fee, extra_fee, vat_amount (nullable), offer_id (nullable), offer_discount, points_discount, total (= cash_amount_due), **payment_status** (pending|paid|refunded — لحالة رسوم المنصة فقط), paid_at (nullable), payment_expires_at (nullable), placed_at, accepted_at (nullable), completed_at (nullable), cancelled_at (nullable), cancelled_by_role (nullable), cancel_reason (nullable), status_changed_at, customer_confirmed_at (nullable), idempotency_key (unique with customer_id), pickup_code (encrypted), delivery_code (encrypted), notes — **نموذج الكاش: مفيش تحصيل أونلاين لمبلغ الطلب، الفرق بعد الوزن كاش بين العميل والمغسلة** |
| `order_items` | order_id, service_id, garment_type_id (nullable), garment_name_ar (snapshot), garment_name_en (snapshot), name_ar (snapshot), name_en (snapshot), quantity, actual_quantity, unit, unit_price (snapshot), line_total, notes, weight_kg (nullable), actual_weight_kg (nullable) |
| `order_extras` | order_id, laundry_extra_id, name_ar (snapshot), name_en (snapshot), price (snapshot), pricing_unit, quantity |
| `order_status_history` | order_id, from_status (nullable), to_status, actor_role (customer|driver|laundry_staff|admin|system), actor_user_id (nullable), note, created_at |
| `order_pickups` | order_id, driver_assignment_id (nullable), received_at (nullable), pieces_count (nullable), weight_kg (nullable), handed_to_laundry_at (nullable), laundry_received_at (nullable), laundry_received_by (nullable, staff user), code_attempts (default 0), photos (json), condition_notes (nullable), UNIQUE(order_id) — الانتقال لـ `picked_up` يحصل عند تأكيد المغسلة (laundry_received_at)، مش السائق |
| `order_deliveries` | order_id, driver_assignment_id (nullable), delivered_at (nullable), verified_at (nullable), signature_url (nullable), code_attempts (default 0), photos (json), UNIQUE(order_id) |
| `order_price_adjustments` | order_id, staff_id (nullable), old_total, new_total, reason, status (pending_customer|approved|rejected|auto_approved), decided_at (nullable), created_at |
| `laundry_order_notes` | order_id, staff_id (nullable), note, created_at |
| `laundry_cycles` | order_id, stage (received|inspecting|washing|ironing|packing|ready), staff_id (nullable), started_at, ended_at (nullable) |
| `offer_redemptions` | offer_id, user_id, order_id, redeemed_at, released_at (nullable) — UNIQUE(offer_id, user_id, order_id). التحقق من `offers.per_user_limit` داخل transaction. لو الطلب اتلغى، `released_at` يُضبط و`used_count` يرجع. |

> Snapshots كاملة: الأسعار والرسوم والـ addresses تنسخ وقت الطلب — التغييرات اللاحقة ما تكسرش الطلبات القديمة.
> `pickup_zone_id` و`delivery_zone_id` منفصلين لأن الاستلام والتسليم ممكن يكونوا في منطقتين مختلفتين.
> `driver_id` مش في `orders` — السائقين في `driver_assignments` (الخطوة 4). `order_pickups/deliveries` تشير لـ `driver_assignment_id`.
> مفيش `softDeletes` على `orders` — الطلبات سجلات مالية، ما تتحذفش.

> ملاحظات التنفيذ:
> - قاعدة الإلغاء: مسموح في الحالات 1-4 فقط (`created` → `awaiting_pickup_driver`). ممنوع من `pickup_in_transit` (بعد تأكيد السائق للاستلام). التحقق server-side داخل transaction مع `lockForUpdate`.
> - إلغاء العميل بعد قبول السائق: يُلغي `driver_assignments` تلقائياً مع `status = cancelled` و`cancel_reason = order_cancelled`. `driver_compensable` يُقرر حسب سياسة العميل (سؤال #21).
> - Race condition: الإلغاء من العميل وتأكيد الاستلام من السائق يتنفذوا داخل transaction مع `lockForUpdate` على الطلب — أول واحد ينجح والتاني يرجّع رفض واضح.
> - `pending_payment` حالة داخلية — العميل مايشوفش الطلب كفعّال في "طلباتي". cron يلغي الطلبات غير المدفوعة بعد `payment_expires_at`.
> - التحقيق وقت الإنشاء: المغسلة تغطي منطقة الاستلام والتسليم (`laundry_zones`)، `approved` و`is_open`، الحد الأدنى `min_order_amount`، العرض صالح ولم يتجاوز `usage_limit` والعميل ما استخدمهوش قبل كده (`offer_redemptions` + `offers.per_user_limit`) — كل ده داخل transaction مع `lockForUpdate`.
> - `estimated_total` (وقت الطلب) و`final_total` (بعد وزن المغسلة) — الفرق يُسجل في `order_price_adjustments` بحالة وينتظر موافقة/تحصيل حسب السياسة.
> - الدفع: يتحصّل المبلغ التقديري كامل وقت الطلب، والفرق بعد كده كـ عملية منفصلة في `payments` (type: charge | adjustment | refund).
> - الضريبة (VAT): الأسعار شاملة الضريبة (افتراض) — لو القرار تاني نضيف `vat_amount` وحسابات ZATCA لاحقاً.
> - `idempotency_key` unique مع `customer_id` عشان إعادة المحاولة من الموبايل ما تكرّرش الطلب.
> - Indexes: `(customer_id, status)`, `(laundry_id, status)`, `(status, created_at)`, `(pickup_zone_id, status)`, `(payment_status)`, unique على `order_number`، unique على `(customer_id, idempotency_key)`.

## Logistics (Drivers)

| جدول | أعمدة أساسية |
|---|---|
| `drivers` | user_id (unique), vehicle_type (motorcycle|car|van), plate_number, availability (online|offline), status (pending|approved|suspended|rejected), last_lat (nullable), last_lng (nullable), last_seen_at (nullable), rating_avg, rating_count, softDeletes |
| `driver_documents` | driver_id, type (national_id|license|vehicle_registration|insurance), file_path (private disk), status (pending|approved|rejected), reviewed_by (nullable), reviewed_at (nullable), expires_at (nullable), rejection_reason (nullable), UNIQUE(driver_id, type, is_current) |
| `driver_job_offers` | order_id, driver_id, leg (pickup|delivery), status (sent|accepted|rejected|expired), sent_at, responded_at (nullable), expires_at, UNIQUE(order_id, leg, driver_id) |
| `driver_assignments` | order_id, driver_id, leg (pickup|delivery), status (assigned|en_route|arrived|completed|cancelled|rejected|expired), is_active (nullable, 1 للتعيين الفعّال), assigned_by (auto|manual), assigned_by_user_id (nullable), offer_id (nullable), assigned_at, started_at (nullable), arrived_at (nullable), completed_at (nullable), cancelled_at (nullable), cancelled_by_role (nullable), cancel_reason (nullable), driver_compensable (nullable, للإلغاءات من العميل بعد قبول السائق), fee_snapshot (pickup_fee أو delivery_fee حسب الـ leg), extra_fee_snapshot, rate_per_kg (من settings مع override بالمنطقة لاحقاً), rate_per_km (من settings مع override بالمنطقة لاحقاً), distance_km (مسافة الرحلة نفسها، تحسب مرة وتتعاد استخدامها عند reassign), distance_source (google|haversine_fallback), weight_kg (nullable, يُنسخ وقت الإنجاز من order_pickups أو مجموع actual_weight_kg), earned_amount (nullable), earned_calculated_at (nullable), UNIQUE(order_id, leg, is_active) |
| `driver_locations` | driver_id, driver_assignment_id (nullable), lat (decimal 10,7), lng (decimal 10,7), recorded_at — التاريخي يُكتب فقط وقت مهمة نشطة بفاصل 30-60 ثانية، retention 7 أيام، حذف دوري بـ scheduled command، INDEX(driver_id, recorded_at) |

> `drivers.busy` محسوبة من وجود assignment نشط، مش يدوية. السائق يختار `online|offline` بس، وما يقدرش يروح `online` إلا لو `status = approved` وكل المستندات المطلوبة `approved` وغير منتهية.
> `driver_documents.file_path` على private disk — signed URL تُولّد وقت الطلب فقط.
> للبحث عن أقرب سائق: bounding box على `drivers(last_lat, last_lng)` ثم haversine على النتيجة القليلة — Hostinger shared كافي بهذا الأسلوب (الاحتفاظ بالموقع الحالي فقط + التاريخي throttled).
> افتراض التوزيع: broadcast لأقرب N سائق متاحين في المنطقة، وأول من يقبل ياخدها (atomic update). مع cron على shared، انتهاء العروض بيتعالج بـ scheduled command كل دقيقة.

## Billing & Commissions

| جدول | أعمدة أساسية |
|---|---|
| `payments` | order_id (nullable), user_id (nullable), type (charge|refund — رسوم المنصة فقط في نموذج الكاش), gateway (string nullable), gateway_ref (unique nullable), parent_payment_id (nullable), amount (= platform_fee), refunded_amount (nullable), currency (SAR), status (pending|paid|failed), paid_at (nullable), refunded_at (nullable), failure_reason (nullable), metadata (json) |
| `payment_webhook_events` | gateway, event_id, payload (json), received_at, processed_at (nullable), status (pending|processed|failed), UNIQUE(gateway, event_id) |
| `order_settlements` | order_id (unique), status (pending|settled|reversed), settled_at (nullable), **platform_fee_collected**, **cash_amount_due**, **cash_collected**, **cash_handed_to_laundry**, **laundry_price**, **pickup_trip_fee_paid**, **delivery_trip_fee_paid**, points_discount_borne_by_platform, **platform_net** (= platform_fee_collected — إيراد المنصة الوحيد) — سجل تدفق مالي مش توزيع محافظ |
| `wallets` | owner_type (driver|laundry|platform), owner_id, pending_balance, available_balance, currency (SAR), last_activity_at, UNIQUE(owner_type, owner_id) — للمنصة أساساً (إيراد الرسوم + عمولات مستقبلية)، مفيش محافظ أرباح طلبات |
| `wallet_transactions` | wallet_id, payment_id (nullable), amount, type (credit|debit), reason (settlement|payout|refund_clawback|adjustment), reference_type (order|payout|commission), reference_id (NOT NULL), balance_after, available_at (nullable), created_at, UNIQUE(wallet_id, reference_type, reference_id, reason) — قيود من platform_fee فقط |
| `payout_accounts` | owner_type (driver|laundry), owner_id, type (iban|bank_account), account_number (encrypted), bank_name (nullable), account_holder_name (encrypted), iban_last4, iban_hash, currency (SAR), is_default, is_verified, verified_at (nullable), verified_by (nullable), UNIQUE(owner_type, owner_id, is_current) |
| `commissions` | scope (platform|laundry|category), type (percent|fixed), value, category_id (nullable), laundry_id (nullable), effective_from, effective_to (nullable), is_active — **معلّق: نموذج الكاش بقى برسوم ثابتة، النسبة محتاجة قرار** |
| `payouts` | wallet_id, payout_account_id, payout_account_snapshot (json), payee_type (driver|laundry), payee_id, amount, currency (SAR), status (pending|processing|paid|failed|cancelled), requested_at, requested_by, processed_at (nullable), processed_by (nullable), reference (nullable), failure_reason (nullable), batch_reference (nullable) |
| `invoices` | order_id (nullable), laundry_id (nullable), type (customer|laundry_commission), invoice_number (unique from sequence), subtotal, vat_amount (nullable), total, status (draft|issued|paid|cancelled), issued_at (nullable), paid_at (nullable), zatca_uuid (nullable), zatca_qr (nullable), metadata (json) |

> **نموذج الكاش (v0.2)**: `payments` للـ platform_fee فقط. `order_settlements` بقى سجل تدفق مالي (cash milestones + platform fee). مفيش قيود محافظ لأرباح سائقين/مغاسل — أجور المشاوير بتتسدد كاش من المغسلة للسائق. `wallet_transactions` بتتولد من `platform_fee` فقط.
> `wallets.pending_balance` و`available_balance` — الأرباح تدخل pending وتتحول available بعد فترة. كل قيد مع `lockForUpdate` على المحفظة داخل transaction.
> `wallet_transactions` للفلوس فقط — النقاط لها ledger منفصل في الخطوة 6.
> `commissions` معلّق — `platform.fee` (ثابت يحدده السوبر أدمن) هو إيراد المنصة حالياً.
> `invoices.invoice_number` من sequence بقفل عشان بدون فجوات. VAT شاملة (افتراض) — `vat_amount` nullable لاحقاً عند ZATCA.

## Engagement

| جدول | أعمدة أساسية |
|---|---|
| `ratings` | order_id, rater_type (customer|laundry|driver), rater_id, target_type (laundry|driver), target_id, score (1-5), comment, created_at, UNIQUE(order_id, rater_type, target_type) — بعد `delivered` فقط |
| `complaints` | user_id, order_id, category, description, status (pending|investigating|resolved|rejected), resolution (nullable), liability (laundry|driver|platform|none), refund_payment_id (nullable), resolved_at (nullable), resolved_by (nullable) |
| `referral_codes` | user_id, code (unique), points_per_use, uses_count, is_active, expires_at (nullable) |
| `referrals` | referrer_id, referred_user_id (unique), referral_code_id, order_id (nullable), status (pending|qualified|rewarded|expired), rewarded_at (nullable) — النقاط تُمنح بعد أول طلب مكتمل ومدفوع للمحال |
| `point_transactions` | user_id, points (+earn/-redeem), reason (referral_use|order_discount|expiry|admin_adjustment), reference_type (order|referral), reference_id (nullable), balance_after, expires_at (nullable), created_at, UNIQUE(reason, reference_type, reference_id) — منع الرصيد السالب |
| `faqs` | category, question_ar, question_en, answer_ar, answer_en, sort_order, is_active — محتوى ثابت للدعم |
| `policies` | slug (unique), title_ar, title_en, content_ar, content_en, version, effective_from, is_current — الشروط والخصوصية والسياسات |
| `support_tickets` | user_id, subject, category, status (open|in_progress|resolved|closed), priority (low|medium|high|urgent), created_by, resolved_at (nullable), resolved_by (nullable) |
| `support_messages` | support_ticket_id, sender_type (user|admin), sender_id, message, attachments (json), created_at |

> افتراضات الخطوة 6:
> - منع تلاعب الإحالات: `UNIQUE(referred_user_id)` — العميل الجديد يستخدم كود واحد بس، منع إحالة النفس. النقاط تُمنح بعد أول طلب مكتمل ومدفوع للمحال.
> - `point_transactions`: ledger بـ `UNIQUE` على (reason, reference_type, reference_id) ومنع الرصيد السالب. انتهاء النقاط لو العميل عايز (قرار لاحق).
> - التقييم: مرة لكل (order، rater، target)، بعد `delivered` فقط، و`rating_avg` يتحدث بـ job.
> - الشكاوى والدعم: `complaints` للطلبات، و`support_tickets` + `support_messages` للدعم العام. محتوى ثابت (FAQ والسياسات) في `faqs` و`policies` بنسخ ولغتين.
> - ربط الشكوى بالاسترداد (`refund_payment_id`) وتحمل التكلفة (`liability`).

## Platform Settings (Admin)

| جدول | أعمدة أساسية |
|---|---|
| `settings` | key (unique), value (json), type (string|number|boolean|json), group (general|commission|driver|laundry|payment|rating|support), description (nullable), unit (nullable), is_public, updated_by (nullable), timestamps — cast حسب type، SettingsRegistry بحدود min/max لكل مفتاح، cache بإبطال عند التعديل |
| `audit_logs` | actor_user_id (nullable), actor_role (customer|driver|laundry_staff|admin|admin_staff|system), action (string), subject_type (morph map), subject_id (nullable), old_value (json nullable), new_value (json nullable), request_id (nullable), ip (nullable), user_agent (nullable), created_at — append-only، ممنوع update/delete/softDeletes (no updated_at)، يسجّل الفرق فقط، قائمة hidden للحقول الحساسة، retention 12 شهر، login الناجح مسجل في log عادي مش audit |
| `notifications` | user_id, type, title_ar, title_en, body_ar, body_en, data (json), read_at (nullable), created_at, INDEX(user_id, read_at, created_at) |
| `policy_acceptances` | user_id, policy_id (أو slug + version), accepted_at, ip, UNIQUE(user_id, policy_id) |
| `daily_stats` | date, scope (platform|laundry|zone), scope_id (nullable), orders_count, completed_count, cancelled_count, gmv, platform_commission, driver_earnings, laundry_earnings, UNIQUE(date, scope, scope_id) — تتعبّى بـ scheduled command ليلاً |

> `service_zones` موجودة في الخطوة 2 (Catalog) — الإدارة بتعمل CRUD على نفس الجدول من `/admin/zones`. `polygon` nullable يُضاف لاحقاً لو احتجنا حدود جغرافية دقيقة.
> `audit_logs` جدول مستقل بعلاقة polymorphic على `subject` — `actor_user_id + actor_role` بدل `actor_type/actor_id`.
> `notifications` للإشعارات المخزنة في التطبيقات (FCM push وحده مش بيخزن حاجة).
> `policy_acceptances` لموافقة المستخدم على السياسات (الشروط والخصوصية) — `policies` من الخطوة 6 لازم فيها `version` و`published_at`.
> `daily_stats` جدول تجميع يومي لتقارير الإدارة — يقلل الحمل على جداول الطلبات الحية على shared hosting.
> `settings` keys المطلوبة في `SettingsRegistry`: commission.default, driver.rate_per_kg, driver.rate_per_km, driver.cancel_compensation, payout.min_amount, payout.hold_hours, points.per_sar (100), referral.points_per_use, offer.expiry_minutes, driver_offer.expiry_minutes, laundry.accept_timeout_minutes, payment.pending_expiry_minutes, price_adjustment.auto_approve_threshold_percent, vat.inclusive, vat.rate, otp.length, otp.expiry_minutes, otp.max_attempts, app.min_version_ios, app.min_version_android, app.maintenance_mode, support.hours.

## Order Status Enum (12 حالة — من Figma/PDF)

```php
enum OrderStatus: string {
    case PendingPayment = 'pending_payment';          // داخلي — قبل تأكيد الدفع
    case Created = 'created';                        // 1
    case AwaitingLaundryAccept = 'awaiting_laundry_accept'; // 2
    case LaundryAccepted = 'laundry_accepted';        // 3
    case AwaitingPickupDriver = 'awaiting_pickup_driver';     // 4
    case PickupInTransit = 'pickup_in_transit';       // 5 — الملابس اتسلّمت من العميل وفي الطريق للمغسلة
    case PickedUp = 'picked_up';                      // 6 — المغسلة استلمت الملابس
    case Washing = 'washing';                         // 7
    case Ironing = 'ironing';                          // 8
    case Ready = 'ready';                             // 9
    case AwaitingDeliveryDriver = 'awaiting_delivery_driver'; // 10
    case OutForDelivery = 'out_for_delivery';          // 11
    case Delivered = 'delivered';                     // 12
    case Cancelled = 'cancelled';                     // إداري — ملغي
    case Returned = 'returned';                       // إداري — مسترجع
}
```

> كل transition لازم يتسجل في `order_status_history` معActor + notification للأطراف المعنية.

### قواعد الحالة المهمة

- **إلغاء العميل**: مسموح فقط في الحالات 1-4 (`created` → `awaiting_pickup_driver`). ممنوع من `pickup_in_transit` (بعد تأكيد السائق للاستلام). التحقق server-side داخل transaction مع `lockForUpdate` عشان لو العميل ضغط إلغاء والسائق ضغط تأكيد استلام في نفس اللحظة، واحد منهم بس ينجح.
- **الدفع**: أونلاين عبر بوابة الدفع عند إنشاء الطلب — الطلب يتنشأ بحالة `pending_payment` داخلياً ويتحول لـ `created` بعد تأكيد الـ webhook. لو الدفع فشل، الطلب ما يتحولش. cron يلغي الطلبات غير المدفوعة بعد `payment_expires_at`.
- **التسعير**: نموذج متعدد — **السائق**: أجر بالكيلو + المسافة لكل رحلة، **المغسلة**: سعر بالقطعة. `order_items` محتاج `weight_kg` + `distance_km` + `piece_count` عشان نحسب مستحقات كل طرف.
- **الفرق بين التقديري والنهائي**: يُسجل في `order_price_adjustments` بحالة وينتظر موافقة/تحصيل حسب السياسة المعلّقة (سؤال #19 في 07-open-questions).
