# Phase 0 Checklist — قبل بدء التنفيذ

> قبل أي agent يبدأ يكتب كود على `main`، لازم كل التالي يتأكد إنه جاهز. آخر تحديث: 2026-11-29

## ✅ المخطط والتصميم

- [x] **خطوات الـ ERD السبعة معتمدة**:
  - [x] الخطوة 1: Identity (users, roles, otp_codes, devices, addresses)
  - [x] الخطوة 2: Catalog (laundries, services, garment_types, prices, extras, offers, zones)
  - [x] الخطوة 3: Orders (orders, items, extras, status_history, pickups, deliveries, adjustments)
  - [x] الخطوة 4: Logistics (drivers, documents, job_offers, assignments, locations)
  - [x] الخطوة 5: Billing (payments, settlements, wallets, transactions, commissions, payouts, invoices)
  - [x] الخطوة 6: Engagement (ratings, complaints, referrals, points, support, faqs, policies)
  - [x] الخطوة 7: Admin (settings, audit_logs, service_zones_admin)
- [x] **Figma مُحلّل**:
  - [x] شاشات User App (647 frame)
  - [x] شاشات Driver App (365 frame)
  - [x] شاشات Laundry App (352 frame)
  - [x] locations الإعدادات/الحساب محددة
  - [x] فجوة Laundry App Settings مُسجّلة
- [x] **PDF التقني مُستخرج** ومُخزن في `docs/source/`
- [x] **الوثائق المعمارية مكتملة**:
  - [x] `01-project-brief.md`
  - [x] `02-figma-screens.md`
  - [x] `03-architecture.md`
  - [x] `04-database-schema.md` (الـ ERD النهائي)
  - [x] `05-api-endpoints.md` (مسودة)
  - [x] `06-roadmap.md`
  - [x] `07-open-questions.md` (القرارات المعلّقة)
  - [x] `contracts.md` (العقود المقترحة)
  - [x] `codebase.md`
  - [x] `structure.md`
  - [x] `apis.md`
  - [x] `security.md`
  - [x] `features.md`

## ⏳ القرارات الحرجة (ما نكتبش كود قبل ما تتتأكد)

| القرار | الحالة | افتراض مؤقت |
|---|---|---|
| بوابة الدفع | ⏳ غير محسومة | يستنى العميل — Moyasar/Tap/HyperPay |
| Realtime | ✅ polling أو Pusher/Ably SaaS | ✅ مُثبّت |
| ZATCA e-invoicing | ⏸️ مؤجل Phase لاحقة | ⏸️ |
| تخزين الملفات | ⏳ S3 خارجي مفضّل | Spaces/Wasabi |
| Laundry App gap | ⏳ تطبيق ولا لوحة؟ | ناقص شاشة Settings |
| توزيع المندوب | ✅ broadcast لكل المؤهلين | ✅ مُثبّت |
| المناطق | ⏳ حائل بس؟ | لسه |
| الشروط والخصوصية | ⏳ النص القانوني جاهز؟ | لسه |
| نسبة العمولة | ⏳ إجابة العميل | 15% افتراضي |
| توقيت تحويل الأرباح | ⏳ إجابة العميل | فور اكتمال افتراضي |
| تعويض السائق | ⏳ إجابة العميل | بدون تعويض افتراضي |
| تحمل الاسترداد | ⏳ إجابة العميل | حسب المسؤولية افتراضي |
| VAT شاملة | ⏳ إجابة العميل | نعم افتراضي |
| تسجيل المنصة في الضريبة | ⏳ إجابة العميل | نعم افتراضي |

## ⚙️ البيئة والـ Tooling

