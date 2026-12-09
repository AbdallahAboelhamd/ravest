# API Contracts — مرجع الـ endpoints

> كل الـ endpoints تحت `/api/v1`. المصادقة: `Authorization: Bearer {sanctum_token}` ما عداEndpoints العامة والـ webhooks.
> الأخطاء: `422` validation · `401` unauthenticated · `403` forbidden · `404` not found · `429` rate limited.
> الاستجابات المغلّفة بـ `data` salvo error payloads from Form Requests.
> آخر تحديث: 2026-12-01 — Phase 0→5 merged.

---

## 1. Auth & Identity — `Modules/Identity`

| Method | Endpoint | Auth | الوظيفة |
|---|---|---|---|
| POST | `/auth/otp/send` | — | يبعت كود OTP إيميل |
| POST | `/auth/register` | — | تسجيل عميل جديد |
| POST | `/auth/login` | — | دخول → Sanctum token |
| POST | `/auth/password/forgot` | — | OTP استعادة بباسورد |
| POST | `/auth/password/reset` | — | تنفيذ الاستعادة |
| POST | `/auth/logout` | ✅ | إبطال التوكن الحالي |
| GET/PATCH | `/auth/me` | ✅ | الملف الشخصي |
| POST | `/auth/email/change` | ✅ | طلب تغيير الإيميل — OTP يتبعت على **الجديد** (`email_change`) → audit عند التأكيد |
| POST | `/auth/email/change/confirm` | ✅ | `{otp_code}` — يثبّت الإيميل الجديد + يعلّمه verified → audit |
| POST/DELETE | `/auth/devices` | ✅ | تسجيل/حذف FCM token |
| GET/POST | `/addresses` | ✅ | قائمة/إنشاء عناوين |
| PATCH/DELETE | `/addresses/{address}` | ✅ | تعديل/حذف (مالك فقط) |

### `POST /auth/otp/send`
```json
{ "email": "user@example.com", "purpose": "register|password_reset" }
```
Rate limit: 3 محاولات / 15 دقيقة لكل email+IP.

### `POST /auth/register`
```json
{
  "name": "...", "email": "...", "password": "...", "password_confirmation": "...",
  "phone": "...", "locale": "ar|en", "otp_code": "123456"
}
```
→ `201 { data: { user, token, token_type: "Bearer", message } }`

### `POST /auth/login`
```json
{ "email": "...", "password": "...", "device_name": "..." }
```
→ `{ data: { user, token, token_type } }` — 5 محاولات/دقيقة.

### `POST /auth/password/forgot` → `{ email }`
### `POST /auth/password/reset` → `{ email, otp_code, password, password_confirmation }`

### `PATCH /auth/me`
`{ name?, phone?, gender?, locale?, avatar?, city?, district?, lat?, lng? }` (some/nullable) — المستخدم يصلّح بياناته بنفسه؛ **الأدمن ميقدرش يعدّل بيانات المستخدمين** (مفيش endpoint — الإشراف بس: suspend/status/delete/notes).

### `POST /auth/devices`
`{ fcm_token, platform: android|ios, device_id? }` — upsert على `(user_id, device_id)`.

### Addresses — `POST /addresses`
```json
{
  "label": "home|work|other", "line1": "...", "line2": "...",
  "city": "...", "district": "...", "lat": 24.7, "lng": 46.7,
  "is_default": false, "service_zone_id": 1
}
```
`district` مطلوب (NOT NULL). `is_default=true` يلغي الافتراضي السابق تلقائياً.

---

## 2. Catalog — `Modules/Catalog`

### Customer (public, rate-limited 60/min)

| Method | Endpoint | الوظيفة |
|---|---|---|
| GET | `/customer/laundries` | تصفح المغاسل — geo-sort |
| GET | `/customer/laundries/{laundry}` | تفاصيل مغسلة |
| GET | `/customer/categories` | التصنيفات |
| GET | `/customer/favorites` | المغاسل المفضلة (auth) |
| POST | `/customer/favorites` | إضافة مفضلة `{laundry_id}` (idempotent) |
| DELETE | `/customer/favorites/{laundry}` | إزالة مفضلة |

`GET /customer/laundries` query params:
`q` بحث · `category_id` · `lat`+`lng` (يفعّلان المسافة) · `radius_km` · `open_now` · `per_page`

