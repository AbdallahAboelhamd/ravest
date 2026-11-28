# 07 — قرارات مفتوحة (Open Questions)

> لازم تتحسم قبل/بداية التطوير. كل قرار له impact على schema وAPI.

## قرارات تقنية حرجة

| # | السؤال | الخيارات | ملاحظات |
|---|---|---|---|
| 1 | **بوابة الدفع** | Moyasar / Tap / HyperPay / Stripe | السعودية → Moyasar/Tap الأسهل. تحتاج: مدفوعات، refunds، saved cards، Apple Pay (موجود في التصميم) |
| 2 | **OTP / SMS** | Twilio / Unifonic / Msegat / SMS.to | مطلوب للتسجيل والتحقق — التكلفة تختلف حسب السعودية |
| 3 | **قاعدة البيانات** | MySQL 8 / PostgreSQL | Postgres أفضل للـ geo queries والتقارير — بس MySQL منتشر أكثر عند الاستضافة |
| 4 | **الخريطة والمسافات** | Google Maps / Mapbox / OSRM self-hosted | google faster للتكامل، OSRM أوفر لو عندنا volume |
| 5 | **FCM vs APNs مباشرة** | FCM (يدعم الاتنين) | عملياً FCM لكل الموبايل + Web push للوحة |
| 6 | **Realtime** | Reverb (self) / Pusher / Ably | Reverb مجاني self-hosted — كافي للبداية |
| 7 | **ZATCA e-invoicing** | Phase 2 integration / mock أولاً | الفوترة الضريبية مطلوبة قانونياً في السعودية — Phase مهمة |
| 8 | **تخزين الملفات** | S3 / DigitalOcean Spaces / Wasabi / local | صور مستندات وهوية → تخزين خاص + signed URLs |
| 9 | **Multi-tenancy** | schema-per-laundry؟ ولا laundry_id FK؟ | FK أبسط — laundries جدول + كل حاجة مرتبطة بيه |

## قرارات منتج

| # | السؤال |
|---|---|
| 10 | هل "Laundry App" هو **تطبيق صاحب المغسلة** ولا **نسخة ويب من لوحة المغسلة**؟ — Figma فيها شاشات موبايل بس والتصميم ناقص (مفيش Settings) |
| 11 | نموذج التسعير: بالقطعة ولا بالكيلو ولا الاثنين حسب المغسلة؟ (التقرير بيقول "حسب نظام تسعير المغسلة") |
| 12 | التوزيع التلقائي للمندوب: أقرب متاح؟ ولا أولوية للمناطق؟ ولا round-robin؟ |
| 13 | إلغاء الطلب: مين يقدر يلغي وفي أنهي حالة؟ (مهم للـ state machine) |
| 14 | الدفع: advance (دفع كامل عند الطلب) ولا COD ولا الاتنين؟ (التصميم فيه الاتنين) |
| 15 | نقاط المكافأة: إزاي بتتحسب؟ (التصميم بيقول "بعد اكتمال الطلب" — محتاجة formula) |

## ملاحظات من تحليل Figma

- **User App** مكتمل تقريباً — كل flows متصممة
- **Driver App** مكتمل — settings مبسطة عمداً
- **Laundry App** ناقص: مفيش شاشة Profile/Settings/حسابي — لازم تتصمم قبل الـ API يتبني ليها
- الشاشات العربية RTL — كل text fields لازم تدعم RTL + English
- فيه نسخ متعددة من نفس الشاشة (iterations) — لازم نتأكد أنهي نسخة هي النهائية
