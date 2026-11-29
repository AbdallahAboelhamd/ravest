# Codebase — RAVEST Backend

> ملف حي — يتحدث مع كل ميزة/تعديل جديد. آخر تحديث: 2026-11-29

## نظرة عامة

- **Framework**: Laravel 13.44 · PHP 8.3 · MySQL (production) / SQLite (local dev)
- **Auth**: Laravel Sanctum (Bearer tokens للموبايل + SPA cookies للوحة)
- **OTP**: إيميل عبر **Brevo**
- **Notifications**: Firebase **FCM**
- **Maps**: Google Maps
- **Queues**: cron-based على Hostinger shared (`queue:work --stop-when-empty`)
- **Realtime**: مؤجل — polling أو Pusher/Ably (مفيش WebSocket على shared)

## الـ Modules (مخطط — لسه في docs)

```
app/
├── Modules/
│   ├── Identity/        # users, OTP, addresses, devices
│   ├── Catalog/         # laundries, services, pricing, areas
│   ├── Orders/          # orders, items, status machine, timeline
│   ├── Logistics/       # drivers, assignment, earnings
│   ├── LaundryOps/      # wash cycle, inspection, final pricing
│   ├── Billing/         # payments, wallets, commissions, payouts
│   ├── Engagement/      # ratings, complaints, points, referrals
│   └── Admin/           # admin panel APIs, reports, settings
```

> حالياً المشروع Laravel skeleton نضيف — مفيش modules اتبنت لسه.

## التقنيات

| المجال | الاختيار | الحالة |
|---|---|---|
| API versioning | `/api/v1` | مخطط |
| Permissions | Spatie Permission أو roles+middleware | لم يُحسم |
| Broadcasting | polling / Pusher / Ably | مؤجل |
| Storage | S3-compatible (صور هوية/مستندات) | مؤجل |
| Payments | Moyasar / Tap / HyperPay | ⏳ قرار العميل |
| Invoicing | ZATCA e-invoice | Phase لاحقة |

## بيئة التطوير

- `php artisan serve` للتطوير المحلي
- SQLite محلياً — MySQL على Hostinger
- `php artisan db:seed` للبيانات التجريبية
- الاختبارات: PHPUnit 12 + Pest (موجود في skeleton)

## أدوات AI

- **Laravel Boost** مثبت — guidelines + skills + MCP للـ agents
- Skills متاحة: `laravel-best-practices`, `testing-best-practices`, `tailwindcss-development`, `deploying-to-cloud`
