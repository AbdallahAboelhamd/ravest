# AGENT_OPENCODE — API Test Coverage Task

You are working in the git worktree `F:\work\Ravest-opencode` on branch `opencode/api-tests`.
Laravel 13 / PHP 8.3 / PHPUnit (NOT Pest) / SQLite :memory: tests / sync queue.
Base commit: `c9af7b3` (334 tests green).

## STRICT RULES
- ONLY create/edit files under `tests/Feature/LaundryOps/` and `tests/Feature/Logistics/`.
- NEVER touch `Modules/`, `app/`, `database/`, or other test dirs — production bugs get REPORTED, not fixed.
- Do NOT modify or delete existing tests.
- Run `php artisan test --compact <your files>` until green, then `vendor/bin/pint --dirty --format agent`.
- Commit your work on this branch only. Do NOT merge to main.
- If a test reveals a real bug: document it in your final report (endpoint, expected vs actual). Do NOT work around it.

## ASSIGNED ENDPOINTS (12)

### A. LaundryOps HTTP layer — `tests/Feature/LaundryOps/LaundryOperationsHttpTest.php` (new file)
Routes in `Modules/LaundryOps/routes/api.php`, controller `LaundryOrderController`.
Existing service-level tests live in `tests/Feature/LaundryOps/LaundryOperationsTest.php` — READ IT FIRST, do not duplicate service assertions; test the HTTP layer: auth, ownership/tenant isolation, validation, status codes, response shape.
Endpoints:
- `GET laundry/orders` (index)
- `POST laundry/orders/{order}/accept`
- `POST laundry/orders/{order}/reject`
- `POST laundry/orders/{order}/cycle`
- `POST laundry/orders/{order}/adjustments` + `GET .../adjustments`
- `POST laundry/orders/{order}/receipt`
- `POST orders/{order}/adjustments/{adjustment}/approve` + `/reject` (customer side)

### B. Driver actions HTTP — `tests/Feature/Logistics/DriverActionsHttpTest.php` (new file)
Routes in `Modules/Logistics/routes/api.php`, controller `DriverController`.
Existing tests: `DispatchTest.php`, `DriverCashFlowTest.php`, `DriverHomeApiTest.php` — READ FIRST to reuse factories/helpers (driver onboarding, documents, offers, assignments).
Endpoints:
- `PATCH driver/assignments/{assignment}/status`
- `POST driver/assignments/{assignment}/pickup`
- `POST driver/assignments/{assignment}/handover`
- `POST driver/assignments/{assignment}/deliver`
- `PUT driver/availability`
- `POST driver/location` (has `throttle:30,1` — verify throttle behavior carefully; do not spam)

## REQUIRED COVERAGE per endpoint
- Unauthenticated → 401
- Wrong role / non-owner / cross-tenant → 403 (or 404 where binding hides it)
- Happy path → correct status + DB side effects
- Invalid state transition → 409
- Validation errors → 422
- IDOR attempts (other user's assignment/order/offer)

## CONVENTIONS
- Extend the module's existing TestCase if one exists (`tests/Feature/LaundryOps/` has none — check `tests/TestCase.php`, `IdentityTestCase.php`, `OrderTestCase.php`, `EngagementTestCase.php` for shared helpers like `userWithRole`, `userWithPermission`).
- Use model factories; create roles via `Role::findOrCreate($role->value, 'web')` pattern from `AdminTestCase`/`CatalogApiTest`.
- PHPUnit attributes/annotations per existing files (`public function test_...(): void`).
- Seed `SettingsSeeder` + `RolesAndPermissionsSeeder` if your module needs permissions (check what existing tests in your dirs do).

## REPORT BACK
List: files created, test count, pass/fail, any bugs found (endpoint + expected vs actual), any endpoints you could NOT test and why.
