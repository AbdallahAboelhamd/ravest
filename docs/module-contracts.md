# Module Contracts — عقود التكامل بين الـ Modules

> الإصدار: **0.2 (Cash Model — معتمد)** — 2026-12-01
> ⚠️ **تغيير جوهري عن 0.1**: نموذج الدفع اتقلب من "العميل يدفع كله أونلاين" إلى **"رسوم منصة أونلاين + الباقي كاش للسائق"**. كل الأقسام اللي بتتعارض مع القسم 0.2 هنا تعتبر ملغية. الـ agents لازم يقرأوا ده قبل أي schema work.
> الغرض: مصدر الحقيقة الوحيد للواجهات بين الـ agents (Codex / Mistral) وبين Phase 0.
> ⚠️ = نقطة محتاجة تحقق أو قرار (مجمّعة في القسم 11).

---

## 0.2) نموذج الدفع النقدي (CASH MODEL) — ملزم للكل

### الفلو المالي النهائي (مؤكد من العميل)

```
1. العميل يعمل الطلب → يدفع "رسوم المنصة" أونلاين (مبلغ ثابت يحدده
   سوبر أدمن RAVEST من الـ dashboard — NOT نسبة — افتراضياً 3 ر.س)
2. الفاتورة تظهر للعميل: سعر الغسيل + أجرة مشوار الاستلام + أجرة مشوار التوصيل
   = المبلغ الكاش الإجمالي (مثال: 60 + 5 + 5 = 70)
3. العميل يدفع المبلغ الكاش كاملاً للسائق عند استلام الملابس
4. السائق يسلّم المغسلة سعر الغسيل (60)
5. المغسلة تدفع للسائق أجرة مشوار الاستلام (5) — عند تسليم الملابس/قبول المهمة
6. المغسلة تحتفظ بأجرة مشوار التوصيل (5) حتى يصل سائق التوصيل — أيًا كان السائق
   (نفس السائق أو غيره — الحجز للـ leg مش للسائق)
7. مفيش إلغاء من التطبيق بعد ما السائق يستلم الملابس — العميل يتصل بالمغسلة
   (نفس قاعدة الإلغاء: مسموح حتى awaiting_pickup_driver فقط)
8. فروقات السعر بعد الوزن (مثلاً اتوزن 2kg وطلع 90 بدل 60): العميل يتعامل
   مع المغسلة مباشرة — المنصة ملهاش دعوة بالفرق
```

### أعمدة orders الجديدة/المتغيرة

| العمود | المعنى |
|---|---|
| `platform_fee` | رسوم المنصة snapshot وقت الطلب (من settings `platform.fee` — يحدده السوبر أدمن) |
| `cash_amount_due` | إجمالي الكاش اللي العميل يدفعه للسائق = laundry_total + pickup_fee + delivery_fee + extra_fee + VAT |
| `platform_fee_paid_at` | وقت تأكيد دفع الرسوم أونلاين |
| `cash_collected_at` / `cash_collected_by` | تأكيد السائق لاستلام الكاش من العميل (في order_pickups) |
| `cash_handed_to_laundry_at` | تأكيد المغسلة لاستلام سعر الغسيل |
| `payment_status` | يبقى لحالة **رسوم المنصة فقط**: `pending|paid|refunded` |

### جدول `payments` — اتقلّص نطاقه

- بقى للـ **platform fee فقط**: `type = charge` (الرسوم) أو `refund` (استردادها).
- `amount` = قيمة `orders.platform_fee` — مش قيمة الطلب.
- مفيش `charge` لمبلغ الطلب ولا `adjustment` لفروق الوزن — دي كاش بره المنصة.
- `payment_webhook_events` وidempotency زي ما هما.

### `order_settlements` — اتغير معناه

- مبقاش "توزيع فلوس الطلب على محافظ" — بقى **سجل التدفق المالي**:
  - `platform_fee_collected` (اللي دخل فعلاً أونلاين)
  - `cash_amount_due` / `cash_collected` / `cash_handed_to_laundry`
  - `laundry_price` (60) + `pickup_trip_fee_paid` + `delivery_trip_fee_paid`
  - `platform_net` = `platform_fee_collected` (إيراد المنصة الوحيد من الطلب)
- `wallet_transactions` بتتولد من `platform_fee` فقط (إيراد المنصة) —
  **مفيش قيود محافظ لأرباح سائقين/مغاسل من الطلبات** (دي بتتحاسب كاش فيزيائي).

### `wallets` / `payouts` / `payout_accounts`

- تفضل موجودة بس لاستخدامات المنصة: إيراد الرسوم + أي عمولات/اشتراكات مستقبلية.
- **مفيش محافظ لأرباح الطلبات** — السائق بيخصم رسوم الـ leg (`pickup_fee`/`delivery_fee`)
  من الكاش اللي حصّله من العميل ويسلّم الباقي (`cash_handed_amount`) للمغسلة. لو احتجنا تسوية عمولات % مع المغاسل لاحقاً
  → تتضاف كـ `commissions` على اشتراك/فاتورة منفصلة (معلّق — القسم 11).

### `driver_assignments` — أجرته بقت كاش

