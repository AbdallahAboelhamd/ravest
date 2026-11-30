# Enums List — كل الـ Enums في المشروع

> ملف توثيق لكل الـ Enums الموجودة. الـ enums المشتركة في `app/Enums/`، وenums الخاصة بكل module في `Modules/{Module}/Enums`. آخر تحديث: 2026-11-29

## Enums المشتركة في `app/Enums/`

| Enum | Values | الوصف |
|---|---|---|
| `UserRole` | `customer`, `driver`, `laundry_owner`, `laundry_staff`, `admin`, `admin_staff` | أدوار المستخدمين |
| `ActorRole` | `customer`, `driver`, `laundry_staff`, `admin`, `admin_staff`, `system` | دور الفاعل في audit_logs و order_status_history |

## Enums الخاصة بكل module

### Identity Module

لا يوجد enums خاصة — يستخدم `UserRole` المشتركة.

### Catalog Module

لا يوجد enums خاصة — يستخدم values string مباشرة في DB.

### Orders Module

| Enum | Values | الوصف |
|---|---|---|
| `OrderStatus` | `pending_payment`, `created`, `awaiting_laundry_accept`, `laundry_accepted`, `awaiting_pickup_driver`, `pickup_in_transit`, `picked_up`, `washing`, `ironing`, `ready`, `awaiting_delivery_driver`, `out_for_delivery`, `delivered`, `cancelled`, `returned` | حالات الطلب — 14 حالة |
| `OrderPaymentStatus` | `pending`, `paid`, `failed`, `refunded`, `partially_refunded` | حالة الدفع للطلب |
| `AssignmentLeg` | `pickup`, `delivery` | رحلة التعيين |
| `AssignedBy` | `auto`, `manual` | نوع تعيين السائق |
| `PriceAdjustmentStatus` | `pending_customer`, `approved`, `rejected`, `auto_approved` | حالة تعديل السعر |
| `SettlementStatus` | `pending`, `settled`, `reversed` | حالة تسوية الطلب |
| `LaundryCycleStage` | `received`, `inspecting`, `washing`, `ironing`, `packing`, `ready` | مراحل دورة الغسيل |

### Logistics Module

| Enum | Values | الوصف |
|---|---|---|
| `DriverStatus` | `pending`, `approved`, `suspended`, `rejected` | حالة السائق |
| `DriverVehicleType` | `motorcycle`, `car`, `van` | نوع مركبة السائق |
| `DriverDocumentType` | `national_id`, `license`, `vehicle_registration`, `insurance` | نوع مستند السائق |
| `DriverAssignmentStatus` | `assigned`, `en_route`, `arrived`, `completed`, `cancelled`, `rejected`, `expired` | حالة تعيين السائق |
| `DriverJobOfferStatus` | `sent`, `accepted`, `rejected`, `expired` | حالة عرض المهمة للسائق |

### Billing Module

| Enum | Values | الوصف |
|---|---|---|
| `PaymentStatus` | `pending`, `paid`, `failed` | حالة الدفع (payments table) |
| `PaymentType` | `charge`, `refund` | نوع الدفع — **cash model v0.2**: رسوم المنصة فقط |
| `CommissionType` | `percent`, `fixed` | نوع العمولة |
| `CommissionScope` | `global`, `laundry`, `category` | نطاق العمولة (platform غُيّر لـ global) |
| `PayoutStatus` | `pending`, `processing`, `paid`, `failed`, `cancelled` | حالة السحب |
| `PayoutAccountType` | `iban`, `bank_account` | نوع حساب السحب |
| `WalletTransactionType` | `credit`, `debit` | نوع قيد المحفظة |
| `WalletTransactionReason` | `settlement`, `payout`, `refund_clawback`, `adjustment` | سبب قيد المحفظة |
| `InvoiceType` | `customer`, `laundry_commission` | نوع الفاتورة |
| `InvoiceStatus` | `draft`, `issued`, `paid`, `cancelled` | حالة الفاتورة |

### Engagement Module

| Enum | Values | الوصف |
|---|---|---|
| `RatingsTargetType` | `laundry`, `driver` | نوع الهدف في التقييم |
| `RatingsRaterType` | `customer` | نوع المقيم (العميل فقط — طبقاً للـ PDF) |
| `ComplaintStatus` | `pending`, `investigating`, `resolved`, `rejected` | حالة الشكوى |
| `ReferralStatus` | `pending`, `qualified`, `rewarded`, `expired` | حالة الإحالة |
| `PointTransactionReason` | `referral_use`, `order_discount`, `expiry`, `admin_adjustment` | سبب قيد النقاط |
| `SupportTicketStatus` | `open`, `in_progress`, `resolved`, `closed` | حالة تذكرة الدعم |

### Admin Module

لا يوجد enums خاصة — يستخدم values string مباشرة في DB.

## ملاحظات

- الـ enums تعيش داخل كل module (`Modules/{Module}/Enums`)، والمشترك فقط في `app/Enums/`
- الـ values بالإنجليزية (snake_case) — الترجمة في التطبيق
- الـ casts تتم في الـ models: `protected $casts = ['status' => OrderStatus::class]`
- `CommissionStatus` ملغي — بديله `is_active` flag
