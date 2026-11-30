# Conventions — قواعد وتوافقيات المشروع

> ملف حي — بيتحدث مع كل قرار معماري. آخر تحديث: 2026-11-29

## أنواع البيانات (Data Types)

| النوع | MySQL Type | Laravel Cast | أمثلة |
|---|---|---|---|
| المبالغ المالية | `decimal(10,2)` | `decimal` | الأسعار، العمولات، الأرباح، الدفعات |
| الوزن | `decimal(8,3)` | `decimal` | weight_kg في order_items/driver_assignments |
| المسافة | `decimal(8,2)` | `decimal` | distance_km في driver_assignments |
| الإحداثيات (lat/lng) | `decimal(10,7)` | `decimal` | العناوين، المناطق، تتبع السائقين |
| العملة | `varchar(3)` | `string` | SAR فقط حالياً |
| التواريخ والأوقات | `timestamp` | `datetime` | دائماً مع timezone |
| النصوص القصيرة | `varchar(255)` | `string` | الأسماء، العناوين، الأكواد |
| النصوص الطويلة | `text` | `string` | الوصف، الملاحظات، أسباب الإلغاء |
| البيانات المهيكلة | `json` | `json` | working_hours, metadata, notification_preferences |
| booleans | `tinyint(1)` | `boolean` | is_active, is_open, is_default |

> ممنوع استخدام `float` للمبالغ في PHP — استخدم `bcmath` أو مكتبة money. قاعدة التقريب: half-up على مستوى البند، وبعدين الجمع.

## الوقت (Timezone)

- **التخزين**: UTC في قاعدة البيانات (مثبت في `config/app.php: timezone = UTC`)
- **العرض**: الـ API يرجّع timestamps بصيغة ISO 8601 بإزاحة `+03:00` عشان Flutter يقراها صح
- **القاعدة**: كل الأوقات تُخزن UTC، كل الأوقات تُعرض بإزاحة التوقيت السعودي

## سلوك الحذف (Deletion Behavior)

| نوع الجدول | السلوك | السبب |
|---|---|---|
| مالي (orders, payments, settlements, wallet_transactions) | ❌ لا delete (no soft delete) | سجلات مالية لا تُحذف |
| تاريخي (audit_logs, order_status_history) | ❌ لا delete (append-only) | سجلات تاريخية للـ compliance |
| الكتالوج (laundries, services, garment_types, laundry_extras) | ✅ soft delete | order_items تشير لهم — snapshot في الطلب |
| المستخدمين (users, drivers) | ✅ soft delete + anonymize email | بيانات حساسة — PDPL يتطلب anonymization عند الحذف |
| العناوين (addresses) | ✅ soft delete | قد يُستخدم في طلبات قديمة |
| تابع (order_extras, order_items) | ✅ cascade on delete | بيانات تابعة — لا تُستخدم منفصلة |
| policies | ❌ لا soft delete | الإصدارات الجديدة تُنشأ، القديمة تبقى للمراجعة |

**FK Constraints:**
- افتراضي: `restrictOnDelete` على كل FK مالي أو تاريخي
- `cascadeOnDelete` فقط لبيانات تابعة (order_extras, order_items)
- `order_status_history`: `restrictOnDelete` (append-only، مش cascade)

**Anonymization:**
- عند حذف `users`: تحويل `email` لـ `deleted_{id}@...` anonymized
- عند حذف `phone`: نفس المنطق

## تسمية الـ Enums

كل الـ enums موحدة في ملف واحد: `app/Enums/`

```php
// Status Enums
OrderStatus::class          // pending_payment, created, ..., cancelled, returned
DriverStatus::class         // pending, approved, suspended, rejected
LaundryStatus::class        // pending, approved, rejected, suspended
PaymentStatus::class        // pending, paid, failed, refunded, partially_refunded
PayoutStatus::class         // pending, processing, paid, failed, cancelled
CommissionStatus::class     // (none — is_active flag)
DriverAssignmentStatus::class // assigned, en_route, arrived, completed, cancelled, rejected, expired
DriverJobOfferStatus::class // sent, accepted, rejected, expired
ComplaintStatus::class      // pending, investigating, resolved, rejected
SupportTicketStatus::class  // open, in_progress, resolved, closed
ReferralStatus::class       // pending, qualified, rewarded, expired
InvoiceStatus::class        // draft, issued, paid, cancelled

// Type Enums
DriverVehicleType::class    // motorcycle, car, van
DriverDocumentType::class  // national_id, license, vehicle_registration, insurance
ServiceUnit::class          // piece, kg, order
OfferDiscountType::class    // percent, fixed
LaundryExtraPricingUnit::class // per_order, per_piece
PaymentType::class          // charge, adjustment, refund, partial_refund
CommissionType::class       // percent, fixed
CommissionScope::class      // global, laundry, category
PayoutAccountType::class   // iban, bank_account
WalletTransactionType::class // credit, debit
WalletTransactionReason::class // settlement, payout, refund_clawback, adjustment
PointTransactionReason::class // referral_use, order_discount, expiry, admin_adjustment
RatingsTargetType::class    // laundry, driver
RatingsRaterType::class    // customer
ActorRole::class            // customer, driver, laundry_staff, admin, admin_staff, system
DailyStatsScope::class      // platform, laundry, zone
```