`LaundryResource` fields: `id, name_ar, name_en, slug, logo, phone, email, address_line, lat, lng, working_hours, is_open, status, rating_avg, rating_count, distance_km, is_favorite, services, extras, offers, service_zones`
(`is_favorite` بيظهر للمستخدمين المسجلين بس)

### Laundry Panel (auth + laundry staff)

| Method | Endpoint | الوظيفة |
|---|---|---|
| POST | `/laundry/onboard` | تسجيل مغسلة جديدة — `{name_ar,name_en,phone?,email?,address_line,lat,lng,working_hours?}` → `laundries` بـ `status=pending` (مرة واحدة — 409 للتكرار) → الأدمن يعتمد عبر `/admin/laundries/{id}/approve` |
| GET/PATCH | `/laundry/profile` | بيانات المغسلة + `is_open` toggle |
| CRUD | `/laundry/services` | خدمات المغسلة |
| CRUD | `/laundry/services/{service}/prices` | مصفوفة الأسعار (service × garment_type) |
| CRUD | `/laundry/extras` | الإضافات |
| CRUD | `/laundry/offers` | العروض |
| CRUD | `/laundry/staff` | الموظفين + permissions |

Common fields:
- Service: `{ category_id, name_ar, name_en, unit, min_order_amount, sort_order, is_active }`
- ServicePrice: `{ laundry_id, garment_type_id?, price, is_active }` — `garment_type_id` nullable للخدمات بالكيلو
- Extra: `{ laundry_id, name_ar, name_en, price, pricing_unit, is_active }`
- Offer: `{ laundry_id, name_ar, name_en, discount_type, value, code?, starts_at, ends_at, usage_limit?, per_user_limit?, is_active }`
- Staff: `{ laundry_id, user_id, role, permissions }`

### Admin (auth + admin role)

| Method | Endpoint | الوظيفة |
|---|---|---|
| GET | `/admin/laundries` | قائمة المغاسل |
| PATCH | `/admin/laundries/{laundry}/approve` | اعتماد |
| PATCH | `/admin/laundries/{laundry}/reject` | رفض (`reason` اختياري) |
| PATCH | `/admin/laundries/{laundry}/suspend` | `laundries.manage` — إيقاف `approved→suspended` + إخفاء من العملاء + تجميد owner/الموظفين + `{reason}` إلزامي → audit |
| PATCH | `/admin/laundries/{laundry}/reactivate` | `laundries.manage` — إعادة تفعيل `suspended→approved` + استرجاع الحسابات → audit |
| PATCH | `/admin/laundries/{laundry}/open` | `laundries.manage` — `{is_open, reason}` إلزامي — فتح/قفل إجباري **بدون** تجميد الحسابات (الطلبات الجارية تكمل، الجديدة تتمنع) → audit |
| CRUD | `/admin/zones` | مناطق التوصيل |
| PATCH | `/admin/zones/{zone}/delivery-fees` | رسوم الاستلام/التوصيل |

ServiceZone: `{ city, district, center_lat, center_lng, radius_km, pickup_fee, delivery_fee, polygon?, is_active }`

---

## 3. Orders — `Modules/Orders`

| Method | Endpoint | Auth | الوظيفة |
|---|---|---|---|
| POST | `/customer/orders` | ✅ customer | إنشاء طلب |
| GET | `/customer/orders` | ✅ customer | قائمة طلبات العميل (paginated) |
| GET | `/customer/orders/{order}` | ✅ customer | تفاصيل طلب + `status_history` |
| GET | `/customer/orders/{order}/tracking` | ✅ customer | تتبع حي: timeline + السائق/current location |
| POST | `/customer/orders/{order}/cancel` | ✅ customer | إلغاء الطلب — الحالات 1-4 فقط (`reason` اختياري) |

### `POST /customer/orders/{order}/cancel`
```json
// Request: { "reason": "changed my mind" }  (reason اختياري، max 500)
// 200 → OrderResource (status = "cancelled")
// 403 → مش بتاع العميل | 409 → الحالة مش قابلة للإلغاء (من pickup_in_transit فصاعداً)
```
- الإلغاء بيمر على الـ state machine → `OrderCancelled` → **استرداد الـ platform fee تلقائي** (`RefundOnOrderCancelled` listener) لو الدفع اتعمل.
- الطلبات `pending_payment` أقدم من `payment.pending_expiry_minutes` (15د) و`awaiting_laundry_accept` أقدم من `laundry.accept_timeout_minutes` (15د) بيتلغوا تلقائياً بـ `orders:expire-stale` (كل دقيقة) كـ system actor.