- `earned_amount` → يتفسر كـ **أجرة المشوار الكاشية** (`trip_fee_snapshot` =
  رسوم المنطقة للـ leg: `pickup_fee` للاستلام / `delivery_fee` للتوصيل —
  بيتحجزها السائق من الكاش المحصّل والباقي يتسلم للمغسلة كـ `cash_handed_amount`).
- إضافات: `trip_fee_paid_at` + `trip_fee_confirmed_at` — بتتسجل تلقائياً
  عند إتمام الـ leg (الرسوم محسومة من الكاش، مفيش تأكيد يدوي).
- السائق بيأكد كمان استلام الكاش من العميل في `order_pickups`
  (`cash_collected_amount`, `cash_collected_at`).

### `order_price_adjustments` — تسجيل بس، مفيش تحصيل أونلاين

- لسه بتتسجل (old_total/new_total/reason/status) للـ audit والتقارير.
- **مفيش `payments` مرتبطة بالفروق** — الفرق بيتسدد كاش بين العميل والمغسلة.
- `PriceAdjustmentDecided` event لسه بيطلق → A يحدّث `orders.final_total`
  (للتقارير)، بس C **مش** بيعمل charge/refund على فرق السعر.

### `payments` events — اتغيرت

- `PaymentConfirmed` → يتطلق **بس لما رسوم المنصة تتدفع** → الطلب ينتقل
  `pending_payment → created → awaiting_laundry_accept`.
- `RefundIssued` → بس لاسترداد رسوم المنصة (إلغاء قبل استلام السائق للهدوم).
- مفيش `chargeAdjustment` — يتشال من `PaymentService` أو يفضل للـ admin
  adjustments المستقبلية (تحويل لمحفظة مش عميل).

### الإلغاء — نفس القاعدة + فرق واحد

- المسموح: `pending_payment | created | awaiting_laundry_accept |
  laundry_accepted | awaiting_pickup_driver` — زي ما هي.
- لو اتلغى قبل استلام السائق: استرداد **رسوم المنصة** (لو اتدفعت).
- لو العميل دفع الكاش خلاص: **مفيش زرار إلغاء** — يتصل بالمغسلة.
  `cancelled` بعد `pickup_in_transit` = admin intervention بس.

### العروض والنقاط — افتراضات مؤقتة (معلّقة)

- `offers` بتخصم من **المبلغ الكاش** (`cash_amount_due`) — المغسلة بتستلم
  أقل (بتحمل الخصم). `offer_discount` يتسجل عادي.
- `points_discount`: المنصة مش بتمسّ فلوس الطلب — **افتراض**: الخصم بيتحول
  لقيمة رسوم المنصة (يخصم منها)، ولو أكبر من الرسوم يتسجل كـ
  `points_discount_borne_by_platform` في settlement وتتعوّض المغسلة
  عبر تسوية عمولات مستقبلية. ⚠️ محتاج تأكيد عميل.
- `estimated_total`/`final_total` = قيمة **الفاتورة الكاشية** مش المدفوع أونلاين.

### المتغيرات في `settings` (يتحكم فيها سوبر أدمن)

| المفتاح | الافتراضي | الوصف |
|---|---|---|
| `platform.fee` | 3 ر.س | رسوم المنصة لكل طلب — يحددها السوبر أدمن |
| — | — | رسوم السائق = `pickup_fee`/`delivery_fee` بتاعة المنطقة (مش إعداد) |

### المخاطر/الثغرات المقبولة (موثقة)

- المنصة **مش بتحتفظ بأموال الطلبات** — مفيش escrow. إيرادها = الرسوم فقط.
- الكاش بيعدي في إيد السائق/المغسلة — المنصة بتوثّق بالأكديت (تأكيدات في الأب)
  بس مش بتتحكم في الفلوس فعلياً.
- استرداد الكاش في الشكاوى = hors/dehors المنصة (توصية: توثيق في `complaints`).

---

## 1) القواعد الذهبية

1. **الكتابة على جدول = من الـ module المالك فقط** (القسم 2).
2. **التواصل بين الـ modules بطريقتين فقط:**
   - **Event**: حاجة حصلت وغيري ممكن يتفاعل معاها (القسم 6).
   - **Interface** من `app/Contracts`: أطلب فعل وأستنى رد (القسم 5).
3. **القراءة:** علاقات Eloquent للقراءة مسموحة عبر الـ modules (مثلاً `$order->customer`). الكتابة والـ services والـ controllers ممنوع تتستدعى من module تاني.
4. **`orders.status` لا يتغيّر إلا عبر `OrderStateMachine`.** ولا أي كود يكتب في `orders.status` مباشرة.
5. **كل Event** يطبّق `ShouldDispatchAfterCommit`، والـ payload = ids + قيم primitive أو `Money`، مش Eloquent models.
6. **نوعين Listeners (الـ queue على `database` والـ cron بيشغّله كل دقيقة، فالـ queued ممكن يتأخر دقيقة):**
   - **State listener**: بيغيّر حالة النظام (مثلاً تأكيد الدفع ← تحويل الطلب). يتنفذ **sync**.
   - **Side-effect listener**: إشعارات، إحصائيات، استرداد عبر البوابة. يتنفذ **queued** مع retries.
   - **كل listener لازم يكون idempotent** (نفس الـ event مرتين = نفس النتيجة). الـ unique keys في الـ ledgers هي خط الدفاع الأخير.
