# AGENT A — Catalog + Orders

> **MANDATORY FIRST STEP**: Read `AGENT_ENGINEERING_RULES.md`, then `docs/module-contracts.md`, `docs/conventions.md`, `docs/04-database-schema.md` (Catalog + Orders sections), `docs/security.md`, `docs/features.md`.
> Work ONLY inside your assigned worktree/branch. Never commit to `main`. Follow the delivery report format.

## Your Scope

**Tables owned**: `categories`, `garment_types`, `service_zones`, `laundries`, `laundry_staff`, `laundry_zones`, `services`, `service_prices`, `laundry_extras`, `offers`, `offer_redemptions`, `orders`, `order_items`, `order_extras`, `order_status_history`.
**Also**: `alter addresses (+service_zone_id)` migration.

**Routes owned** (`/api/v1`): `/customer/laundries`, `/customer/categories`, `/customer/orders*` (create/list/show/cancel/reorder), `/laundry/profile`, `/laundry/services*`, `/laundry/staff`, `/admin/laundries/*`, `/admin/zones`, `/admin/delivery-fees`, `/admin/orders*`.

**Events you emit**: `OrderPlaced`, `OrderStatusChanged`, `OrderCancelled`, `OrderCompleted`, `OrderReturned`, `LaundryApproved/Rejected/Suspended`.
**Events you listen to (sync)**: `OrderStatusChanged` (from B), `OrderCancelled` (yours), `PriceAdjustmentDecided` (from C→yours via contract), `PaymentConfirmed`, `PaymentFailed`, `RefundIssued` (from C — sync listeners per contracts §6).

**Interfaces you implement**: `OrderPricingService` (`quote`, `recalculateFromActuals`), `ZoneResolver` (`resolve`), `OrderStateMachine` (`transition`, `can`, `cancel`).

**Interfaces you consume** (Fake/Null until owner merges): `PaymentService`, `LoyaltyPointsService` (for `points_discount` in pricing), `DistanceProvider` (shared kernel).

## Phases (execute in order — do NOT skip ahead)

### Phase A0 — Prerequisites (blocked until Phase 0 kernel merged)
- Verify shared kernel exists: `Money`, `Actor`, `ActorRole`, `OrderStatus` enum, `Settings`/`SettingsRegistry`, `Audit::record`, module loader, `app/Contracts` stubs with Fakes.
- If missing: STOP and report to Coordinator — do not rebuild them.

### Phase A1 — Migrations + Models + Factories (batch `2026_12_02_*`)
- Migrations per `docs/migration-order.md` group A (15 migrations incl. `alter_addresses_add_service_zone_id`).
- Models with casts (enums), relationships, `softDeletes` where contracted, factories for every model.
- Seeder: `CategoriesSeeder`, `GarmentTypesSeeder`, `ServiceZonesSeeder` (Hail districts).
- `is_current`/`is_active` = `1` or `NULL` only when combined with UNIQUE.

### Phase A2 — Catalog APIs
- Form Requests + Policies + API Resources for laundries, services, service_prices (garment×service matrix), extras, offers, zones, staff.
- `service_prices`: Form Request must verify `service.laundry_id == laundry_id`; `garment_type_id` nullable for `unit=kg`; manual duplicate check (MySQL NULL in UNIQUE).
- Customer endpoints: browse laundries (geo-sort by distance), categories, services+prices.
- Admin endpoints: laundry approval workflow (`pending→approved/rejected/suspended`), zone management.

### Phase A3 — Order State Machine + Order Creation
- `OrderStateMachine` implementation: lock row (`lockForUpdate`), validate transition table + actor permission, write `order_status_history` (`actor_user_id`+`actor_role`), update status + timestamps, dispatch `OrderStatusChanged` after commit.
- `InvalidOrderTransition` (422), `OrderCancellationNotAllowed` (409).
- Cancellation rule: customer may cancel ONLY in `pending_payment|created|awaiting_laundry_accept|laundry_accepted|awaiting_pickup_driver`. Forbidden from `pickup_in_transit`.
- `POST /customer/orders`: idempotency via `(customer_id, idempotency_key)` unique; validation (zone coverage for pickup+delivery addresses, laundry `approved`+`is_open`, `min_order_amount`, offer validity with `lockForUpdate` + `per_user_limit`); `OrderPricingService::quote`; create in `pending_payment`; emit `OrderPlaced`; after commit call `PaymentService::initiateCharge` (Fake until C merges).
- `order_number` generated post-insert inside same transaction (`CL-{id}`).
- Cron/scheduled command: expire unpaid `pending_payment` orders after `payment.pending_expiry_minutes`.

### Phase A4 — Order lifecycle listeners + remaining endpoints
- Sync listeners: `PaymentConfirmed` → transition to `created`→`awaiting_laundry_accept`; `PaymentFailed` → `cancelled` (system); `RefundIssued` → update `payment_status`; `OrderCancelled` → release `offer_redemptions` (`released_at`) + return `offers.used_count`.
- `recalculateFromActuals` (called by B): recompute totals from actual quantities/weights; does NOT write to `orders` — A updates `final_total/total` on `PriceAdjustmentDecided`.
- Customer endpoints: order list/show/cancel/reorder, laundry detail page data.
- Laundry ops endpoints owned by A (`/laundry/profile`, `/laundry/services*`, `/laundry/staff`) — laundry order endpoints (`/laundry/orders*`) belong to B.
- Reorder endpoint: clone items/extras from a previous order.

### Phase A5 — Tests + Delivery
- Feature tests: order creation (all validation branches), cancellation rules (allowed/forbidden states, race via lock), state machine transitions (every allowed/forbidden pair), pricing quote accuracy, offer redemption limits, zone resolution.
- Unit tests: `Money` usage, `OrderPricingService` pure functions, `ZoneResolver` nearest-center logic.
- `vendor/bin/pint --dirty --format agent`, full `php artisan test`.
- Update `docs/features.md` statuses; write delivery report.

## Hard Rules for Agent A

- `orders.status` changes ONLY via `OrderStateMachine` — no direct writes anywhere.
- Never write to tables outside your ownership list (read relations OK).
- `offer_redemptions` writes happen inside the order-creation transaction with `lockForUpdate` on the offer.
- Address snapshots (`pickup_address_snapshot`, `delivery_address_snapshot`) are JSON copies at order time — never re-read mutable address rows for order display.
- `estimated_total` immutable after creation; `final_total` only via `PriceAdjustmentDecided`.
- No `payment_method` column writes — payment details live in C's `payments`.