### `GET /customer/orders/{order}/tracking`
```json
{
  "data": {
    "id": 1, "order_number": "...", "status": "out_for_delivery",
    "payment_status": "paid", "is_terminal": false,
    "laundry": { "id": 1, "name": "..." },
    "active_leg": {
      "leg": "delivery", "status": "en_route",
      "driver": { "name": "..." },
      "location": { "lat": 27.5, "lng": 41.7, "recorded_at": "..." }
    },
    "timeline": [{ "from_status": "...", "to_status": "...", "actor_role": "...", "note": null, "created_at": "..." }]
  }
}
```
- `active_leg` = null لو مفيش assignment شغال (`en_route`/`arrived`).
- **`location` يظهر بس لما الطلب `pickup_in_transit` أو `out_for_delivery`** — خصوصية السائق: مفيش موقع قبل التعيين أو بعد الاكتمال.
- `is_terminal` = true عند `delivered|cancelled|returned` — التطبيق يوقف الـ polling.

### Realtime Broadcasting (Laravel Reverb)
```
WS:  ws://{host}:8080  (production: wss://{domain}:8080)
Auth: POST /api/broadcasting/auth  (Sanctum Bearer token)
     body: { "socket_id": "1234.5678", "channel_name": "private-order.{id}" }
```
- **Channel**: `private-order.{order_id}` — مشتركون: العميل، مالك/موظفو المغسلة، السائق المعيّن، الأدمن.
- **Events**:
  - `OrderStatusChanged` → `{ order_id, from, to, actor_role, occurred_at }` — مع كل انتقال حالة.
  - `DriverLocationUpdated` → `{ order_id, leg, driver_id, lat, lng, recorded_at }` — `lat/lng` = null إلا لما الطلب `pickup_in_transit` أو `out_for_delivery` (نفس قاعدة الخصوصية).
- Flutter: مكتبة Pusher-compatible (مثل `pusher_channels_flutter` أو Echo) — Reverb بيتكلم Pusher protocol.
- Reverb server: `php artisan reverb:start` (daemon عبر supervisor على VPS). Broadcasting queued — محتاج queue worker شغال.
- الـ tracking endpoint يفضل شغال كـ fallback لو الـ socket وقع.

### `POST /customer/orders` — cash model v0.2
```json
{
  "laundry_id": 1,
  "pickup_address_id": 5,
  "delivery_address_id": 6,
  "items": [{ "service_id": 10, "garment_type_id": 3, "quantity": 2 }],
  "extras": [{ "extra_id": 7, "quantity": 1 }],
  "offer_code": "SAVE10",
  "pickup_scheduled_at": "2026-12-02T10:00:00+03:00",
  "delivery_scheduled_at": null,
  "is_urgent": false,
  "contact_phone": "05...",
  "notes": "..."
}
```
- الأسعار تُحسب server-side — العميل **لا يرسل أسعاراً**.
- `platform_fee` (رسوم المنصة) تُدفع أونلاين؛ الباقي `cash_amount_due` كاش للسائق.
- العناوين يجب أن تكون مملوكة للعميل (نفس رد الـ validation للـ foreign/nonexistent IDs — لا IDOR disclosure).

`OrderResource`:
```json
{
  "id": 1, "order_number": "...", "status": "pending_payment|created|awaiting_laundry_accept|...",
  "payment_status": "pending|paid|failed|refunded",
  "laundry_id": 1,
  "pickup_address": { "...snapshot..." }, "delivery_address": { "...snapshot..." },
  "items": [{ "service_id, garment_type, quantity, unit_price, line_total" }],
  "extras": [...],
  "totals": {
    "items_subtotal": "..", "extras_total": "..", "pickup_fee": "..",
    "delivery_fee": "..", "extra_fee": "..", "offer_discount": "..",
    "vat_amount": "..", "cash_amount_due": "..", "platform_fee": ".."
  },
  "created_at": "..."
}
```

---

## 4. Billing — `Modules/Billing`

