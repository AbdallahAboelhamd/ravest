# AGENT CODEX — Catalog + Orders + Logistics + LaundryOps (Scopes A + B)

> ⚠️ **CASH MODEL v0.2 — READ `docs/module-contracts.md` §0.2 FIRST.**
> The financial model changed: customer pays ONLY the platform fee online
> (admin-configured, default 3 SAR) + pays the rest CASH to the driver.
> NO online collection of order amounts. `orders.status` rules unchanged.
> Schema deltas: `platform_fee`, `cash_amount_due`, `platform_fee_paid_at`
> on orders; `payment_status` tracks platform fee only; cash milestones
> on order_pickups/order_deliveries; `driver_assignments.trip_fee_*`.
> Price adjustments after weighing are settled in CASH — no payment rows.

> **MANDATORY FIRST STEP**: Read `AGENT_ENGINEERING_RULES.md`, then `docs/module-contracts.md` (ESPECIALLY §0.2 Cash Model), `docs/conventions.md`, `docs/04-database-schema.md` (Catalog + Orders + Logistics sections), `docs/security.md`, `docs/features.md`.
> Work ONLY inside `F:\work\Ravest-codex` on branch `codex`. Never commit to `main`. Coordinator (Devin) merges.

## Your Scope (combined A + B — the full order lifecycle)

**Tables owned**: `categories`, `garment_types`, `service_zones`, `laundries`, `laundry_staff`, `laundry_zones`, `services`, `service_prices`, `laundry_extras`, `offers`, `offer_redemptions`, `orders`, `order_items`, `order_extras`, `order_status_history`, `drivers`, `driver_documents`, `driver_job_offers`, `driver_assignments`, `driver_locations`, `order_pickups`, `order_deliveries`, `order_price_adjustments`, `laundry_order_notes`, `laundry_cycles`.
Plus `alter addresses (+service_zone_id)` migration.

**Routes owned** (`/api/v1`): `/customer/laundries`, `/customer/categories`, `/customer/orders*`, `/laundry/profile`, `/laundry/services*`, `/laundry/staff`, `/laundry/orders*`, `/driver/*` (profile, documents, jobs, pickup, deliver, location, availability), `/orders/{id}/adjustments/{adj}/approve|reject`, `/admin/laundries/*`, `/admin/zones`, `/admin/delivery-fees`, `/admin/orders*`, `/admin/drivers/*`, `/admin/orders/{id}/reassign`.

**Events you emit**: `OrderPlaced`, `OrderStatusChanged`, `OrderCancelled`, `OrderCompleted`, `OrderReturned`, `LaundryApproved/Rejected/Suspended`, `DriverJobOffered`, `DriverAssigned`, `DriverAssignmentCancelled`, `DriverLegCompleted`, `PriceAdjustmentRequested`, `PriceAdjustmentDecided`, `DriverApproved/Rejected/Suspended`.
**Events you listen to (sync)**: `PaymentConfirmed`, `PaymentFailed`, `RefundIssued` (from C — for order status/payment_status), `OrderCancelled` (yours).

**Interfaces you implement**: `OrderPricingService` (`quote`, `recalculateFromActuals`), `ZoneResolver` (`resolve`), `OrderStateMachine` (`transition`, `can`, `cancel`), `DriverEarningsCalculator` (`calculate`).
**Interfaces you consume** (Fakes until Mistral merges): `PaymentService`, `LoyaltyPointsService`, `DistanceProvider` (kernel).

## Phases (in order — do NOT skip)

### Phase 0 — Prerequisites
- Coordinator builds the shared kernel on `main` first (`Money`, `Actor`, `ActorRole`, `OrderStatus`, `Settings`/`SettingsRegistry`, `Audit::record`, module loader, `app/Contracts` + Fakes, `DistanceProvider`).
- You branch `codex` off `main` AFTER Phase 0 merges. If kernel missing: STOP and report.

### Phase 1 — Migrations + Models + Factories (batches `2026_12_02_*` + `2026_12_03_*`)
- 25 migrations per `docs/migration-order.md` (groups A + B). Order: catalog tables → orders tables → drivers → `order_pickups/deliveries` LAST (they FK `driver_assignments`).
- **Cash model v0.2 columns** (see `module-contracts.md §0.2` + `04-database-schema.md`): `orders` gets `platform_fee`, `cash_amount_due`, `platform_fee_paid_at`; `payment_status` = `pending|paid|refunded` (platform fee ONLY). `order_pickups` gets `cash_collected_amount`, `cash_collected_at`, `cash_handed_to_laundry_at`. `driver_assignments` gets `trip_fee_snapshot`, `trip_fee_paid_at`, `trip_fee_confirmed_at` (drop `rate_per_kg`/`rate_per_km`/`earned_amount` weight-distance formula — keep `distance_km`/`distance_source` for dispatch/ETA).
- `alter_addresses_add_service_zone_id` after `service_zones` exists.
- Models + casts + factories for all 25 tables. `is_active`/`is_current` = `1` or `NULL` only with UNIQUE.
- Seeders: `CategoriesSeeder`, `GarmentTypesSeeder`, `ServiceZonesSeeder` (Hail).

### Phase 2 — Catalog APIs
- Form Requests + Policies + Resources: laundries, services, service_prices (garment×service matrix; `service.laundry_id == laundry_id` check; `garment_type_id` nullable for `kg`; manual dup check), extras, offers, zones, staff.
- Customer browse (geo-sort), admin laundry approval, zone/delivery-fee admin.

