# APIs — endpoints الحية

> ملف حي — بيتحدث مع كل endpoint جديد/متغير. آخر تحديث: 2026-11-29
> المسودة الكاملة في [05-api-endpoints.md](05-api-endpoints.md) — ده الملف اللي بيعكس **المنفذ فعلياً**.

## الحالة: لم يُنفذ أي endpoint بعد

المشروع Laravel skeleton — مفيش API routes اتبنت.

## الخطة

```
/api/v1/
├── auth/          # OTP email + Sanctum tokens
├── customer/      # laundries, orders, addresses, points
├── driver/        # jobs, pickup/delivery, earnings
├── laundry/       # orders inbox, wash cycle, services
├── admin/         # users, orders, zones, commissions, reports
└── webhooks/      # payments, mail status
```

## معايير الـ API (تتبع من أول endpoint)

- Base: `/api/v1`
- Auth: `Authorization: Bearer <sanctum-token>`
- Language: `Accept-Language: ar|en`
- Response: `{ data, meta, errors }` — errors: `{ field: [messages] }`
- Pagination: `?page=&per_page=` — default 15
- Rate limiting: على auth endpoints خصوصاً (OTP)
- كل order transition → `order_status_history` + notification

## endpoints منفذة

| Method | Path | الوصف | الحالة |
|---|---|---|---|
| — | — | — | ⏳ لم يبدأ |

## endpoints مخططة (من 05-api-endpoints.md)

التفاصيل الكاملة في [05-api-endpoints.md](05-api-endpoints.md) — لما endpoint يتنفذ بينقل هنا ويتعلم ✅.