| Method | Endpoint | Auth | الوظيفة |
|---|---|---|---|
| POST | `/webhooks/payments/{gateway}` | — (signature) | webhook بوابة الدفع |

`{gateway}` = قيمة `PAYMENT_GATEWAY` في `.env` (حالياً `fake`).
- Signature verification → `401` عند الفشل.
- Idempotent: `UNIQUE(gateway, event_id)` — نفس الـ webhook مرتين = يتجاهل.
- أحداث: `charge.succeeded|charge.failed|refund.succeeded` → تطبّق على payments الـ `pending` فقط.
- **ملاحظة pre-launch**: الـ PSP الحقيقي (Apple Pay) غير محدد — `FakeGateway` للتطوير.

لا توجد endpoints دفع للعميل بعد — `PaymentService::initiateCharge` يُستدعى داخلياً عند إنشاء الطلب.

---

## 5. Engagement / Notifications / Content — `Modules/Engagement`, `Modules/Notifications`, `Modules/Admin`

| Method | Endpoint | Auth | الوظيفة |
|---|---|---|---|
| POST | `/orders/{order}/rate` | ✅ | تقييم (laundry/driver) — بعد delivered فقط، واحد لكل target |
| POST | `/orders/{order}/complaints` | ✅ | فتح شكوى على طلب |
| GET | `/customer/complaints` (+`/{complaint}`) | ✅ | شكاوى العميل |
| GET/POST | `/customer/support/tickets` (+`/{ticket}/messages`) | ✅ | تذاكر الدعم |
| GET | `/customer/notifications` | ✅ | إشعارات العميل |
| POST | `/customer/notifications/{notification}/read` | ✅ | تعليم كمقروء (IDOR-guarded) |
| GET | `/faqs` · `/policies` · `/policies/{slug}` | — | محتوى عام (faqs النشطة / policies الحالية — `/policies` بيفلتر بـ `audience`: الضيف والعميل يشوفوا `all` بس، والـ driver يشوف كمان سياساته `audience=driver`) |
| POST | `/policies/{slug}/accept` | ✅ | قبول سياسة — idempotent (UNIQUE user+policy) |

---

## 5.5 Driver / Logistics — `Modules/Logistics`

كلها `auth:sanctum` + دور `driver` (ما عدا reassign للأدمن).

| Method | Endpoint | الوظيفة |
|---|---|---|
| GET | `/driver/jobs` | عروض المهام المعلقة (`sent` + غير منتهية) |
| GET | `/driver/assignments` | مهامي — `?scope=active` (assigned/en_route/arrived) · `?scope=completed` · افتراضياً الكل |
| GET | `/driver/stats` | إحصائيات الرئيسية: availability, rating, completed/active counts, available_offers, today/total earnings |
| GET | `/driver/earnings` | صفحة الأرباح: `balance_available` (كاش model — الفلوس كاش في إيد السائق) + `earnings{today,week,month,total}` + `avg_trip_fare` + `completed_orders` (distinct orders) + `recent_transactions` (آخر 10 legs مكتملة) |
| POST | `/driver/jobs/{offer}/accept` | قبول عرض → assignment |
| POST | `/driver/jobs/{offer}/reject` | رفض عرض |
| PUT | `/driver/availability` | online/offline — يتطلب كل المستندات required معتمدة |
| POST | `/driver/location` | {lat,lng} — throttled 30s، يتطلب `availability=online` (assignment اختياري — بدونه يغذي خريطة الأدمن بس) |
| PATCH | `/driver/assignments/{assignment}/status` | en_route/arrived |
| POST | `/driver/assignments/{assignment}/pickup` | {pickup_code, cash_collected} — كود العميل + كاش مستلم |
| POST | `/driver/assignments/{assignment}/handover` | تسليم الكاش للمغسلة |
| POST | `/driver/assignments/{assignment}/deliver` | تأكيد التسليم |
| PATCH | `/driver/profile` | تعديل `vehicle_type`/`plate_number` للملف الشخصي → audit |
| POST | `/driver/onboard` | تسجيل سائق — `{vehicle_type (motorcycle\|car\|van), plate_number?}` → `drivers` بـ `status=pending` (مرة واحدة — 409) → الأدمن يعتمد عبر `/admin/drivers/{id}/status` |
| GET | `/driver/documents` | مستندات السائق (paginated) |
| POST | `/driver/documents` | رفع مستند — multipart: `type` (national_id\|license\|vehicle_registration\|insurance) + `file` (pdf/jpg/png ≤5MB) + `expires_at?` → `pending` |
| DELETE | `/driver/documents/{document}` | حذف مستند `pending`/`rejected` بس (الملف يُحذف من التخزين) |
| POST | `/admin/orders/{order}/reassign` | إعادة تعيين طلب (admin) |