7. **Interfaces** في `app/Contracts` (مجمّدة). التنفيذ في module المالك. Phase 0 يسجّل `Fake`/`Null` implementation لكل واحدة، وكل module يستبدل الـ binding في `ServiceProvider` الخاص به.
8. **المبالغ** `Money` (bcmath)، ممنوع float. التقريب half-up لخانتين عشريتين.
9. **أي تعديل على العقد** = PR على الملف ده + الـ stubs فقط، بموافقة الـ integrator (القسم 10).

---

## 2) ملكية الجداول والـ Routes

### الجداول

| المالك | الجداول |
|---|---|
| **Phase 0** (Core + Identity) | `users`، جداول Spatie، `personal_access_tokens`، `jobs`/`failed_jobs`/`cache`/`cache_locks`، `otp_codes`، `devices`، `addresses`، `settings`، `audit_logs` |
| **A** (Catalog + Orders) | `categories`، `garment_types`، `service_zones`، `laundries`، `laundry_staff`، `laundry_zones`، `services`، `service_prices`، `laundry_extras`، `offers`، `offer_redemptions`، `orders`، `order_items`، `order_extras`، `order_status_history` |
| **B** (Logistics + LaundryOps) | `drivers`، `driver_documents`، `driver_job_offers`، `driver_assignments`، `driver_locations`، `order_pickups`، `order_deliveries`، `order_price_adjustments`، `laundry_order_notes`، `laundry_cycles` |
| **C** (Billing + Engagement + Admin + Notifications) | `payments`، `payment_webhook_events`، `order_settlements`، `wallets`، `wallet_transactions`، `payout_accounts`، `commissions`، `payouts`، `invoices`، `ratings`، `complaints`، `referral_codes`، `referrals`، `point_transactions`، `faqs`، `policies`، `policy_acceptances`، `support_tickets`، `support_messages`، `notifications`، `daily_stats` |

**أعمدة تتكتب من غير المالك عبر listener عند المالك:**
- `laundries.rating_avg/rating_count` ← A (يسمع `RatingSubmitted`).
- `drivers.rating_avg/rating_count` ← B (يسمع `RatingSubmitted`).
- `orders.final_total/total` و`orders.payment_status` ← A (يسمع `PriceAdjustmentDecided` و`PaymentConfirmed` و`RefundIssued`).
- `addresses.service_zone_id` ← يتحسب عند حفظ العنوان عبر `ZoneResolver` (القسم 5).

### الـ Routes (prefix `/api/v1`)

| المسار | المالك | ملاحظة |
|---|---|---|
| `/auth/*`، `/addresses`، `/auth/devices` | Phase 0 | |
| `/customer/laundries`، `/customer/categories`، `/customer/orders*` (إنشاء، قائمة، تفاصيل، إلغاء، reorder) | A | |
| `/laundry/profile`، `/laundry/services*`، `/laundry/staff`، `/admin/laundries/*`، `/admin/zones`، `/admin/delivery-fees` | A | |
| `/admin/orders` (قائمة، تفاصيل، intervene/cancel) | A | |
| `/driver/*` (profile، documents، jobs، pickup، deliver، location، availability) | B | |
| `/laundry/orders*` (قبول/رفض، schedule، cycle، final-price، receipt) | B | يستدعي `OrderStateMachine` |
| `/admin/drivers/*`، `/admin/orders/{id}/reassign` | B | |
| `/orders/{id}/adjustments/{adj}/approve|reject` (العميل) | B | |
| `/driver/earnings`، `/driver/payouts`، `/laundry/payouts`، `/laundry/reports/*` | C | |
| `/customer/payment-methods`، `/customer/loyalty/*`، `/customer/referrals/*`، `/customer/coupons`، `/orders/{id}/rate`، `/orders/{id}/apply-points` | C | `apply-points` يستدعي `OrderPricingService` |
| `/customer/notifications`، `/customer/support/*`، `/faqs`، `/policies/*` | C | |
| `/admin/users`، `/admin/settings`، `/admin/audit-logs`، `/admin/commissions`، `/admin/payouts`، `/admin/complaints`، `/admin/reports/*` | C | |
| `/webhooks/payments/{gateway}` | C | |

⚠️ ملف `05-api-endpoints.md` بيكتب مسارات العميل من غير prefix، و`03-architecture.md` بيستخدم `/customer/`. هذا العقد يعتمد **`/customer/` prefix**.

---

## 3) Shared Kernel (يتبني في Phase 0، مجمّد)

