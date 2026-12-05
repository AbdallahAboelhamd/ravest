# AGENT_KILOCODE — API Test Coverage Task

You are working in the git worktree `F:\work\Ravest-kilocode` on branch `kilocode/api-tests`.
Laravel 13 / PHP 8.3 / PHPUnit (NOT Pest) / SQLite :memory: tests / sync queue.
Base commit: `c9af7b3` (334 tests green).

## STRICT RULES
- ONLY create/edit files under `tests/Feature/Engagement/`, `tests/Feature/Identity/` (or root `tests/Feature/` for Auth/Profile/Device/Notification/Rating if no dir exists), `tests/Feature/Notifications/`, `tests/Feature/Admin/` (ONLY `PayoutExportTest.php` + zone fees test), `tests/Feature/Catalog/` (ONLY zone fees test).
- NEVER touch `Modules/`, `app/`, `database/`, `tests/Feature/LaundryOps/`, `tests/Feature/Logistics/`, `tests/Feature/Catalog/` (except the ONE zone-fees file listed below).
- Do NOT modify or delete existing tests.
- Run `php artisan test --compact <your files>` until green, then `vendor/bin/pint --dirty --format agent`.
- Commit your work on this branch only. Do NOT merge to main.
- If a test reveals a real bug: document it (endpoint, expected vs actual). Do NOT work around it.

## ASSIGNED ENDPOINTS (10)

### 1. Customer complaints — `tests/Feature/Engagement/ComplaintApiTest.php` (new)
Routes: `Modules/Engagement/routes/api.php` lines 15-16. Controller `ComplaintController` (READ IT).
- `GET customer/complaints` — MUST verify user only sees OWN complaints (privacy/IDOR)
- `GET customer/complaints/{complaint}` — other user's complaint → 403
Existing `ComplaintTest.php` covers POST store — do not duplicate.

### 2. Customer support tickets — extend or new `tests/Feature/Engagement/SupportTicketApiTest.php`
Routes lines 19-22. Existing `SupportTest.php` covers POST store + show — READ FIRST.
- `GET customer/support/tickets` (index — own tickets only)
- `POST customer/support/tickets/{ticket}/messages` (reply; other user's ticket → 403/404)

### 3. Profile & devices — `tests/Feature/ProfileApiTest.php` (new, root Feature dir)
Routes: `Modules/Identity/routes/api.php`.
- `PATCH auth/me` — update name/phone; duplicate email → 422; validation
- `DELETE auth/devices/{device}` — own device ok; other user's device → 404/403
Existing `AuthTest.php`, `DeviceTest.php` — READ FIRST, do not duplicate.

### 4. Notifications index — extend `tests/Feature/Notifications/NotificationTest.php` or new file
- `GET customer/notifications` — returns own notifications only, paginated
Existing `NotificationTest.php` covers mark-read — READ FIRST.

### 5. Order ratings show — `tests/Feature/Orders/RatingShowTest.php` or extend `RatingTest.php`
Route: `GET orders/{order}/ratings` in Engagement routes.
- Owner sees ratings; other customer → 403/404; unauthenticated → 401
Existing `RatingTest.php` covers POST store — READ FIRST.

### 6. Admin payouts CSV export — `tests/Feature/Admin/PayoutExportTest.php` (new)
Route: `GET admin/payouts/export` in `Modules/Admin/routes/api.php` (~line 118), controller `PayoutAdminController::export` — READ IT for filter params + CSV format.
- Requires `payouts.view` (check seeder for exact permission name)
- CSV headers + row count matches filter
- No permission → 403
Use `AdminTestCase` as base class (it seeds roles/permissions).

### 7. Admin zone delivery-fees — `tests/Feature/Catalog/ZoneFeesTest.php` (new)
Route: `PATCH admin/zones/{zone}/delivery-fees` in `Modules/Catalog/routes/api.php:119`, controller `AdminServiceZoneController::updateFees` — READ IT + its FormRequest.
- Requires `zones.manage` (check exact permission in seeder)
- Updates pickup_fee/delivery_fee; audit logged
- Validation errors → 422; no permission → 403
Check `tests/Feature/CatalogApiTest.php` for how admin catalog tests are written.

## REQUIRED COVERAGE per endpoint
- Unauthenticated → 401
- Wrong role / cross-user / IDOR → 403 or 404
- Happy path → correct status + DB side effects
- Validation → 422
- Privacy isolation (user A cannot see user B's data) — CRITICAL for complaints/support/notifications

## CONVENTIONS
- PHPUnit, `public function test_...(): void`, factories, `Role::findOrCreate($role->value, 'web')`.
- For Admin tests extend `Tests\Feature\Admin\AdminTestCase` (seeds permissions).
- For others check sibling test files in the same dir for the right base class.
- `phpunit.xml` uses sqlite :memory:, sync queue.

## REPORT BACK
List: files created, test count, pass/fail, bugs found (endpoint + expected vs actual), anything untestable + why.