- إعادة رفع نفس `type` يحوّل السابق `is_current=0` (supersede) — history محفوظ.
- `file_path` لا يُرجع في الـ resource — الأدمن يحمّل عبر `/admin/driver-documents/{id}/file`.

---

## 6. Admin Panel — `Modules/Admin` (Phase 5)

كل endpoints تحته `auth:sanctum` + صلاحية spatie (guard `web`). الأخطاء: `403` بدون صلاحية · `409` انتقال حالة غير صالح.

| Method | Endpoint | صلاحية | الوظيفة |
|---|---|---|---|
| GET | `/admin/users` (+`/{user}`) | `users.view` | قائمة/عرض المستخدمين — فلاتر `?status=` `?role=` `?q=` `?city=` `?district=` (لصفحة الحسابات الموقوفة) — التفاصيل تشمل avatar/gender/مدينة/إحداثيات |
| GET | `/admin/users/{user}/addresses` | `users.view` | العناوين المحفوظة للعميل — **read-only** (التبويب "العناوين" في صفحة العميل) |
| PATCH | `/admin/users/{user}/status` | `users.suspend` | `active\|suspended` + `{reason}` إلزامي عند التعليق → audit — **suspended بيمنع الـ API فوراً** (middleware على كل request، مش عند login بس) |
| POST | `/admin/users/{user}/otp-unlock` | `users.manage` | `{reason}` إلزامي — إلغاء كل أكواد OTP المعلقة للإيميل → audit |
| POST | `/admin/users/{user}/send-password-reset` | `users.manage` | `{reason}` إلزامي — يبعت OTP `reset_password` لإيميل المستخدم (الأدمن مش بيشوف الباسورد) → audit |
| POST | `/admin/users/{user}/force-logout` | `users.force_logout` | `{reason}` إلزامي — إلغاء كل الـ tokens + حذف الأجهزة (بيوقف الإشعارات كمان) → audit — admin فقط |
| DELETE | `/admin/users/{user}` | `users.manage` | soft-delete (لا يمكن حذف النفس) → audit |
| DELETE | `/admin/users/{user}?permanent=1` | `users.manage` | **حذف نهائي** — للموقوفين بس وبدون سجل أعمال (orders/assignments/laundry) → audit |
| GET | `/admin/settings` | `settings.view` | كل الإعدادات + حدود الـ registry (min/max) |
| PATCH | `/admin/settings/{key}` | `settings.edit` | تعديل قيمة — الـ registry يفرض النوع والحدود → audit + cache invalidate. **`platform.fee` للـ super admin فقط (admin role)** |
| GET | `/admin/audit-logs` | `audit.view` | عارض سجل التدقيق — فلاتر `action`/`subject_type`/`actor_user_id` |
| GET | `/admin/payouts` | `payouts.view` | قائمة الدفعات — فلتر `status` |
| GET | `/admin/payouts/export` | `payouts.view` | تصدير CSV للدفعات (فلتر `status`) — للتحويل البنكي الجماعي |
| POST | `/admin/payouts/{payout}/mark-paid` | `payouts.mark_paid` | `{reference}` مطلوب — 409 لو مش pending/processing |
| POST | `/admin/payouts/{payout}/mark-failed` | `payouts.mark_paid` | `{reason}` — يرجّع المبلغ للمحفظة |
| GET | `/admin/complaints` | `complaints.view` | queue الشكاوى — فلتر `status` |
| PATCH | `/admin/complaints/{complaint}/resolve` | `complaints.manage` | `{resolution, liability, refund_amount?}` — استرداد > 0 يشغّل سلسلة refund→reverse كاملة |
| PATCH | `/admin/complaints/{complaint}/reject` | `complaints.manage` | `{resolution}` — بدون حركة مال |
| GET | `/admin/reports/daily` | `reports.view` | من daily_stats — `?date=` أو `?from=&to=`، `?scope=platform|laundry|zone|all` |
| GET | `/admin/orders` | `orders.view` | قائمة الطلبات — فلاتر `status`/`payment_status`/`laundry_id`/`customer_id`/`from`/`to`/`q` (رقم الطلب أو اسم/إيميل العميل) |
| GET | `/admin/orders/stuck` | `orders.view` | لوحة الطلبات العالقة — طلبات live عدّت مواعيدها (driver wait / ready / out-for-delivery / washing overdue / payment+accept unswept) + تعديلات أسعار `pending_customer` قديمة — كل عنصر بـ `stuck_reason` ومدة statuses — العتبات في settings `orders.stuck_*` |
| GET | `/admin/orders/{order}` | `orders.view` | تفاصيل كاملة: items/extras، timeline، assignments+سائق، pickup/delivery (كاش+صور)، price adjustments، payments (مع `gateway_ref`)، settlement، complaints |
| POST | `/admin/orders/{order}/cancel` | `orders.cancel` | `{reason}` إلزامي — إلغاء إداري من أي حالة غير نهائية → audit + استرداد الـ platform fee تلقائياً عبر listener |
| POST | `/admin/orders/{order}/refund` | `orders.refund` | `{amount?, reason}` — `amount` اختياري = كامل المتبقي؛ `reason` من `RefundReason` — يرجّع 202 بعد queued job → audit |
| POST | `/admin/orders/{order}/transition` | `orders.force_transition` | `{to, reason}` إلزامي — نقل حالة يدوي للطلبات العالقة (يتخطى جدول الانتقالات؛ مستثنى `pending_payment`/`created`/`cancelled` — الأخيرة عبر cancel) — **admin role فقط** (مش admin_staff) → audit + status_history |
| GET/POST | `/admin/orders/{order}/notes` | `orders.view` | ملاحظات إدارية داخلية على الطلب (`{body}`) → audit |
| GET/POST | `/admin/users/{user}/notes` | `users.view` | ملاحظات إدارية داخلية على المستخدم → audit |
| DELETE | `/admin/admin-notes/{note}` | — | حذف ملاحظة — كاتبها بس → audit |
| GET | `/admin/payments` (+`/{payment}`) | `payments.view` | قائمة/عرض الدفعات — فلاتر `status`/`type`/`gateway`/`order_id`/`from`/`to`/`q` (بحث بـ `gateway_ref` أو رقم الطلب) — الـ resource يُرجع `gateway_ref` للأدمن |
| GET | `/admin/payments/reconciliation` | `payments.view` | تقرير مطابقة — `stuck_pending_payments` (pending فوق مهلة الانتهاء)، `inconsistent_paid_payments` (paid بدون paid_at/gateway_ref)، ملخص webhook events + العالقة/الفاشلة |
| GET | `/admin/payments/export` | `payments.view` | تصدير CSV بنفس فلاتر القائمة |
| GET | `/admin/webhook-events` | `payments.view` | سجل webhook events — فلتر `status`/`gateway` |
| POST | `/admin/webhook-events/{event}/replay` | `webhooks.replay` | إعادة معالجة event `failed`/`pending` — يعيد parsing الـ payload المخزن ويطبّقه (بدون إعادة تحقق التوقيع — اتحقق عند الاستقبال) → 409 لو processed → audit |
| GET | `/admin/support/tickets` (+`/{ticket}`) | `support.manage` | طابور تذاكر الدعم — فلاتر `status`/`category`/`priority`/`q`، مرتبة بالأولوية؛ العرض يشمل المحادثة كاملة + بيانات مقدم الطلب |
| POST | `/admin/support/tickets/{ticket}/messages` | `support.manage` | `{message}` — رد الأدمن (`sender_type=admin`) → open تتحول in_progress → 409 لو closed |
| POST | `/admin/support/tickets/{ticket}/resolve` | `support.manage` | `{reason}` إلزامي — تحوّل لـ resolved + `resolved_by` → audit |
| POST | `/admin/support/tickets/{ticket}/close` | `support.manage` | تحوّل لـ closed (نهائي — لا ردود بعده) → audit |
| GET | `/admin/system/health` | `system.health` | صحة النظام — heartbeat الـ cron (`system:heartbeat` كل دقيقة)، حجم الـ queue، عدد failed_jobs + تفصيل per-job، مساحة القرص — admin فقط |
| GET | `/admin/system/failed-jobs` | `system.health` | قائمة failed jobs مع excerpt الـ exception (paginated) |
| POST | `/admin/system/failed-jobs/{id}/retry` | `system.health` | إعادة job للـ queue عبر `queue:retry` (uuid داخلياً) → audit |
| DELETE | `/admin/system/failed-jobs/{id}` | `system.health` | حذف سجل failed job → audit |
| GET | `/admin/drivers` (+`/{driver}`) | `drivers.view` | قائمة/عرض السائقين + مستنداتهم الحالية |
| GET | `/admin/drivers/locations` | `drivers.view` | خريطة السائقين القابلين للتعيين — `availability=online` + مفيش assignment نشط: آخر `last_lat/lng` + `last_seen_at` + علم `stale` (>10 دقايق) — الـ frontend يرسمها بـ Google Maps |
| GET | `/admin/drivers/{driver}/performance?days=N` | `drivers.view` | تقرير أداء — عروض (total/accepted/rejected/expired + acceptance_rate)، assignments (completed/cancelled)، on_time_delivery_rate، إجمالي الرسوم والمسافة، التقييم — N من 1 لـ 365 (default 30) |
| PATCH | `/admin/drivers/{driver}/status` | `drivers.manage` | `pending\|approved\|suspended\|rejected` + `{reason}` إلزامي عند suspend/reject → audit — `suspended` يجمّد حساب اليوزر كمان، و`approved` يرجّعه لو كان متجمد |
| POST | `/admin/drivers/{driver}/force-offline` | `drivers.manage` | `{reason}` إلزامي → `availability=offline` (الوظايف النشطة مش بتتأثر) → audit |
| GET | `/admin/driver-documents/{document}/file` | `drivers.view` | تحميل ملف المستند (stream) |
| POST | `/admin/driver-documents/{document}/approve` | `drivers.approve` | اعتماد مستند pending → audit (409 لو مش pending) |
| POST | `/admin/driver-documents/{document}/reject` | `drivers.approve` | `{reason}` إلزامي → audit |
| GET/POST | `/admin/catalog/categories` + `/{category}` | `content.manage` | CRUD للأقسام — الحذف ممنوع لو فيه services (فعّل `is_active=false` بدلها) → audit |
| GET/POST | `/admin/catalog/garment-types` + `/{garmentType}` | `content.manage` | CRUD لأنواع الملابس — الحذف ممنوع لو مستخدمة في أسعار/طلبات → audit |
| GET | `/customer/garment-types` | عام | قائمة الأنواع النشطة (بجانب `/customer/categories`) |

