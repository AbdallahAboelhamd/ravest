# Enums List — كل الـ Enums في المشروع

> ملف توثيق لكل الـ Enums الموجودة في `app/Enums/`. آخر تحديث: 2026-11-29

## Status Enums

| Enum | Values | الوصف |
|---|---|---|
| `OrderStatus` | `pending_payment`, `created`, `awaiting_laundry_accept`, `laundry_accepted`, `awaiting_pickup_driver`, `pickup_in_transit`, `picked_up`, `washing`, `ironing`, `ready`, `awaiting_delivery_driver`, `out_for_delivery`, `delivered`, `cancelled`, `returned` | حالات الطلب — 14 حالة |
| `DriverStatus` | `pending`, `approved`, `suspended`, `rejected` | حالة السائق |
| `LaundryStatus` | `pending`, `approved`, `rejected`, `suspended` | حالة المغسلة |
| `PaymentStatus` | `pending`, `paid`, `failed`, `refunded`, `partially_refunded` | حالة الدفع |
| `PayoutStatus` | `pending`, `processing`, `paid`, `failed`, `cancelled` | حالة السحب |
| `DriverAssignmentStatus` | `assigned`, `en_route`, `arrived`, `completed`, `cancelled`, `rejected`, `expired` | حالة تعيين السائق |
| `DriverJobOfferStatus` | `sent`, `accepted`, `rejected`, `expired` | حالة عرض المهمة للسائق |
| `ComplaintStatus` | `pending`, `investigating`, `resolved`, `rejected` | حالة الشكوى |
| `SupportTicketStatus` | `open`, `in_progress`, `resolved`, `closed` | حالة تذكرة الدعم |
| `ReferralStatus` | `pending`, `qualified`, `rewarded`, `expired` | حالة الإحالة |
| `InvoiceStatus` | `draft`, `issued`, `paid`, `cancelled` | حالة الفاتورة |

## Type Enums

| Enum | Values | الوصف |
|---|---|---|
| `DriverVehicleType` | `motorcycle`, `car`, `van` | نوع مركبة السائق |
| `DriverDocumentType` | `national_id`, `license`, `vehicle_registration`, `insurance` | نوع مستند السائق |
| `ServiceUnit` | `piece`, `kg`, `order` | وحدة قياس الخدمة |
| `OfferDiscountType` | `percent`, `fixed` | نوع خصم العرض |
| `LaundryExtraPricingUnit` | `per_order`, `per_piece` | وحدة تسعير الإضافات |
| `PaymentType` | `charge`, `adjustment`, `refund`, `partial_refund` | نوع الدفع |
| `CommissionType` | `percent`, `fixed` | نوع العمولة |
| `CommissionScope` | `platform`, `laundry`, `category` | نطاق العمولة |
| `PayoutAccountType` | `iban`, `bank_account` | نوع حساب السحب |
| `WalletTransactionType` | `credit`, `debit` | نوع قيد المحفظة |
| `WalletTransactionReason` | `settlement`, `payout`, `refund_clawback`, `adjustment` | سبب قيد المحفظة |
| `PointTransactionReason` | `referral_use`, `order_discount`, `expiry`, `admin_adjustment` | سبب قيد النقاط |
| `RatingsTargetType` | `laundry`, `driver` | نوع الهدف في التقييم |
| `RatingsRaterType` | `customer`, `laundry`, `driver` | نوع المقيم |
| `AuditActorRole` | `customer`, `driver`, `laundry_staff`, `admin`, `admin_staff`, `system` | دور الفاعل في الـ audit |
| `DailyStatsScope` | `platform`, `laundry`, `zone` | نطاق الإحصائيات اليومية |

## Enums بدون قيم ثابتة (أو غير محتاجة الآن)

- `OrderStatus` — تم توثيقه بالكامل
- `PaymentStatus` — تم توثيقه بالكامل
- `CommissionStatus` — مفيش، بديله `is_active` flag

## ملاحظات

- كل الـ enums في `app/Enums/` مع PHP 8 enum syntax
- الـ values بالإنجليزية (snake_case) — الترجمة في التطبيق
- الـ casts تتم في الـ models: `protected $casts = ['status' => OrderStatus::class]`
