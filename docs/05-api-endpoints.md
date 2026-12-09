# 05 — مسودة REST API Endpoints

> Base: `/api/v1` — Auth: `Authorization: Bearer <token>` (Sanctum) — Language: `Accept-Language: ar|en`
> كل endpoint يرجع JSON موحد: `{ data, meta, errors }` — errors بصيغة `{ field: [messages] }`

## Auth (Public)

```
POST   /auth/otp/send          { phone } → يرسل OTP
POST   /auth/otp/verify        { phone, code } → token + user
POST   /auth/register          { name, phone, otp_code, ... } (customer)
POST   /auth/login             { phone, password? }
POST   /auth/refresh
POST   /auth/logout
GET    /auth/me
PATCH  /auth/me                { name, locale, ... }
POST   /auth/devices           { fcm_token, platform }
DELETE /auth/devices/{id}
```

## Customer App

```
# المغاسل والخدمات
GET    /laundries?lat&lng&service&sort=nearest|rating
GET    /laundries/{id}                    # بيانات + خدمات + تقييمات
GET    /laundries/{id}/services
GET    /categories

# الطلبات
POST   /orders                            # إنشاء طلب
GET    /orders                            # طلباتي (فلاتر: active/completed/cancelled)
GET    /orders/{id}                       # تفاصيل + timeline
POST   /orders/{id}/cancel                { reason }
POST   /orders/{id}/reorder               # إعادة طلب سريع
POST   /orders/{id}/rate                  { laundry_score, driver_score, comment }

# العناوين والدفع
GET|POST|PATCH|DELETE /addresses...
GET    /payment-methods
POST   /payment-methods                   # tokenized عبر بوابة الدفع
DELETE /payment-methods/{id}

# المكافآت والإحالات
GET    /loyalty/points                    # الرصيد + النشاط
POST   /loyalty/redeem                    { points, coupon_code? }
GET    /coupons
GET    /referrals/me                      # كود الإحالة بتاعي + استخداماته + نقاطي
POST   /referrals/apply                   { code }   # عميل جديد يستخدم كود خصم
POST   /orders/{id}/apply-points          { points } # خصم نقاط على طلب (100 نقطة = 1 ر.س)

# الإشعارات والدعم
GET    /notifications
POST   /notifications/{id}/read
GET    /faqs
GET    /policies/{slug}                   # terms, privacy, payment-policy...
POST   /support/tickets
GET    /orders/recent                     # للـ reorder السريع
```

## Driver App

```
GET    /driver/profile
PATCH  /driver/profile                    # مركبة، حالة توفر
GET    /driver/documents  POST /driver/documents   # رفع مستندات
GET    /driver/jobs                       # الطلبات المتاحة/المسندة
GET    /driver/jobs/{id}                  # تفاصيل: عميل، مغسلة، عناوين، أسعار
POST   /driver/jobs/{id}/accept|reject    { reason? }
POST   /driver/jobs/{id}/status           # تحديث مرحلة
POST   /driver/jobs/{id}/pickup           { pieces_count, weight, photos[], notes }
POST   /driver/jobs/{id}/deliver          { otp|signature, photos[] }
POST   /driver/location                   { lat, lng }   # throttled
GET    /driver/earnings                   # أرباحي: عمولات، مستحقات، دفعات
GET    /driver/payouts
```

## Laundry Panel API

```
GET|PATCH /laundry/profile                # بيانات المغسلة
PATCH  /laundry/profile/status            { is_open }
GET|POST|PATCH|DELETE /laundry/services   # خدماتي + أسعار + عروض
GET    /laundry/orders?status=new|accepted|in_progress|ready
POST   /laundry/orders/{id}/accept|reject { reason, adjusted_price? }
POST   /laundry/orders/{id}/schedule      { ready_at }
POST   /laundry/orders/{id}/cycle         { stage: washing|ironing|packing|ready }
PATCH  /laundry/orders/{id}/final-price   { price, reason }
GET    /laundry/orders/{id}/receipt       # طباعة إيصال
GET    /laundry/staff  POST /laundry/staff            # موظفين وصلاحيات
GET    /laundry/reports/*                 # مبيعات، طلبات، عملاء، أداء
GET    /laundry/payouts
```

## Admin Panel API

```
# المستخدمون — عرض + إشراف فقط (التعديل على بياناتهم من المستخدم نفسه)
GET    /admin/users                          # كل الأنواع + roles + فلاتر city/district
GET    /admin/users/{id}
POST   /admin/users/{id}/suspend|activate
GET    /admin/drivers/pending             # طلبات تسجيل المندوبين
POST   /admin/drivers/{id}/approve
GET    /admin/laundries/pending           # طلبات تسجيل المغاسل
POST   /admin/laundries/{id}/approve

# الطلبات والإدارة
GET    /admin/orders?status&laundry&zone&date
POST   /admin/orders/{id}/reassign        { driver_id }
POST   /admin/orders/{id}/intervene       { action }
GET    /admin/complaints

# المناطق والتوصيل
GET|POST|PATCH /admin/zones
GET|POST|PATCH /admin/delivery-fees

# العمولات والمدفوعات
GET|POST|PATCH /admin/commissions         # scope/value
GET    /admin/payouts
POST   /admin/payouts/{id}/mark-paid

# التقارير
GET    /admin/reports/overview|orders|revenue|customers|performance
GET    /admin/settings
```

## Webhooks

```
POST   /webhooks/payments/{gateway}       # payment status
POST   /webhooks/sms/{provider}           # delivery receipts
```

## Realtime Events (polling أو Pusher/Ably SaaS)

> Self-hosted Reverb غير مدعوم على Hostinger shared. إما polling (client كل 10-30 ثانية) أو Pusher/Ably SaaS. الأسماء دي channel names لو استخدمنا SaaS.

```
private-order.{id}     # تحديثات حالة الطلب للعميل/المغسلة/المندوب
private-driver.{id}    # طلبات جديدة قريبة
private-laundry.{id}   # طلبات واردة
```
