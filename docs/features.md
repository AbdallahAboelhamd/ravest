# Features — الميزات المتتبعة

> ملف حي — بيتحدث مع كل feature تتنفذ أو تتغير. آخر تحديث: 2026-12-01 — Phase 0→5 merged
> الرموز: ⬜ لم تبدأ · 🔄 قيد التنفيذ · ✅ منفذة · ⏸️ مؤجلة · ❌ ملغية

## Auth & Identity

| # | Feature | الحالة | ملاحظات |
|---|---|---|---|
| F-01 | تسجيل بالإيميل + OTP | ✅ | Brevo — الكود يتبعت إيميل — Modules/Identity |
| F-02 | تسجيل دخول + Sanctum token | ✅ | email+password — rate limited |
| F-03 | FCM token registration | ✅ | يتسجل مع signup/login — /auth/devices upsert |
| F-04 | إدارة الملف الشخصي | ✅ | GET/PATCH /auth/me |
| F-05 | إدارة العناوين | ✅ | home/work/other + default — /addresses CRUD + Policy |
| F-06 | اللغة ar/en | ✅ | locale field + Accept-Language — RTL في التطبيق |

## Customer App

| # | Feature | الحالة | ملاحظات |
|---|---|---|---|
| F-10 | تصفح المغاسل (قريبة/تقييم/بحث) | ✅ | ترتيب المسافة باستخدام Haversine؛ لا يعتمد على Google Maps |
| F-11 | عرض الخدمات والأسعار | ✅ | موارد كتالوج العميل تشمل الخدمات والأسعار والإضافات والعروض والمناطق |
| F-12 | إنشاء طلب (عنوان+موعد+دفع) | ✅ | Cash v0.2: online platform fee + cash invoice |
| F-13 | تتبع الطلب (12 حالة) | 🔄 | Reverb realtime backend ✅ (private-order channel + OrderStatusChanged/DriverLocationUpdated) — Flutter client + FCM باقي |
| F-14 | إلغاء الطلب (الحالات 1-4 فقط) | ✅ | `POST /customer/orders/{id}/cancel` + `orders:expire-stale` للطلبات المعلقة + استرداد platform fee |
| F-15 | الدفع أونلاين | 🔄 | رسوم المنصة (`platform.fee`) عبر PaymentService + webhooks + FakeGateway — PSP الحقيقي (Apple Pay) مؤجل لما يتحدد |
| F-16 | تقييم المغسلة/السائق | ⬜ | |
| F-17 | إعادة طلب سريع | ⬜ | |
| F-18 | شكاوى ودعم | ⬜ | |

## Rewards & Referrals

| # | Feature | الحالة | ملاحظات |
|---|---|---|---|
| F-20 | كود إحالة لكل عميل | ⬜ | |
| F-21 | عميل جديد يستخدم كود → نقاط | ⬜ | |
| F-22 | 100 نقطة = 1 ر.س خصم | ⬜ | |
| F-23 | تطبيق نقاط على طلب | ⬜ | |

## Driver App

| # | Feature | الحالة | ملاحظات |
|---|---|---|---|
| F-30 | تسجيل سائق + مستندات | 🔄 | رفع/عرض/حذف مستندات السائق ✅ — تسجيل السائق (onboarding) لاحقاً |
| F-31 | حالة التوفر (online/offline) | ✅ | يتطلب اعتماد السائق واكتمال المستندات السارية |
| F-32 | استقبال مهام (broadcast) | ✅ | عرض لكل السائقين المؤهلين — أول accept يكسب atomic |
| F-33 | قبول/رفض طلب | ✅ | قبول ذري؛ الباقي يتحول expired، والـ sweep يعيد البث |
| F-34 | استلام (weight/photos/OTP verify) | ✅ | تأكيد OTP والكاش، صور خاصة، والوزن الفعلي |
| F-35 | توصيل (signature/OTP) | ✅ | كود أو توقيع محفوظ على قرص خاص |
| F-36 | أرباح: رسوم المنطقة من الكاش | ✅ | **cash model** — `trip_fee_snapshot` = `pickup_fee`/`delivery_fee` لكل leg، السائق يخصمها من الكاش والباقي للمغسلة (`cash_handed_amount`) |
| F-37 | تتبع المسار | ✅ | location pings أثناء assignment نشط، throttled واحتفاظ 7 أيام |

## Laundry Panel

| # | Feature | الحالة | ملاحظات |
|---|---|---|---|
| F-40 | لوحة تحكم المغسلة | ⬜ | ويب — Laravel + React لاحقاً |
| F-41 | إدارة الخدمات/الأسعار | ✅ | إدارة خدمات المغسلة ومصفوفة أسعار الملابس |
| F-42 | استقبال/قبول الطلبات | ✅ | قبول/رفض، تأكيد استلام الملابس والكاش |
| F-43 | دورة الغسيل (wash→iron→pack) | ✅ | مراحل متتابعة؛ حالة الطلب عبر OrderStateMachine فقط |
| F-44 | تسعير نهائي بعد الوزن | ✅ | `recordActuals` → إعادة التسعير → cash adjustment؛ بلا payment rows |
| F-45 | تقارير ومبيعات | ⬜ | |
| F-46 | طباعة إيصال | ⬜ | |

## Admin Panel

| # | Feature | الحالة | ملاحظات |
|---|---|---|---|
| F-50 | إدارة المستخدمين (كل الأدوار) | ✅ | `/admin/users` — list/show/update/suspend/soft-delete + audit |
| F-51 | اعتماد المغاسل/السائقين | ✅ | مغاسل + سائقين + مستندات السائقين (approve/reject/file) |
| F-52 | مراقبة الطلبات لحظياً | ⬜ | |
| F-53 | إعادة تعيين سائق | ✅ | يلغي assignment الحالي ويعيد استخدام المسافة وأجرة leg snapshot |
| F-54 | مناطق التوصيل ورسومها | ✅ | إدارة مناطق الخدمة ورسوم الاستلام والتوصيل |
| F-55 | العمولات (منصة/سائق/مغسلة) | ⏸️ | cash model — مفيش عمولات؛ رسوم منصة `platform.fee` أونلاين + رسوم السائق = رسوم المنطقة من الكاش |
| F-56 | المستحقات والدفعات | ✅ | Settlements + Wallets + Payouts + Invoices — `/admin/payouts` mark-paid/mark-failed |
| F-57 | التقارير والإحصائيات | ✅ | `/admin/reports/daily` من daily_stats (platform/laundry/zone) + `/config` العام |
| F-58 | الشكاوى | ✅ | queue الأدمن `/admin/complaints` — resolve (مع استرداد) / reject + audit |

## Infrastructure

| # | Feature | الحالة | ملاحظات |
|---|---|---|---|
| F-60 | Email OTP (Brevo) | ✅ | OtpCodeMail عبر mailer — settings-driven TTL/attempts |
| F-61 | Push notifications (FCM) | ✅ | تسجيل الأجهزة + إرسال عبر SendFcmNotification — بدون FCM_SERVER_KEY يسجّل ويتجاوز |
| F-62 | Queue workers (cron) | 🔄 | database queue driver مظبوط — cron على Hostinger pre-launch |
| F-63 | Audit logs | ✅ | Audit::record + عارض الأدمن `/admin/audit-logs` (فلترة action/subject/actor) |
| F-64 | Backup DB | ⬜ | mysqldump cron على Hostinger shared |
| F-65 | ZATCA e-invoicing | ⏸️ | Phase لاحقة |
| F-66 | Realtime order tracking | 🔄 | Laravel Reverb self-hosted ✅ (Pusher-protocol) — يتشغل على الـ VPS |
