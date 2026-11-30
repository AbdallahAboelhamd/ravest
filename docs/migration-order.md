# Migration Order — ترتيب الـ migrations

> ترتيب تنفيذ الـ migrations بالاعتماد على الـ FKs. آخر تحديث: 2026-11-29

## القاعدة الأساسية

- الـ migrations تُنفذ بالترتيب الزمني (timestamp)
- الجداول اللي ليس لها FKs تُنفذ أولاً
- الجداول اللي لها FKs تُنفذ بعد الجداول اللي تشير إليها
- `pivot` tables تُنفذ بعد الجداول الأساسية

## ترتيب التنفيذ المقترح

### المجموعة 1: الأساسيات (لا FKs)

1. `create_users_table` — الجدول الأساسي للمستخدمين
2. `create_roles_table` — Spatie roles
3. `create_permissions_table` — Spatie permissions
4. `create_model_has_roles_table` — Spatie pivot
5. `create_model_has_permissions_table` — Spatie pivot
6. `create_otp_codes_table` — OTP
7. `create_devices_table` — FCM devices
8. `create_settings_table` — settings (append-only)

### المجموعة 2: Identity (تتبع users)

9. `create_addresses_table` — user_id FK
10. `create_wallets_table` — owner_id FK (مش user_id مباشرة بس ستنشئ لاحقاً)
11. `create_payout_accounts_table` — owner_id FK
12. `create_referral_codes_table` — user_id FK
13. `create_notifications_table` — user_id FK
14. `create_policy_acceptances_table` — user_id FK

### المجموعة 3: Catalog (تتبع users + نفسها)

15. `create_categories_table` — لا FKs
16. `create_garment_types_table` — لا FKs
17. `create_service_zones_table` — لا FKs
18. `create_laundries_table` — owner_id FK (users)
19. `create_laundry_staff_table` — laundry_id + user_id FKs
20. `create_laundry_zones_table` — laundry_id + service_zone_id FKs
21. `create_services_table` — laundry_id + category_id FKs
22. `create_service_prices_table` — laundry_id + service_id + garment_type_id FKs
23. `create_laundry_extras_table` — laundry_id FK
24. `create_offers_table` — laundry_id FK

### المجموعة 4: Orders (تتبع users + catalog)

25. `create_orders_table` — customer_id + laundry_id + addresses FKs + service_zones FKs + offer_id FK
26. `create_order_items_table` — order_id + service_id + garment_type_id FKs
27. `create_order_extras_table` — order_id + laundry_extra_id FK
28. `create_order_status_history_table` — order_id FK
29. `create_order_pickups_table` — order_id FK
30. `create_order_deliveries_table` — order_id FK
31. `create_order_price_adjustments_table` — order_id FK
32. `create_laundry_order_notes_table` — order_id FK
33. `create_laundry_cycles_table` — order_id FK
34. `create_offer_redemptions_table` — offer_id + user_id + order_id FKs

### المجموعة 5: Logistics (تتبع users + orders)

35. `create_drivers_table` — user_id FK
36. `create_driver_documents_table` — driver_id FK
37. `create_driver_job_offers_table` — order_id + driver_id FKs
38. `create_driver_assignments_table` — order_id + driver_id FKs
39. `create_driver_locations_table` — driver_id FK

### المجموعة 6: Billing (تتبع users + orders + logistics)

40. `create_payments_table` — order_id + user_id FKs
41. `create_payment_webhook_events_table` — لا FKs (مرجع للـ gateway_ref)
42. `create_order_settlements_table` — order_id FK
43. `create_wallet_transactions_table` — wallet_id + payment_id FKs
44. `create_commissions_table` — لا FKs (مرجع في الكود)
45. `create_payouts_table` — wallet_id + payout_account_id FKs
46. `create_invoices_table` — order_id + laundry_id FKs

### المجموعة 7: Engagement (تتبع users + orders + logistics)

47. `create_ratings_table` — order_id + rater_id + target_id FKs
48. `create_complaints_table` — user_id + order_id FKs
49. `create_referrals_table` — referrer_id + referred_user_id + referral_code_id + order_id FKs
50. `create_point_transactions_table` — user_id FK
51. `create_faqs_table` — لا FKs
52. `create_policies_table` — لا FKs
53. `create_support_tickets_table` — user_id FK
54. `create_support_messages_table` — support_ticket_id FK

### المجموعة 8: Admin (تتبع كل شيء)

55. `create_audit_logs_table` — actor_user_id + subject_id FKs (morph)

### المجموعة 9: Reporting

56. `create_daily_stats_table` — لا FKs (scope_id FK مش إلزامي)

## تعديلات لاحقة (Alterations)

بعد كل المجموعة الأساسية، ممكن نحتاج تعديلات:

- إضافة `polygon` لـ `service_zones_table` (لو احتجنا GeoJSON)
- إضافة `version` و`published_at` لـ `policies_table` (لو مش موجودين من الأول)
- أي تعديل على الـ schema بعد الاعتماد

## Seeders

الـ seeders بنفس الترتيب تقريباً:

1. `RolesAndPermissionsSeeder` — Spatie roles + permissions
2. `SettingsSeeder` — القيم الافتراضية في `settings`
3. `CategoriesSeeder` — التصنيفات الأساسية
4. `GarmentTypesSeeder` — أنواع الملابس الأساسية
5. `ServiceZonesSeeder` — المناطق الأساسية (حائل)
6. `AdminUserSeeder` — مستخدم أدمن أساسي
7. `DemoDataSeeder` — بيانات تجريبية (مغاسل، سائقين، عملاء، طلبات)

## ملاحظات مهمة

- كل migration جاهز لـ rollback
- الـ FKs تُحدد بحسب الـ schema النهائي
- الـ softDeletes تُضاف للجداول المطلوبة
- الـ indexes تُضاف في نفس الـ migration
- الـ enums تُستخدم في الـ casts في الـ models
