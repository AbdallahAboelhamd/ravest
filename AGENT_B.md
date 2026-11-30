# AGENT B — Logistics + LaundryOps

> **MANDATORY FIRST STEP**: Read `AGENT_ENGINEERING_RULES.md`, then `docs/module-contracts.md`, `docs/conventions.md`, `docs/04-database-schema.md` (Logistics + Orders sections), `docs/security.md`, `docs/features.md`.
> Work ONLY inside your assigned worktree/branch. Never commit to `main`. Follow the delivery report format.

## Your Scope

**Tables owned**: `drivers`, `driver_documents`, `driver_job_offers`, `driver_assignments`, `driver_locations`, `order_pickups`, `order_deliveries`, `order_price_adjustments`, `laundry_order_notes`, `laundry_cycles`.

**Routes owned** (`/api/v1`): `/driver/*` (profile, documents, jobs, pickup, deliver, location, availability, earnings is C's), `/laundry/orders*` (accept/reject, schedule, cycle, final-price, receipt), `/orders/{id}/adjustments/{adj}/approve|reject` (customer), `/admin/drivers/*`, `/admin/orders/{id}/reassign`.

**Events you emit**: `DriverJobOffered`, `DriverAssigned`, `DriverAssignmentCancelled`, `DriverLegCompleted`, `PriceAdjustmentRequested`, `PriceAdjustmentDecided`, `DriverApproved/Rejected/Suspended`.
**Events you listen to (sync)**: `OrderStatusChanged` (when `to = awaiting_pickup_driver` or `awaiting_delivery_driver` → start dispatch), `OrderCancelled` (cancel active offers/assignments, set `driver_compensable`), `OrderReturned`.

**Interfaces you implement**: `DriverEarningsCalculator` (`calculate` — uses assignment snapshots only).
**Interfaces you consume**: `OrderStateMachine` (A — the ONLY way to change `orders.status`), `OrderPricingService::recalculateFromActuals` (A), `PaymentService`/`LoyaltyPointsService` (C — via events, not direct calls for side effects), `DistanceProvider` (shared kernel).

## Phases (execute in order)

### Phase B0 — Prerequisites
- Verify shared kernel + `OrderStateMachine` (A) + contracts stubs exist. If `OrderStateMachine` is not merged, build against its interface and mark integration pending — do NOT write `orders.status` directly.

### Phase B1 — Migrations + Models + Factories (batch `2026_12_03_*`)
- 10 migrations per `docs/migration-order.md` group B. `order_pickups`/`order_deliveries` reference `driver_assignment_id` — they come AFTER `driver_assignments` in your batch.
- Models with casts, relationships, factories. `is_active` on `driver_assignments` = `1` or `NULL` only (UNIQUE with NULL allows re-assignment after cancel).
- `driver_documents`: `file_path` on private disk; `UNIQUE(driver_id, type, is_current)`.

### Phase B2 — Driver registration + documents + availability
- Driver onboarding: user with `driver` role → `drivers` row (`status=pending`) → document upload (private disk, signed URLs on read).
- `availability`: only `online|offline` manual; `busy` is COMPUTED from active assignments — never stored/set manually.
- Going `online` requires `status=approved` AND all required documents `approved` AND not expired.
- Admin endpoints: approve/reject/suspend drivers + document review.

### Phase B3 — Job offers + dispatch + assignments
- `driver_job_offers`: `UNIQUE(order_id, leg, driver_id)`; `expires_at` per `driver_offer.expiry_minutes` setting; expired offers swept by scheduled command (cron/minute on shared).
- Dispatch assumption (pending client): broadcast to nearest N available drivers in zone; first accept wins via atomic update (`UPDATE ... WHERE status='sent'`).
- `driver_assignments`: `assigned_by` (`auto|manual`), `assigned_by_user_id`, `offer_id` nullable, snapshots (`fee_snapshot`, `extra_fee_snapshot`, `rate_per_kg`, `rate_per_km` from `settings` at assignment time), `distance_km` + `distance_source` (`google|haversine_fallback`) computed ONCE via `DistanceProvider` and reused on reassign.
- Status transitions: `assigned → en_route (started_at) → arrived (arrived_at) → completed`; plus `cancelled|rejected|expired` with `cancelled_at`/`cancelled_by_role`/`cancel_reason`/`driver_compensable`.
- `driver_locations`: write ONLY during active assignment, throttled 30-60s, `decimal(10,7)`; retention 7 days via scheduled cleanup; `drivers.last_lat/lng/last_seen_at` updated on every ping (throttled). Nearest-driver search: bounding box on `(last_lat,last_lng)` then haversine.

### Phase B4 — Pickup/delivery execution + laundry ops
- Pickup flow: driver confirms pickup with `pickup_code` (encrypted on `orders`, `code_attempts` + lockout) → `OrderStateMachine::transition` to `pickup_in_transit` → record weight/photos in `order_pickups` → `handed_to_laundry_at` → laundry confirms receipt (`laundry_received_at`, `laundry_received_by`) → transition `picked_up`.
- Delivery flow: `out_for_delivery` → `delivered` via `delivery_code` or signature → `customer_confirmed_at` optional → emits path to `OrderCompleted` (A's state machine fires it).
- `order_pickups`/`order_deliveries`: `UNIQUE(order_id)`, reference `driver_assignment_id`.
- Laundry cycle endpoints: `laundry_cycles` stages (`received/inspecting/washing/ironing/packing/ready`) — fine-grained stages do NOT change `orders.status` except through the state machine.
- Actuals capture: actual quantities/weights per item → call `OrderPricingService::recalculateFromActuals` → create `order_price_adjustments` (`pending_customer`/`auto_approved` per `price_adjustment.auto_approve_threshold_percent`) → emit `PriceAdjustmentRequested`/`Decided`.
- `weight_kg` source of truth: pickup leg from `order_pickups.weight_kg`; delivery leg = sum of `order_items.actual_weight_kg` — copied to `driver_assignments.weight_kg` at completion.
- `DriverEarningsCalculator`: `earned = weight_kg × rate_per_kg + distance_km × rate_per_km + fee_snapshot + extra_fee_snapshot`, rounded once (half-up) — snapshots only, never live settings.
- Reassign endpoint (admin): cancel old assignment (`is_active=NULL`, `cancel_reason=reassigned`), reuse stored `distance_km`, emit `DriverAssignmentCancelled`.

### Phase B5 — Tests + Delivery
- Feature tests: offer accept/reject/expire race, assignment UNIQUE behavior on reassign, pickup/delivery code verification + lockout, cancellation cascade to assignments, earnings calculation from snapshots, distance fallback.
- Unit tests: `DriverEarningsCalculator`, distance provider fallback.
- `pint`, full `php artisan test`, update `docs/features.md`, delivery report.

## Hard Rules for Agent B

- NEVER write `orders.status` — always `OrderStateMachine::transition`.
- `driver_assignments` writes only by you; `order_pickups/deliveries/price_adjustments/laundry_*` only by you.
- Cancellation race: customer cancel vs driver pickup-confirm must serialize on `lockForUpdate` of the order row — rely on A's state machine, do not implement your own lock.
- `driver_compensable` is set on cancellation, decided by policy (pending client) — store the flag, don't hardcode payout logic.
- Distance computed once per leg, stored, reused on reassign — no repeated Google Maps calls.
- No writes to `notifications` (C owns) — emit events only.