### `GET /config` — عام (بدون auth)
يرجّع إعدادات `is_public` فقط: `{ "data": { "platform.fee": 3, ... } }` — الإعدادات الداخلية (`driver.*`، `payout.*`) لا تُسرَّب أبداً.

---

## 7. ملاحظات تكامل

- **ترقيم الحالة** `orders.status`: `pending_payment → created → awaiting_laundry_accept → ... → delivered` (12 حالة — التفاصيل في `module-contracts.md` §4).
- **Events** (§6 contracts): `OrderPlaced`, `OrderStatusChanged`, `OrderCancelled`, `OrderCompleted`*, `PaymentConfirmed`, `PaymentFailed`, `RefundIssued`, `OrderSettled`, `RatingSubmitted`* — * = Phase 4/5.
- **Cash model v0.2**: العميل يدفع `platform_fee` بس أونلاين؛ `cash_amount_due` كاش للسائق. **Dispatch = broadcast** لكل السائقين المؤهلين (approved + online + مستندات + فاضي) — أول accept يكسب atomic. السائق ياخد `pickup_fee`/`delivery_fee` بتاعة كل leg من الكاش المحصّل ويحتفظ بيها؛ الباقي (`cash_handed_amount`) يتسلم للمغسلة. مفيش trip-fee endpoints — `trip_fee_paid_at`/`confirmed_at` بتتسجل تلقائياً عند إتمام الـ leg.
- **Worktrees/branches**: `main` = المنسّق · `codex` = Catalog+Orders+Logistics+LaundryOps · `mistral` = Billing+Engagement+Admin+Notifications.