### Phase 3 — Order State Machine + Order Creation + Payment listeners
- `OrderStateMachine`: `lockForUpdate` on order row, transition table + actor check, `order_status_history` (`actor_user_id`+`actor_role`), timestamps, `OrderStatusChanged` after commit. Exceptions: `InvalidOrderTransition` (422), `OrderCancellationNotAllowed` (409).
- Customer cancel ONLY in `pending_payment|created|awaiting_laundry_accept|laundry_accepted|awaiting_pickup_driver` — forbidden from `pickup_in_transit`.
- `POST /customer/orders`: `(customer_id, idempotency_key)` unique; validations (zone coverage both addresses, laundry approved+open, min_order, offer `lockForUpdate` + `per_user_limit`); `OrderPricingService::quote` → **cash invoice** (laundry price + both trip fees = `cash_amount_due`); snapshot `platform_fee` from `platform.fee` setting; create `pending_payment`; `OrderPlaced`; after commit `PaymentService::initiateCharge` charges the **platform fee only** (Fake until C).
- `order_number` = `CL-{id}` post-insert in same transaction.
- Cron: expire `pending_payment` after `payment.pending_expiry_minutes` (fee unpaid → cancel, refund if needed).
- Sync listeners: `PaymentConfirmed` → `created`→`awaiting_laundry_accept` (fires when PLATFORM FEE paid); `PaymentFailed` → `cancelled` (system); `RefundIssued` → `payment_status` (fee refund only); `OrderCancelled` → release `offer_redemptions` + restore `offers.used_count`.
- `recalculateFromActuals` (called by your LaundryOps): recompute totals → `order_price_adjustments` for AUDIT/reporting only — **price diffs settle in CASH between customer and laundry, NO payment rows, NO online charge/refund**. `orders.final_total/total` updated only on `PriceAdjustmentDecided` (for reporting).

### Phase 4 — Dispatch + Driver ops + Laundry ops
- `driver_job_offers`: `UNIQUE(order_id, leg, driver_id)`, `expires_at` per setting, expired swept by scheduled command. Dispatch = **broadcast to ALL eligible drivers** (approved+online+valid docs+no active assignment) — first accept wins (atomic `lockForUpdate` + UNIQUE), losers expired; sweep re-dispatches and revives expired offers.
- `driver_assignments`: `assigned_by(auto|manual)`, `offer_id` nullable, `trip_fee_snapshot` = leg zone fee (`pickup_fee`/`delivery_fee`), `distance_km`+`distance_source` via `DistanceProvider` computed ONCE (nullable — informational only), reused on reassign. Statuses: `assigned→en_route→arrived→completed` + `cancelled|rejected|expired` with cancel fields + `driver_compensable`.
- `driver_locations`: only during active assignment, 30-60s throttle, `decimal(10,7)`, 7-day retention cleanup; `drivers.last_lat/lng/last_seen_at` on every ping; nearest search = bounding box + haversine.
- Availability: `online|offline` only; `busy` computed; `online` requires approved + valid documents.
- Pickup: `pickup_code` (encrypted on orders, `code_attempts`+lockout) → driver confirms **cash received from customer** (`order_pickups.cash_collected_amount/at` = `cash_amount_due`) → `pickup_in_transit` → `order_pickups` (weight/photos) → `handed_to_laundry_at` → laundry confirms receipt (`laundry_received_at/by`, `cash_handed_to_laundry_at/by`, `cash_handed_amount` = collected − driver leg fees) → `picked_up`. Driver keeps `pickup_fee`+`delivery_fee` from the collected cash — `trip_fee_paid_at`/`trip_fee_confirmed_at` auto-set on leg completion.
- Delivery: `out_for_delivery` → `delivered` via `delivery_code`/signature. Driver keeps `delivery_fee` (already retained from pickup cash).
- Dispatch = **broadcast to ALL eligible drivers** (approved+online+valid docs+no active assignment); first accept wins via `lockForUpdate`+UNIQUE, losers get expired; expiry sweep re-dispatches.
- Laundry cycle: `laundry_cycles` stages don't change `orders.status` (only via state machine). Actuals → `recalculateFromActuals` → `order_price_adjustments` (auto_approve per `price_adjustment.auto_approve_threshold_percent`, for records only).
- `DriverEarningsCalculator`: returns `trip_fee_snapshot` (= leg zone fee `pickup_fee`/`delivery_fee`) — NO weight×rate/distance×rate formula.
- Reassign (admin): cancel old (`is_active=NULL`, `cancel_reason=reassigned`), reuse `distance_km`; trip fee snapshot carries to new assignment for that leg.

### Phase 5 — Tests + Delivery
- Feature tests: order creation validations, cancel rules + race, every transition pair, pricing quote, offer limits, zone resolution, offer accept race, assignment UNIQUE on reassign, code lockout, earnings from snapshots, distance fallback.
- Unit tests: `Money` usage, pricing pure functions, `ZoneResolver`, `DriverEarningsCalculator`.
- `vendor/bin/pint --dirty --format agent`, `php artisan test`, update `docs/features.md`, delivery report per `AGENT_ENGINEERING_RULES.md` §11.

## Hard Rules

- `orders.status` ONLY via `OrderStateMachine`. Table writes only your owned tables (reads via relations OK).
- Address snapshots JSON at order time — never re-read mutable addresses for orders.
- `estimated_total` immutable; `final_total` only via `PriceAdjustmentDecided`.
- No `payment_method` writes (C owns payments). No `notifications` writes (C owns) — emit events.
- Distance computed once per leg, stored, reused — no repeated Maps calls.