| العنصر | الوصف |
|---|---|
| `Money` | value object (bcmath): `Money::of('12.50')`, `add`, `sub`, `mul(string)`, `percent(string)`, `isNegative()`, `toString()`. العملة SAR. تقريب half-up لخانتين. |
| `Actor` | `Actor(role: ActorRole, userId: ?int)` + `Actor::system()` |
| `ActorRole` | `customer`، `driver`، `laundry`، `admin`، `system` |
| `UserRole` | الأدوار الأربعة (`customer`، `driver`، `laundry`، `admin`) |
| `OrderStatus` | الـ 15 حالة (القسم 4) |
| `AssignmentLeg` | `pickup`، `delivery` |
| `ApiResponse` + exception handler | `{ data, meta, errors }` |
| `Settings` + `SettingsRegistry` | `Settings::get('key')`، `Settings::money('key')`. كل module يسجّل مفاتيحه (نوع، حدود min/max، unit، `is_public`) من `ServiceProvider`. |
| `Audit::record()` | `Audit::record(string $action, Model|string $subject, ?array $old = null, ?array $new = null)`. append-only، بيشيل الحقول الحساسة تلقائياً، بيسجّل الفرق فقط. |
| `DistanceProvider` | `distance(LatLng $from, LatLng $to): DistanceResult(km, source)` — Google Maps ثم haversine fallback. |
| Module loader | بيحمّل `Modules/*/routes.php` و`ServiceProvider` لكل module تلقائياً. محدش يعدّل `bootstrap/app.php`. |
| Morph map | كل module يسجّل خرائطه في `ServiceProvider` الخاص به، مع `Relation::enforceMorphMap`. |
| Pest arch tests | القسم 9. |

---

## 4) Order State Machine

### الحالات (15)

`pending_payment` (داخلية، قبل تأكيد الدفع) ← **الـ 12 حالة الظاهرة للعميل:**
1 `created` · 2 `awaiting_laundry_accept` · 3 `laundry_accepted` · 4 `awaiting_pickup_driver` · 5 `pickup_in_transit` · 6 `picked_up` · 7 `washing` · 8 `ironing` · 9 `ready` · 10 `awaiting_delivery_driver` · 11 `out_for_delivery` · 12 `delivered`
+ إدارية: `cancelled` · `returned`

### جدول الانتقالات المسموحة

| من ← إلى | من يقدر ينفذ (Actor) | يتنفذ بواسطة | شروط / آثار جانبية |
|---|---|---|---|
| `pending_payment` ← `created` ← `awaiting_laundry_accept` ⚠️ | `system` | A (يسمع `PaymentConfirmed`) | في transaction واحدة، صفّين في `order_status_history`. `placed_at` يتسجل. |
| `pending_payment` ← `cancelled` | `system`، `customer` | A | فشل الدفع أو انتهاء المهلة (`payment.pending_expiry_minutes`) |
| `awaiting_laundry_accept` ← `laundry_accepted` | `laundry` | B (endpoint) ← A (state machine) | `accepted_at` يتسجل |
| `awaiting_laundry_accept` ← `cancelled` | `laundry` (رفض)، `system` (timeout `laundry.accept_timeout_minutes`)، `customer`، `admin` | A | استرداد كامل |
| `laundry_accepted` ← `awaiting_pickup_driver` ⚠️ | `system` | A | تلقائي، وبيشغّل dispatch استلام |
| `awaiting_pickup_driver` ← `pickup_in_transit` | `driver` | B | **لحظة استلام السائق الملابس من العميل.** يتطلب `pickup_code` صحيح (مع `code_attempts` / lockout) |
| `laundry_accepted`/`awaiting_pickup_driver` ← `cancelled` | `customer`، `admin`، `system` | A | قاعدة الإلغاء (تحت) |
| `pickup_in_transit` ← `picked_up` | `laundry` | B ← A | تأكيد المغسلة الاستلام (`laundry_received_at`) |
| `picked_up` ← `washing` | `laundry` | B ← A | مرحلة `inspecting` في `laundry_cycles` **لا** تغيّر حالة الطلب |
| `washing` ← `ironing` / `ready` ⚠️ | `laundry` | B ← A | `ready` مباشرة لو الطلب مفيهوش كي |
| `ironing` ← `ready` | `laundry` | B ← A | |
| `ready` ← `awaiting_delivery_driver` | `system` | A | تلقائي، وبيشغّل dispatch توصيل |
| `awaiting_delivery_driver` ← `out_for_delivery` | `driver` | B ← A | استلام السائق من المغسلة |
| `out_for_delivery` ← `delivered` | `driver` | B ← A | `delivery_code` أو توقيع. يطلق `OrderCompleted` |
| أي حالة قبل `delivered` ← `cancelled` | `admin` فقط (بعد `pickup_in_transit`) | A | تدخل إداري + استرداد/تسوية يدوية ⚠️ |
| `delivered` ← `returned` | `admin` | A | استرجاع بعد شكوى |

### قاعدة إلغاء العميل (server-side)
العميل يلغي **فقط** لو الحالة واحدة من:
`pending_payment` · `created` · `awaiting_laundry_accept` · `laundry_accepted` · `awaiting_pickup_driver`

**ممنوع من لحظة `pickup_in_transit`** (السائق أخد الملابس فعلاً). التحقق داخل transaction مع `lockForUpdate` على صف الطلب، فلو العميل ضغط إلغاء والسائق ضغط تأكيد استلام في نفس اللحظة، واحد بس ينجح والتاني يرجع `409` برسالة واضحة.

### الـ Interface

```php
interface OrderStateMachine
{
    /** يقفل صف الطلب، يتحقق من الجدول أعلاه ومن صلاحية الـ Actor، يكتب order_status_history،
     *  يحدّث status + الـ timestamps، ويطلق OrderStatusChanged بعد الـ commit. */
    public function transition(int $orderId, OrderStatus $to, Actor $actor, ?string $note = null, array $context = []): Order;

    public function can(Order $order, OrderStatus $to, Actor $actor): bool;

    /** إلغاء مع تطبيق قاعدة الإلغاء حسب الـ Actor. يطلق OrderCancelled. */
    public function cancel(int $orderId, Actor $actor, string $reason): Order;
}
// Exceptions: InvalidOrderTransition (422)، OrderCancellationNotAllowed (409)
```