## سياسة الـ Soft Delete + UNIQUE مع nullable

**الجداول اللي فيها `softDeletes`:**
- ✅ `users`
- ✅ `laundries`
- ✅ `services`
- ✅ `garment_types`
- ✅ `laundry_extras`
- ✅ `addresses`
- ✅ `drivers`
- ✅ `driver_documents`
- ✅ `categories`
- ✅ `offers`
- ✅ `faqs`

**الجداول اللي **لا** `softDeletes`:**
- ❌ `orders` (مالي)
- ❌ `order_items` (تابع)
- ❌ `order_extras` (تابع)
- ❌ `order_status_history` (تاريخي)
- ❌ `order_pickups` (تابع)
- ❌ `order_deliveries` (تابع)
- ❌ `order_price_adjustments` (مالي)
- ❌ `laundry_order_notes` (تاريخي)
- ❌ `laundry_cycles` (تاريخي)
- ❌ `offer_redemptions` (تابع)
- ❌ `payments` (مالي)
- ❌ `payment_webhook_events` (تاريخي)
- ❌ `order_settlements` (مالي)
- ❌ `wallets` (مديونية الرصيد تحت audit)
- ❌ `wallet_transactions` (مالي تاريخي)
- ❌ `payout_accounts` (مالي)
- ❌ `payouts` (مالي)
- ❌ `invoices` (مالي)
- ❌ `ratings` (تقييم واحد لكل طلب)
- ❌ `complaints` (شكوى واحدة لكل طلب)
- ❌ `referral_codes` (unique)
- ❌ `referrals` (unique)
- ❌ `point_transactions` (ledger)
- ❌ `notifications` (تاريخي)
- ❌ `policy_acceptances` (تاريخي)
- ❌ `daily_stats` (تجميع)
- ❌ `settings` (key unique + audit — قابل للتعديل)
- ❌ `audit_logs` (append-only)
- ❌ `service_zones` (مرجع)
- ❌ `policies` (إصدارات جديدة، لا soft delete)

**الجداول المكمّلة في التصنيف (12 جدول ناقص):**
- ✅ `service_prices` (تابع للخدمة — مع الخدمة)
- ✅ `laundry_staff` (تابع للمغسلة)
- ✅ `laundry_zones` (تابع — pivot)
- ❌ `devices` (حساس — tokens)
- ❌ `otp_codes` (حساس — codes)
- ❌ `driver_job_offers` (تاريخي)
- ❌ `driver_assignments` (مالي/تاريخي)
- ❌ `commissions` (مرجع)
- ❌ `support_tickets` (تاريخي)
- ❌ `support_messages` (تابع)
- ❌ `settings` (key unique + audit — قابل للتعديل)
- ❌ `audit_logs` (append-only)

**قاعدة UNIQUE مع nullable:**
- `is_current` و`is_active`: القيمة **1 أو NULL فقط، ممنوع 0** — NULL هو اللي بيسمح بالتكرار (الصف القديم 0 والصف الجديد 1 يتعارضوا)
- ينطبق على: `driver_assignments.is_active`, `driver_documents.is_current`, `payout_accounts.is_current`

## الفهرسة (Indexing)

قواعد الفهرسة اللازمة:

1. **كل FK عليه index تلقائي** — Laravel يعمله افتراضيًا
2. **الـ idempotency keys**: `UNIQUE` صريح
   - `orders`: `(customer_id, idempotency_key)`
   - `payment_webhook_events`: `(gateway, event_id)`
   - `wallet_transactions`: `(wallet_id, reference_type, reference_id, reason)`
   - `point_transactions`: `(reason, reference_type, reference_id)`
   - `offer_redemptions`: `(offer_id, user_id, order_id)`
   - `driver_job_offers`: `(order_id, leg, driver_id)`
   - `driver_assignments`: `(order_id, leg, is_active)`
   - `driver_documents`: `(driver_id, type, is_current)`
   - `payout_accounts`: `(owner_type, owner_id, is_current)`
   - `referrals`: `(referred_user_id)`
   - `policy_acceptances`: `(user_id, policy_id)`
   - `daily_stats`: `(date, scope, scope_id)`
   - `ratings`: `(order_id, rater_type, target_type)`
3. **Indexes للأداء**:
   - `orders`: `(customer_id, status)`, `(laundry_id, status)`, `(status, created_at)`, `(pickup_zone_id, status)`, `(payment_status)`
   - `drivers`: `(availability, last_seen_at)`, `(status)`
   - `driver_locations`: `(driver_id, recorded_at)`
   - `notifications`: `(user_id, read_at, created_at)`
   - `audit_logs`: `(actor_user_id, actor_role, created_at)`, `(subject_type, subject_id, created_at)`
   - `wallet_transactions`: `(wallet_id, created_at)`
   - `payments`: `(order_id)`, `(user_id, status)`
   - `payouts`: `(wallet_id, status)` (بدل payee_type/payee_id)
   - `invoices`: `(invoice_number)`

## Morph Maps

تُعرّف في `ServiceProvider` لكل module مع `Relation::enforceMorphMap`:

```php
// في كل module's ServiceProvider
Relation::morphMap([
    'order' => Order::class,
    'user' => User::class,
    'laundry' => Laundry::class,
    'driver' => Driver::class,
    'service' => Service::class,
    'payment' => Payment::class,
    'payout' => Payout::class,
    'commission' => Commission::class,
    'setting' => Setting::class,
], enforceMorphMap);
```

## Hidden Fields in Audit Logs

قائمة الحقول الحساسة اللي ما يُسجلش في `old_value/new_value`:
- `password`
- `otp_codes.code_hash`
- `orders.pickup_code`, `orders.delivery_code`
- `devices.fcm_token`
- `payout_accounts.account_number`, `payout_accounts.account_holder_name`, `iban_hash`, `file_path`
- `payments.gateway_ref` (لأسباب أمنية، الـ reference كافي)
- أي token أو secret
- مفاتيح البوابة، Brevo، Google Maps (ممنوع تخزينهم في `settings`، لازم في `.env` فقط)

## Cache Strategy

- `settings`: كاش بـ key `settings:all` مع expiration 5 دقائق — يت invalidated عند أي تعديل (key unique + audit log، مش append-only)
- `service_prices`: لا كاش — قراءة مباشرة من الـ DB
- `driver_locations`: لا كاش — قراءة مباشرة مع bounding box
- `translations`: لا كاش — Laravel localization مدمج
- على Hostinger shared: queue و cache و locks على database (مفيش Redis)

## Validation & Authorization

- كل endpoint: Form Request (validation)
- كل sensitive action: Policy/Gate (authorization)
- OTP endpoints: rate limit على `(email + IP)` — **3 إرسال كل 15 دقيقة** بـ `RateLimiter::for` مسمّى
- Login endpoints: rate limit على IP — **5 محاولات في الدقيقة**
- Public APIs: rate limit (throttle:60,1)

## Naming Conventions

- **Migrations**: `create_{table}_table`, `add_{column}_to_{table}_table`, `drop_{column}_from_{table}_table`
- **Models**: Singular PascalCase (`Order`, `Laundry`, `Driver`)
- **Controllers**: Singular PascalCase (`OrderController`, `LaundryController`) — Laravel convention
- **API Resources**: `{Model}Resource` (`OrderResource`, `LaundryResource`)
- **Form Requests**: `{Action}{Model}Request` (`CreateOrderRequest`, `UpdateLaundryRequest`)
- **Jobs**: `{Action}{Model}Job` (`ProcessPaymentJob`, `SendNotificationJob`)
- **Commands**: `{Action}:{Resource}` (`payments:process-webhook`, `stats:daily`)
- **Branch names**: `feature/{short-name}`, `fix/{short-name}`, `refactor/{short-name}`

## Git Commit Messages

```
{type}: {short description}

{optional detailed explanation}
```

Types:
- `feat`: feature جديد
- `fix`: bug fix
- `refactor`: refactor بدون تغيير وظيفي
- `docs`: توثيق
- `test`: tests
- `chore`: maintenance
