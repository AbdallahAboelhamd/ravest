# Migration Order — ترتيب الـ migrations

> ترتيب تنفيذ الـ migrations بالاعتماد على الـ FKs. مقسّم على 4 مجموعات للـ 3 agents. آخر تحديث: 2026-12-01
>
> ⚠️ **Cash Model v0.2**: الترتيب نفسه — بس أعمدة `orders`/`payments`/`order_settlements`/`driver_assignments`/`order_pickups` اتغيرت حسب `module-contracts.md §0.2` (platform_fee + cash_amount_due + cash milestones + trip_fee_*). اقرأ `docs/04-database-schema.md` للأعمدة الدقيقة.

## القاعدة الأساسية

- الـ migrations تُنفذ بالترتيب الزمني (timestamp)
- الجداول اللي ليس لها FKs تُنفذ أولاً
- الجداول اللي لها FKs تُنفذ بعد الجداول اللي تشير إليها
- `pivot` tables تُنفذ بعد الجداول الأساسية
- على Hostinger shared: queue و cache و locks على database (مفيش Redis)

## الترتيب الصحيح (مقسّم على 4 مجموعات)

### مجموعة 2026_12_01_*: Phase 0 (الأساسيات)

1. `create_users_table` — الجدول الأساسي للمستخدمين
2. Spatie migrations — `vendor:publish spatie/laravel-permission --tag=migrations` (roles, permissions, model_has_roles, model_has_permissions)
3. `create_personal_access_tokens_table` — Sanctum
4. `create_jobs_table` — queue
5. `create_failed_jobs_table` — queue
6. `create_cache_table` — cache
7. `create_cache_locks_table` — cache locks
8. `create_otp_codes_table` — OTP
9. `create_devices_table` — FCM devices
10. `create_settings_table` — settings (key unique + audit log)
11. `create_audit_logs_table` — append-only (كل الـ modules هتكتب فيه من أول يوم)
12. `create_addresses_table` — user_id FK (بدون service_zone_id)
13. `alter_addresses_add_service_zone_id` — إضافة service_zone_id بعد إنشاء service_zones في Agent A

### مجموعة 2026_12_02_*: Agent A (Catalog + Orders)

14. `create_categories_table` — لا FKs
15. `create_garment_types_table` — لا FKs
16. `create_service_zones_table` — لا FKs
17. `alter_addresses_add_service_zone_id` — (migration #13)
18. `create_laundries_table` — owner_id FK (users)
19. `create_laundry_staff_table` — laundry_id + user_id FKs
20. `create_laundry_zones_table` — laundry_id + service_zone_id FKs
21. `create_services_table` — laundry_id + category_id FKs
22. `create_service_prices_table` — laundry_id + service_id + garment_type_id FKs
23. `create_laundry_extras_table` — laundry_id FK
24. `create_offers_table` — laundry_id FK
25. `create_orders_table` — customer_id + laundry_id + addresses FKs + service_zones FKs + offer_id FK
26. `create_order_items_table` — order_id + service_id + garment_type_id FKs
27. `create_order_extras_table` — order_id + laundry_extra_id FK
28. `create_order_status_history_table` — order_id FK (restrictOnDelete، append-only)
29. `create_offer_redemptions_table` — offer_id + user_id + order_id FKs

### مجموعة 2026_12_03_*: Agent B (Logistics + order pickups/deliveries)

30. `create_drivers_table` — user_id FK
31. `create_driver_documents_table` — driver_id FK
32. `create_driver_job_offers_table` — order_id + driver_id FKs
33. `create_driver_assignments_table` — order_id + driver_id FKs
34. `create_driver_locations_table` — driver_id FK
35. `create_order_pickups_table` — order_id + driver_assignment_id FK (بعد driver_assignments)
36. `create_order_deliveries_table` — order_id + driver_assignment_id FK (بعد driver_assignments)
37. `create_order_price_adjustments_table` — order_id FK
38. `create_laundry_order_notes_table` — order_id FK
39. `create_laundry_cycles_table` — order_id FK

### مجموعة 2026_12_04_*: Agent C (Billing + Engagement + Admin)

40. `create_payments_table` — order_id + user_id FKs
41. `create_payment_webhook_events_table` — لا FKs (مرجع للـ gateway_ref)
42. `create_order_settlements_table` — order_id FK
43. `create_wallets_table` — owner_type + owner_id (polymorphic، بدون FK حقيقي)
44. `create_wallet_transactions_table` — wallet_id + payment_id FKs
45. `create_payout_accounts_table` — owner_type + owner_id (polymorphic، بدون FK حقيقي)
46. `create_commissions_table` — category_id + laundry_id FKs (ليها FKs مش "لا FKs")
47. `create_payouts_table` — wallet_id + payout_account_id FKs
48. `create_invoices_table` — order_id + laundry_id FKs
49. `create_ratings_table` — order_id + rater_id + target_id FKs
50. `create_complaints_table` — user_id + order_id FKs
51. `create_referral_codes_table` — user_id FK
52. `create_referrals_table` — referrer_id + referred_user_id + referral_code_id + order_id FKs
53. `create_point_transactions_table` — user_id FK
54. `create_faqs_table` — لا FKs
55. `create_policies_table` — version + published_at من أول migration (لا soft delete)
56. `create_policy_acceptances_table` — user_id + policy_id FK
57. `create_support_tickets_table` — user_id FK
58. `create_support_messages_table` — support_ticket_id FK
59. `create_notifications_table` — user_id FK
60. `create_daily_stats_table` — لا FKs (scope_id FK مش إلزامي)

## ملاحظات مهمة

- `commissions` ليها FKs حقيقية (`category_id`, `laundry_id`) — مش "لا FKs"
- `owner_id` على `wallets` و`payout_accounts` polymorphic بدون FK حقيقي — لازم يتأكد في الكود
- `order_status_history` append-only — `restrictOnDelete`، مش `cascadeOnDelete`
- `password_reset_tokens` مش موجودة — الاستعادة بـ OTP
- Spatie migrations من `vendor:publish` مش يدوية
- `policies` بـ `version` و`published_at` من أول migration — الإصدارات الجديدة تُنشأ، مش تعديل على القديمة (لا soft delete)
- `AdminUserSeeder` بدون كلمة مرور ثابتة — تستخدم قيم من `.env` أو أمر artisan
- `DemoDataSeeder` للـ local فقط — مش للـ production