`order_status_history`: `actor_user_id` (nullable) + `actor_role` (`ActorRole`). حقول الإلغاء (`cancelled_at`، `cancelled_by_role`، `cancel_reason`) على `orders` نفسها.

---

## 5) Interfaces (في `app/Contracts`)

كل interface: **المالك** ينفّذها، و**Phase 0** يسجّل Fake لها لحد ما المالك يدمج.

### 5.1 `OrderPricingService` — المالك A
```php
interface OrderPricingService
{
    /** حساب لقطة السعر وقت الطلب (estimated). دالة نقية، لا تكتب في DB. */
    public function quote(PricingInput $input): PricingResult;

    /** تسجيل الكمية/الوزن الفعلي المُرسَل من B (LaundryOps). المنفِّذ يملك الكتابة في
     *  order_items.actual_* — المتصلون لا يكتبون في order_items أبداً. */
    public function recordActuals(int $orderId, array $actuals): void;
    // $actuals: array<int, array{order_item_id: int, actual_quantity?: float|string|null, actual_weight_kg?: float|string|null}>

    /** إعادة الحساب بعد تسجيل الكمية/الوزن الفعلي (يستدعيه B). لا يكتب في orders؛ A يحدّثها عند PriceAdjustmentDecided. */
    public function recalculateFromActuals(int $orderId): PricingResult;
}
// PricingResult: items_subtotal, extras_total, pickup_fee, delivery_fee, extra_fee,
//                offer_discount, points_discount, vat_amount, total, lines[]
```
- `points_discount` بيجي من `LoyaltyPointsService` (5.5)، وسقفه حسب الطلب.
- الأسعار شاملة الضريبة (افتراض معلّق).

### 5.2 `PaymentService` — المالك C
```php
interface PaymentService
{
    /** يفتح عملية دفع للمبلغ التقديري الكامل. يُستدعى بعد commit إنشاء الطلب (pending_payment). */
    public function initiateCharge(int $orderId): PaymentIntent;     // payment_id + بيانات checkout

    /** فرق سعر بعد الوزن (type = adjustment). */
    public function chargeAdjustment(int $orderId, Money $amount, int $adjustmentId): PaymentIntent;

    /** استرداد (كامل أو جزئي). بينفذ عبر queued job، والنتيجة تيجي كـ RefundIssued. */
    public function refund(int $orderId, Money $amount, RefundReason $reason, ?int $complaintId = null): void;
}
```

### 5.3 `PaymentGateway` — داخلي لـ C (البوابة = Apple Pay عبر PSP — يتحدد قبل الإطلاق)
```php
interface PaymentGateway
{
    public function name(): string;
    public function createCharge(ChargeRequest $r): GatewayCharge;
    public function refund(string $gatewayRef, Money $amount): GatewayRefund;
    public function verifyWebhook(Request $req): bool;
    public function parseWebhook(Request $req): GatewayEvent;
}
```
التنفيذ الحالي: `FakeGateway`. التبديل لـ Moyasar/Tap/HyperPay = class جديد + config، بدون أي تغيير في باقي الـ modules.
مفاتيح البوابة في `.env` فقط.

### 5.4 `DriverEarningsCalculator` — المالك B
```php
interface DriverEarningsCalculator
{
    /** earned = weight_kg × rate_per_kg + distance_km × rate_per_km + fee_snapshot + extra_fee_snapshot
     *  (كلها من الـ snapshots المخزنة وقت التعيين). التقريب مرة واحدة في الآخر، half-up. */
    public function calculate(DriverAssignment $assignment): Money;
}
```

### 5.5 `LoyaltyPointsService` — المالك C
```php
interface LoyaltyPointsService
{
    public function balance(int $userId): int;
    /** 100 نقطة = 1 ر.س. بترجع قيمة الخصم الممكنة (بحد أقصى $maxDiscount). */
    public function previewRedemption(int $userId, int $points, Money $maxDiscount): Money;
    /** حجز النقاط لطلب (idempotent لكل order). */
    public function reserve(int $userId, int $orderId, int $points): Money;
    /** إرجاع النقاط عند الإلغاء. */
    public function release(int $orderId): void;
}
```

### 5.6 `CommissionResolver` — المالك C
```php
interface CommissionResolver
{
    /** الأولوية من الأخص للأعم: (laundry + category) ← laundry ← category ← global،
     *  بشرط effective_from <= $at < effective_to. */
    public function resolve(int $laundryId, ?int $categoryId, CarbonInterface $at): CommissionRule;
}
// CommissionRule: type (percent|fixed)، value، amountOn(Money $base): Money
```
⚠️ الأساس: إجمالي خدمات المغسلة بعد خصم عرضها، فقط (حسب العقد المقترح). النسبة الافتراضية 15% معلّقة على العميل.

### 5.7 `SettlementService` — المالك C
```php
interface SettlementService
{
    /** idempotent: ينشئ order_settlements + قيود المحافظ في transaction واحدة. */
    public function settle(int $orderId): OrderSettlement;
    /** قيود عكسية (لا تعديل على القديم). بيسمح برصيد سالب ويتخصم من الدفعة القادمة. */
    public function reverse(int $orderId, string $reason, ?Money $amount = null): void;
}
```