- [x] **Laravel 13.44.1** منصّب في `F:\work\Ravest`
- [x] **Laravel Boost v2.10.4** منصّب مع skills
- [x] **SQLite** محلياً شغال
- [x] **Git repo** initialized مع أول commit
- [x] **Git remote** (لو GitHub) — لسه
- [ ] **MySQL production** — بيانات الاستضافة لسه
- [ ] **VPS أو Hostinger shared** — العميل قرر Hostinger shared
- [ ] **Domain + SSL** — لسه
- [ ] **Brevo API key/SMTP** — لسه
- [ ] **Google Maps API key** — لسه
- [ ] **FCM (Firebase project)** — لسه
- [ ] **Object storage (S3-compatible)** — لسه

## 🔐 الأمان والامتثال

- [ ] **Figma token** — لازم يُدوّر/يلغى لأنه اتشارك في المحادثة
- [ ] **APP_KEY** محفوظ آمناً (لازم توثق تدوير `APP_KEY` بيفك تشفير `payout_accounts`)
- [ ] **Database backups** — cron job لليومي على Hostinger shared
- [ ] **Audit log** — كل إجراء حساس يتسجل (تفعيل/إيقاف حسابات، تعديل أسعار، إلغاء طلبات)
- [ ] **Rate limiting** — OTP + login + public APIs
- [ ] **ZATCA compliance** — Phase لاحقة، بس الأسعار شاملة الضريبة افتراضاً

## 📝 قبل بدء التنفيذ على أي module

قبل ما يبدأ أي agent يكتب migration/model/controller لأي من الـ 7 خطوات:

1. **راجع الـ ERD للخطوة** في `04-database-schema.md`
2. **راجع الـ assumptions** في `07-open-questions.md`
3. **راجع الـ security notes** في `security.md`
4. **راجع الـ feature tracking** في `features.md`
5. **راجع الـ API endpoints** في `05-api-endpoints.md` (لو متوفر)
6. **تأكد إن القرارات الحرجة للخطوة متحسمة** أو بتعمل على افتراض مسجّل
7. **استخدم Laravel Boost best practices** skill
8. **استخدم Laravel testing-best-practices** skill للـ tests
9. **شغّل `vendor/bin/pint --dirty --format agent`** بعد كل PHP file
10. **اعمل git commit واضح** بالتعديلات

## 🚀 ترتيب التنفيذ المقترح

بعد ما Phase 0 يخلص:

1. **Identity (الخطوة 1)** — أول شيء لازم:
   - migrations
   - models + factories + seeders
   - auth (email OTP + Sanctum)
   - FCM token registration
   - addresses management

2. **Catalog (الخطوة 2)**:
   - migrations
   - models + factories + seeders
   - API للمغاسل/الخدمات/الأسعار
   - zones coverage

3. **Orders (الخطوة 3)**:
   - migrations
   - models + factories + seeders
   - order creation flow
   - status machine
   - validation logic

4. **Logistics (الخطوة 4)**:
   - migrations
   - models + factories + seeders
   - driver registration + documents
   - job offers + assignments
   - location tracking

5. **Billing (الخطوة 5)**:
   - migrations
   - models + factories + seeders
   - payment integration (بعد تحديد البوابة)
   - settlements + wallets
   - payouts

6. **Engagement (الخطوة 6)**:
   - migrations
   - models + factories + seeders
   - ratings + complaints
   - referrals + points
   - support + faqs + policies

7. **Admin (الخطوة 7)**:
   - migrations
   - models + seeders
   - settings + audit logs
   - service zones admin
   - basic admin panel (أو Filament لاحقاً)

## 📊 Metrics للنجاح

- كل migration runnable بدون error
- كل model له factory + seeder
- كل endpoint له test (feature test)
- كل sensitive flow له rate limit + validation
- audit log شغال لكل إجراء حساس
- database backup job شغال

---

> **حالة Phase 0 الحالية**: 70% جاهز — الخطوات 1-7 معتمدة، الوثائق مكتملة، العقود مسودة. لسه مستني قرارات العميل المالية (بوابة الدفع، العمولة، توقيت الأرباح) وبعض التفاصيل التقنية (Brevo, Google Maps, FCM, storage).
