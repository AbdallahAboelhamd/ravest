# Structure — هيكل المشروع

> ملف حي — يتحدث مع كل تغيير في تنظيم الملفات. آخر تحديث: 2026-11-29

## الحالة الحالية (Laravel 13 skeleton)

```
F:\work\Ravest\
├── app/
│   ├── Http/Controllers/     # controllers فاضية
│   ├── Models/               # User فقط
│   ├── Providers/
│   └── ...
├── bootstrap/
├── config/
├── database/
│   ├── migrations/           # users, cache, jobs
│   ├── factories/
│   └── seeders/
├── docs/                     # 📄 كل ملفات التخطيط والـ living docs
│   ├── README.md             # فهرس التخطيط
│   ├── 01..07-*.md           # وثائق التخطيط الأولية
│   ├── codebase.md           # ← هذا الملف (هيكل + نظرة)
│   ├── structure.md          # ← هيكل الملفات التفصيلي
│   ├── apis.md               # ← API endpoints الحية
│   ├── security.md           # ← الأمان والصلاحيات
│   ├── features.md           # ← الـ features المتتبعة
│   ├── source/               # PDF الأصلي
│   └── figma/                # تحليل Figma
├── public/
├── resources/
├── routes/
│   ├── api.php
│   ├── console.php
│   └── web.php
├── storage/
└── tests/
```

## Target Structure (لما نبدأ البناء)

```
app/
├── Modules/                  # Modular monolith
│   ├── Identity/
│   │   ├── Models/
│   │   ├── Http/Controllers/
│   │   ├── Services/
│   │   └── routes.php
│   ├── Catalog/
│   ├── Orders/
│   ├── Logistics/
│   ├── LaundryOps/
│   ├── Billing/
│   ├── Engagement/
│   └── Admin/
├── Http/
│   ├── Controllers/          # controllers مشتركة
│   ├── Middleware/
│   └── Requests/
├── Models/                   # shared models (User, Role...)
└── Providers/

database/
├── migrations/               # migrations مركزية (مش per-module لسه)
├── factories/
└── seeders/
    ├── DatabaseSeeder.php    # ينده الـ seeders الفرعية
    ├── DemoDataSeeder.php    # بيانات واقعية للعرض
    └── modules/              # seeder لكل module
```

## قواعد التنظيم

- **migrations مركزية** في `database/migrations/` — مش جوه كل module (أسهل تتبع)
- **routes** لكل module ملف منفصل `Modules/X/routes.php` يتسجل في `RouteServiceProvider` أو `bootstrap/app.php`
- **API prefix** `/api/v1` ثابت — أي تغيير يبقى v2
- **docs/** هو المصدر الوحيد للتوثيق — مفيش docs تانية بره
- أسماء الملفات/الكلاسات: Laravel conventions + descriptive names

## الأدوات المساعدة في الـ repo

| المسار | الوصف |
|---|---|
| `.agents/skills/` | Laravel Boost skills |
| `.claude/`, `.kiro/`, `opencode.json` | Agent configs من Boost |
| `.mcp.json` | MCP servers config |
| `boost.json` | Boost config |