### 5.8 `ZoneResolver` — المالك A
```php
interface ZoneResolver
{
    /** أقرب مركز منطقة داخل نصف القطر. يُستدعى عند حفظ العنوان (Identity) ويتخزن في addresses.service_zone_id. */
    public function resolve(string $lat, string $lng): ?int;
}
```
Phase 0: `NullZoneResolver` بيرجع `null`.

### 5.9 الإشعارات
**لا يوجد interface عام.** كل module يطلق Events، و C يسمعها ويحوّلها لإشعارات (جدول `notifications` + FCM job). ده بيمنع الـ modules من الاعتماد على بعض في الإشعارات.

---

## 6) Events

> الـ namespace: `Modules\<Owner>\Events`. كل الـ payloads ids + primitives + `Money`.

### Identity (Phase 0)
| Event | Payload | Listeners |
|---|---|---|
| `UserRegistered` | `userId`، `referralCode?` | **C** (queued): ينشئ `referral_codes`، ويسجّل `referrals` pending لو فيه كود |

### Orders (A)
| Event | Payload | Listeners |
|---|---|---|
| `OrderPlaced` | `orderId`، `customerId`، `laundryId`، `total` | C (queued): stats |
| `OrderStatusChanged` | `orderId`، `from`، `to`، `actorRole`، `actorUserId` | **B (sync)**: لو `to = awaiting_pickup_driver` أو `awaiting_delivery_driver` يبدأ الـ dispatch. **C (queued)**: إشعارات + `daily_stats` |
| `OrderCancelled` | `orderId`، `fromStatus`، `cancelledByRole`، `reason` | **B (sync)**: يلغي offers/assignments الفعّالة ويحدد `driver_compensable`. **C (queued)**: `PaymentService::refund` + `LoyaltyPointsService::release`. **A (sync)**: يحرر `offer_redemptions` (`released_at`) |
| `OrderCompleted` | `orderId` (عند `delivered`) | **C (queued)**: `SettlementService::settle`، تأهيل الإحالة (أول طلب مكتمل ومدفوع للعميل المُحال)، stats |
| `OrderReturned` | `orderId`، `refundAmount?` | C: `SettlementService::reverse` |
| `LaundryApproved/Rejected/Suspended` | `laundryId` | C (queued): إشعار |

### Logistics / LaundryOps (B)
| Event | Payload | Listeners |
|---|---|---|
| `DriverJobOffered` | `offerId`، `orderId`، `driverId`، `leg`، `expiresAt` | C (queued): push للسائق |
| `DriverAssigned` | `assignmentId`، `orderId`، `driverId`، `leg`، `assignedBy` | C (queued): إشعار للعميل والمغسلة |
| `DriverAssignmentCancelled` | `assignmentId`، `orderId`، `leg`، `reason`، `compensable` | C: قيد تعويض لو `compensable`. B نفسه: إعادة dispatch لو السبب `driver_rejected`/`driver_no_show`/`reassigned` |
| `DriverLegCompleted` | `assignmentId`، `orderId`، `driverId`، `leg`، `earnedAmount` | C: قيد أرباح السائق ⚠️ (D-1) |
| `PriceAdjustmentRequested` | `adjustmentId`، `orderId`، `oldTotal`، `newTotal`، `status` | C (queued): إشعار للعميل لو `pending_customer` |
| `PriceAdjustmentDecided` | `adjustmentId`، `orderId`، `status`، `delta` (موجب/سالب) | **A (sync)**: يحدّث `orders.final_total/total`. **C**: `delta > 0` ← `chargeAdjustment`، `delta < 0` ← `refund` |
| `DriverApproved/Rejected/Suspended` | `driverId` | C (queued): إشعار |

### Billing / Engagement (C)
| Event | Payload | Listeners |
|---|---|---|
| `PaymentConfirmed` | `paymentId`، `orderId`، `type`، `amount` | **A (sync)**: لو `type = charge` والطلب `pending_payment` ← الانتقال لـ `created` ثم `awaiting_laundry_accept`. تحديث `orders.payment_status` |
| `PaymentFailed` | `paymentId`، `orderId`، `type`، `reason` | **A (sync)**: لو `type = charge` ← `cancelled` (system) |
| `RefundIssued` | `paymentId`، `orderId`، `amount` | A (sync): `orders.payment_status` (`refunded`/`partially_refunded`) |
| `OrderSettled` | `orderId`، `settlementId` | C: stats |
| `RatingSubmitted` | `ratingId`، `orderId`، `targetType`، `targetId`، `score` | **A**: `laundries.rating_avg`. **B**: `drivers.rating_avg`. (job منفصل، مش في الـ request) |
| `ComplaintResolved` | `complaintId`، `orderId`، `liability`، `refundAmount` | C: استرداد + `SettlementService::reverse` |
| `PayoutPaid` / `PayoutFailed` | `payoutId`، `payeeType`، `payeeId` | C: إشعار (والفشل يعيد الحجز للمحفظة) |

---

## 7) التدفقات الأساسية (ملخص)

