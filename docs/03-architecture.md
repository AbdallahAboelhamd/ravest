# 03 — معمارية الباك إند المقترحة

## الرؤية العامة

**Modular Monolith** على Laravel 13 — API واحد يخدم 4 واجهات:

| الواجهة | النوع | الوصول |
|---|---|---|
| تطبيق العميل | Flutter | REST API + FCM push |
| تطبيق المندوب | Flutter | REST API + FCM push |
| لوحة المغسلة | React (مستقبلاً) | Web API (Sanctum SPA أو SameSite cookies) |
| لوحة الإدارة المركزية | React (مستقبلاً) | Web API |

> تقرير الـ PDF بيقول "Laravel + React" للوحة — الباك إند هنا هو الـ API اللي هتستهلكه. بناء الـ React panels مرحلة لاحقة.

## قرارات مقترحة

- **Auth**: Laravel Sanctum — Bearer tokens للموبايل، cookie sessions للوحة الويب — **OTP على الإيميل عبر Brevo** (SMTP/API)
- **Mail**: Brevo (Sendinblue) — transactional emails + OTP codes
- **صلاحيات**: Spatie Laravel Permission أو جدول `roles` + middleware — الأدوار: `customer`, `driver`, `laundry_owner`, `laundry_staff`, `admin`, `admin_staff`
- **اللغة**: عربي (RTL) + إنجليزي — `Accept-Language` header + Laravel localization
- **قاعدة البيانات**: MySQL (Hostinger shared)
- **Realtime**: ❌ Reverb مش ممكن على shared hosting —Alternatives: Pusher/Ably SaaS أو polling كل 10-30s
- **Queues**: Redis queue للـ notifications، توليد الفواتير، توزيع الطلبات التلقائي — على shared: cron `queue:work --stop-when-empty` كل دقيقة
- **Maps**: Google Maps / Mapbox للخرائط + مسافات — geocoding عند حفظ العناوين
- **Payments**: بوابة سعودية ( Moyasar / Tap / HyperPay ) + الدفع عند الاستلام — **قرار مفتوح**
- **OTP**: مزوّد SMS (Twilio / Unifonic / Msegat) — **قرار مفتوح**
- **Storage**: S3-compatible (Spaces/Wasabi) للصور (صور الملابس، المستندات، الشعار)

## هيكل الـ Modules المقترح

```
app/
├── Modules/
│   ├── Identity/        # مستخدمين، OTP، عناوين، أجهزة
│   ├── Catalog/         # مغاسل، خدمات، أسعار، عروض، مناطق
│   ├── Orders/          # طلبات، حالات، items، timeline، إلغاء
│   ├── Logistics/       # مندوبون، تعيين، تتبع، إثبات تسليم
│   ├── LaundryOps/      # دورة الغسيل داخل المغسلة، فحص، تسعير نهائي
│   ├── Billing/         # مدفوعات، محافظ، مستحقات، عمولات، فواتير
│   ├── Engagement/      # تقييمات، شكاوى، نقاط/مكافآت، كوبونات
│   └── Admin/           # لوحة الإدارة، تقارير، إعدادات المنصة
```

> ممكن نبدأ بدون modules formal (app/ العادي) ونقسّم لما يكبر — بس لو عايز structure واضح من الأول، الـ modules أسهل للصيانة.

## API Structure

```
/api/v1/
├── auth/                  # تسجيل، OTP، login، refresh
├── customer/              # مغاسل، خدمات، طلبات، عناوين، بطاقات، نقاط
├── driver/                # مهامي، استلام/تسليم، أرباحي، توفر
├── laundry/               # طلبات واردة، دورة غسيل، خدماتي، تقاريري
├── admin/                 # كل إدارة المنصة
└── webhooks/              # دفع، SMS status
```

Versioning من أول يوم (`v1`) عشان الموبايل apps محتاجة stability.

## Observability

- Laravel Pail/ Telescope للتطوير
- Structured logs + request ID
- Audit log لكل إجراء حساس (تفعيل/إيقاف حسابات، تعديل أسعار، إلغاء طلبات)
