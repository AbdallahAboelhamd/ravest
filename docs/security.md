# Security — الأمان والصلاحيات

> ملف حي — بيتحدث مع كل ميزة أمنية/تغيير صلاحيات. آخر تحديث: 2026-11-29

## الحالة الحالية

Laravel 13 skeleton — الـ security defaults مفعّلة (CSRF, encryption, hashed passwords).

## القرارات الأمنية المعتمدة

| المجال | القرار |
|---|---|
| Auth tokens | Sanctum Bearer tokens — expiration + revocation |
| OTP | إيميل عبر Brevo — **rate limited** (max محاولات + cooldown) |
| Passwords | bcrypt/argon — Laravel default |
| API versioning | `/api/v1` — أي breaking change → v2 |
| Input validation | Form Requests في كل endpoint — ممنوع `$request->all()` |
| Authorization | Policies + Gates — كل role ليه صلاحياته |

## الأدوار (Roles)

```
customer       — طلبات، عناوين، بطاقات، نقاط
 driver        — مهام، استلام/تسليم، أرباح
laundry_owner  — كل عمليات مغسلة
laundry_staff  — عمليات محدودة بصلاحيات
admin          — تحكم كامل
admin_staff    — صلاحيات محددة من الأدمن
```

## قواعد أمنية للـ domain

- **إلغاء الطلب**: عميل يقدر يلغي فقط في الحالات 1-4 (`created` → `awaiting_pickup_driver`). ممنوع من `pickup_in_transit` (بعد تأكيد السائق للاستلام). التحقق server-side داخل transaction مع `lockForUpdate`.
- **OTP**: 6 digits، expiry 10 دقائق، max 5 محاولات، rate limit على الإرسال (3/15min)
- **صور الهوية/المستندات**: signed URLs + private storage — مش public
- **الدفع**: ممنوع تخزين PAN — tokenization عبر بوابة الدفع بس
- **Rate limiting**: OTP endpoints + login + public APIs
- **Audit log**: كل إجراء حساس (تفعيل/إيقاف حساب، تعديل سعر، إلغاء طلب، تغيير عمولة)

## متطلبات أمنية من التقرير

- حماية بيانات المستخدمين ✓
- نظام صلاحيات متعدد المستويات ✓
- نسخ احتياطي لقاعدة البيانات — mysqldump cron يومي على Hostinger shared

## Checklist قبل أي endpoint جديد

- [ ] Form Request validation
- [ ] Policy/Gate authorization
- [ ] Rate limit لو sensitive
- [ ] مفيش بيانات حساسة في logs
- [ ] Test للـ unauthorized access