**أ) إنشاء الطلب والدفع**
1. العميل `POST /customer/orders` (+ `idempotency_key`) ← A: تحقق (تغطية المنطقة للعنوانين، المغسلة `approved` و`is_open`، الحد الأدنى، صلاحية العرض بـ `lockForUpdate`) ← `OrderPricingService::quote` ← حفظ الطلب في `pending_payment` ← `OrderPlaced`.
2. بعد الـ commit: `PaymentService::initiateCharge` ← الرد للعميل ببيانات الـ checkout.
3. Webhook البوابة ← C يسجّل في `payment_webhook_events` (unique) ← `PaymentConfirmed` ← A ينقل الطلب (sync).
4. cron في A يلغي طلبات `pending_payment` المنتهية.

**ب) القبول والاستلام**
`laundry accepts` (B endpoint → `OrderStateMachine`) ← تلقائي `awaiting_pickup_driver` ← B يبدأ dispatch (**broadcast لكل السائقين المؤهلين** — approved + online + مستندات معتمدة + بلا مهمة نشطة؛ أول accept يكسب بـ `lockForUpdate` + unique constraint، والباقي يتحول expired) ← `DriverAssigned` ← السائق يؤكد الاستلام بالكود + الكاش ← `pickup_in_transit` ← المغسلة تؤكد ← `picked_up`.

**ج) الغسيل والسعر النهائي**
المغسلة تسجّل الفعلي ← B يستدعي `OrderPricingService::recordActuals` (يكتب `order_items.actual_*` في جهة A) ثم `recalculateFromActuals` ← B ينشئ `order_price_adjustments`: أقل ← `auto_approved` (استرداد)، أعلى ≤ `price_adjustment.auto_approve_threshold_percent` ← `auto_approved` (يتحصّل الفرق)، أعلى من كده ← `pending_customer` (ينتظر العميل) ← `PriceAdjustmentDecided`.

**د) التوصيل والتسوية**
`ready` ← `awaiting_delivery_driver` ← dispatch ← `out_for_delivery` ← `delivered` (كود/توقيع) ← `OrderCompleted` ← C: `SettlementService::settle` ← قيود المحافظ (`available_at` = الآن + `payout.hold_hours`).

---

## 8) الصلاحيات (Permissions)

### Spatie — `guard_name = 'web'` لكل الأدوار والصلاحيات
نفس الـ guard في كل مكان، لتفادي مشكلة عدم تطابق الـ guard مع Sanctum.

**التسمية:** `<resource>.<action>` بحروف صغيرة.

| الصلاحية | الوصف |
|---|---|
| `orders.view` | عرض كل الطلبات |
| `orders.cancel` | إلغاء/تدخل إداري في طلب |
| `orders.reassign` | إعادة تعيين سائق |
| `orders.refund` | استرداد يدوي |
| `laundries.view` · `laundries.approve` · `laundries.manage` | المغاسل |
| `drivers.view` · `drivers.approve` · `drivers.manage` | السائقين |
| `users.view` · `users.manage` · `users.suspend` · `users.force_logout` | المستخدمين — force_logout يلغي tokens + أجهزة (admin فقط) |
| `zones.manage` | المناطق ورسوم التوصيل |
| `commissions.view` · `commissions.edit` | العمولات |
| `payouts.view` · `payouts.mark_paid` | الدفعات |
| `payments.view` · `webhooks.replay` | الدفعات الأونلاين + إعادة معالجة webhook events |
| `complaints.view` · `complaints.manage` | الشكاوى |
| `support.manage` | تذاكر الدعم |
| `settings.view` · `settings.edit` | الإعدادات |
| `reports.view` | التقارير |
| `audit.view` | سجل التدقيق |

- `admin` = كل الصلاحيات (الـ super admin).
- `admin_staff` = subset تشغيلي يومي (`orders.view/cancel/reassign`، `laundries.view/approve`، `drivers.view/approve`، `users.view/suspend`، `payments.view`، `complaints.*`، `support.manage`، `reports.view`، `audit.view`، `settings.view`، `payouts.view`، `commissions.view`) — **بدون** `settings.edit`/`users.manage`/`orders.refund`/`payouts.mark_paid`/`webhooks.replay`/`zones.manage`/`commissions.edit`/`drivers.manage`/`laundries.manage`/`users.force_logout` (تفضل admin فقط).

- الأدوار `customer` و`driver` و`laundry` بدون Spatie permissions — التحقق الفعلي بـ **Policies** (ملكية المورد).

### صلاحيات موظف المغسلة (`laundry_staff.permissions` JSON — مش Spatie)

موظفو المغسلة هم users بدور `laundry` مرتبطين بجدول `laundry_staff` (ربط مغسلة + صلاحيات per-user).
`null` = كاملة. غير كده قائمة من:
`orders.manage` · `services.manage` · `reports.view` · `staff.manage` · `profile.edit`

الـ scoping (المغسلة اللي ينتمي لها) من `laundry_staff` وليس Spatie teams.

---

## 9) Settings Keys (كل module يسجّل مفاتيحه في `SettingsRegistry`)

