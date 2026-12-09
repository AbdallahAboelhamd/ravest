# RAVEST — Documentation

توثيق تخطيط مشروع **رافست (RAVEST)**: منصة خدمات غسيل وكي وتوصيل ملابس تربط بين العملاء والمغاسل ومندوبي التوصيل والإدارة المركزية.

## محتويات المجلد

| الملف | الوصف |
|---|---|
| [01-project-brief.md](01-project-brief.md) | ملخص المشروع والأهداف والمكونات (مستخرج من التقرير الفني PDF) |
| [02-figma-screens.md](02-figma-screens.md) | جرد شاشات تطبيق Figma لكل تطبيق (User / Driver / Laundry) مع Node IDs |
| [03-architecture.md](03-architecture.md) | معمارية الباك إند المقترحة على Laravel |
| [04-database-schema.md](04-database-schema.md) | تصميم جداول قاعدة البيانات المقترحة |
| [05-api-endpoints.md](05-api-endpoints.md) | مسودة REST API endpoints مقسمة حسب نوع المستخدم |
| [06-roadmap.md](06-roadmap.md) | مراحل التنفيذ والمدة المقترحة |
| [07-open-questions.md](07-open-questions.md) | قرارات مفتوحة وقرارات متخذة |

## ملفات حية (تتحدث مع كل تطوير)

| الملف | الوصف |
|---|---|
| [codebase.md](codebase.md) | نظرة على الكود + التقنيات + الـ modules |
| [structure.md](structure.md) | هيكل الملفات الحالي والمستهدف |
| [apis.md](apis.md) | الـ endpoints المنفذة فعلياً |
| [security.md](security.md) | الأمان والصلاحيات والقواعد |
| [features.md](features.md) | tracker لكل feature — ⬜🔄✅⏸️❌ |

## مجلدات مساعدة

- `source/` — الملفات الأصلية (التقرير الفني PDF)
- `figma/` — مخرجات تحليل ملف Figma (نصوص الشاشات، الـ JSON الخام، سكربتات الاستخراج)
- `agents/` — تعليمات/قواعد لوكلاء البرمجة (AGENT_*.md)
- `requirements/` — وثائق المتطلبات والقرارات (Flutter requirements, backend remaining, manager decisions)
- `tools/` — سكربتات مساعدة (load-test.php)
- `performance-testing/` — مجموعة k6 لاختبارات الأداء والضغط + تقارير baseline