| المالك | المفتاح | القيمة الافتراضية (⚠️ معلّقة على العميل) |
|---|---|---|
| Phase 0 | `otp.length` / `otp.expiry_minutes` / `otp.max_attempts` / `otp.send_limit` | 6 / 10 / 5 / 3 كل 15 دقيقة |
| Phase 0 | `vat.inclusive` / `vat.rate` | `true` / 15% |
| Phase 0 | `app.min_version.ios` / `.android`، `app.maintenance_mode`، `support.hours` | — |
| A | `laundry.accept_timeout_minutes`، `payment.pending_expiry_minutes` | — |
| B | `driver.cancel_compensation` | `driver.cancel_compensation = 0` |
| B | `driver.offer_expiry_minutes` | 5 دقائق |
| B | `price_adjustment.auto_approve_threshold_percent` | — |
| C | `commission.default` | 15% |
| C | `payout.min_amount` / `payout.hold_hours` | 50 ر.س / 0 |
| C | `points.per_sar` / `referral.points_per_use` | 100 / — |

**ممنوع** تخزين أسرار (مفاتيح البوابة، Brevo، Google Maps، FCM) في `settings`. `.env` فقط.

---

## 10) الاختبارات وبروتوكول التغيير

### Contract tests (`tests/Contracts/`)
- لكل interface اختبار عقدي بيشغّل على **الـ Fake والتنفيذ الحقيقي معاً**. الـ Fake لازم يعدّي نفس الاختبار.
- اختبار تغطية: كل Event في القسم 6 له class موجود وبنفس الـ payload.

### Pest arch tests (في الـ CI)
```php
arch('modules لا تستدعي services أو controllers بعض')
    ->expect('Modules\Orders')->not->toUse(['Modules\Logistics\Services','Modules\Billing\Services', /* ... */]);
arch('الـ events تطبق ShouldDispatchAfterCommit')
    ->expect('Modules\*\Events')->toImplement(ShouldDispatchAfterCommit::class);
arch('لا float للمبالغ')->expect('Modules')->not->toUse('floatval');
```

### بروتوكول تغيير العقد
1. الـ agent بيكتب الطلب في `docs/agents/<X>.md` تحت عنوان `CONTRACT-REQUEST`.
2. الـ integrator يوافق، ويتعمل **PR واحد** يعدّل `module-contracts.md` + الـ interface/event stubs + الـ Fakes + الـ contract tests.
3. كل agent يعمل `rebase` بعد الدمج.
4. ممنوع أي agent يعدّل ملف في `app/Contracts` أو يغيّر payload event داخل PR الميزة.

---

## 11) قرارات مفتوحة (محتاجة تأكيد قبل التنفيذ)

| # | القرار | اقتراحي | يؤثر على |
|---|---|---|---|
| D-1 | **توقيت أرباح السائق:** عند اكتمال كل leg ولا عند اكتمال الطلب؟ Devin كتب إن `order_settlements` هو المصدر الوحيد لقيود المحفظة، والعقد بيقول "فور اكتمال المهمة". | **عند كل leg** (قيد برقم `driver_assignment` كمرجع). السائق ما يستناش أيام، وياخد حقه حتى لو الطلب اتلغى أو اتسترجع بعد الاستلام. `order_settlements` تحتفظ بالقيم للتقارير وحساب `platform_net`. | B، C |
| D-2 | لو العميل **رفض** فرق السعر الأعلى (`pending_customer` ← `rejected`) إيه اللي يحصل؟ | تدخل إداري (علامة على الطلب)، بدون انتقال تلقائي | B، A، C |
| D-3 | الانتقالات التلقائية (`created ← awaiting_laundry_accept`، `laundry_accepted ← awaiting_pickup_driver`، `ready ← awaiting_delivery_driver`) | تلقائية (system) | A، B |
| D-4 | `OrderCompleted` يطلق عند `delivered`، و`customer_confirmed_at` بيتسجل بالكود/التوقيع وليس بخطوة منفصلة من العميل | كما هو | A، C |
| D-5 | إلغاء الإدارة بعد `pickup_in_transit` وسياسة الاسترداد | استرداد يدوي بقرار الإدارة | A، C |
| D-6 | مبلغ الاسترداد عند إلغاء العميل أو رفض المغسلة | استرداد كامل (شامل الرسوم) | C |
| D-7 | أولوية `CommissionResolver` | (laundry+category) ← laundry ← category ← global | C |
| D-8 | محفظة المنصة (`owner_type = platform`) تُنشأ في seeder | نعم | C |
| D-9 | تحويل الأرباح لقابلة للسحب فور الاكتمال (`payout.hold_hours = 0`) | كما في العقد المقترح | C |
| D-10 | **بوابة الدفع** = Apple Pay (عبر PSP — Moyasar/Tap/HyperPay) — 🔴 يتأكد قبل الإطلاق إن الـ PSP شغال على Hostinger shared | `FakeGateway` حالياً | C |

---

## 12) مسؤولية كل agent عن هذا الملف

- **Phase 0**: ينفّذ القسم 3 (Shared Kernel)، ويضيف الـ interfaces والـ events كـ stubs + الـ Fakes + contract tests + arch tests.
- **A**: ينفّذ 5.1 و5.8 والـ state machine (القسم 4)، ويحقق التدفقات أ، ب (جزء A)، د.
- **B**: ينفّذ 5.4 وتوزيع السائقين وعمليات المغسلة والتدفق ج.
- **C**: ينفّذ 5.2 و5.3 و5.5 و5.6 و5.7 وكل ما يخص الإشعارات والتقارير.
