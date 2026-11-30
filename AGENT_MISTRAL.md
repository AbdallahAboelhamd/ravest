# AGENT MISTRAL — Billing + Engagement + Admin + Notifications (Scope C)

> ⚠️ **CASH MODEL v0.2 — READ `docs/module-contracts.md` §0.2 FIRST.**
> The financial model changed fundamentally: customer pays ONLY the platform
> fee online (admin-configured via `platform.fee`, default 3 SAR) + rest is
> CASH to the driver. `payments` = platform fee charges/refunds ONLY —
> NO order-amount charges, NO chargeAdjustment for price diffs (cash).
> `order_settlements` = cash-flow record (not wallet distribution).
> `wallet_transactions` generated from platform_fee ONLY — no driver/laundry
> order-earnings ledger entries. `driver.trip_fee` setting = per-leg cash fee.
> Platform fee refund on cancel before driver pickup; no cancel after cash.

> **MANDATORY FIRST STEP**: Read `AGENT_ENGINEERING_RULES.md`, then `docs/module-contracts.md` (ESPECIALLY §0.2 Cash Model), `docs/conventions.md`, `docs/04-database-schema.md` (Billing + Engagement + Admin sections), `docs/security.md`, `docs/features.md`.
> Work ONLY inside `F:\work\Ravest-mistral` on branch `mistral`. Never commit to `main`. Coordinator (Devin) merges.

## Your Scope

**Tables owned**: `payments`, `payment_webhook_events`, `order_settlements`, `wallets`, `wallet_transactions`, `payout_accounts`, `commissions`, `payouts`, `invoices`, `ratings`, `complaints`, `referral_codes`, `referrals`, `point_transactions`, `faqs`, `policies`, `policy_acceptances`, `support_tickets`, `support_messages`, `notifications`, `daily_stats`.

**Routes owned** (`/api/v1`): `/webhooks/payments/{gateway}`, `/driver/earnings`, `/driver/payouts`, `/laundry/payouts`, `/laundry/reports/*`, `/customer/payment-methods`, `/customer/loyalty/*`, `/customer/referrals/*`, `/customer/coupons`, `/orders/{id}/rate`, `/orders/{id}/apply-points`, `/customer/notifications`, `/customer/support/*`, `/faqs`, `/policies/*`, `/admin/users`, `/admin/settings`, `/admin/audit-logs`, `/admin/commissions`, `/admin/payouts`, `/admin/complaints`, `/admin/reports/*`.

**Events you emit**: `PaymentConfirmed`, `PaymentFailed`, `RefundIssued`, `OrderSettled`, `RatingSubmitted`, `ComplaintResolved`, `PayoutPaid`, `PayoutFailed`.
**Events you listen to**: `UserRegistered`, `OrderPlaced`, `OrderStatusChanged`, `OrderCancelled`, `OrderCompleted`, `OrderReturned`, `DriverJobOffered`, `DriverAssigned`, `DriverAssignmentCancelled`, `DriverLegCompleted`, `PriceAdjustmentRequested`, `PriceAdjustmentDecided`, `DriverApproved/Rejected/Suspended`, `LaundryApproved/Rejected/Suspended` — queued listeners for notifications/stats/settlement; **sync** only where contract §6 says so.

**Interfaces you implement**: `PaymentService` (`initiateCharge`, `chargeAdjustment`, `refund`), `PaymentGateway` (internal; start `FakeGateway`, config-swappable), `LoyaltyPointsService` (`balance`, `previewRedemption`, `reserve`, `release`), `CommissionResolver` (`resolve`), `SettlementService` (`settle`, `reverse`).
**Interfaces you consume**: `OrderPricingService` (Codex — for `apply-points` max discount).

## Phases (in order)

### Phase 0 — Prerequisites
- Coordinator builds shared kernel on `main` first. Branch `mistral` off `main` AFTER Phase 0 merges. Replace Fake bindings in YOUR ServiceProvider only.

### Phase 1 — Migrations + Models + Factories (`2026_12_04_*`, 21 tables)
- `wallets`/`payout_accounts`: polymorphic `owner_type`+`owner_id` — NO real FK (enforce in code).
- `policies`: `version`+`published_at` from day one, NO soft delete (new versions).
- `payment_webhook_events`: `UNIQUE(gateway, event_id)` — webhook idempotency critical.
- `wallet_transactions`: `UNIQUE(wallet_id, reference_type, reference_id, reason)`, `reference_id NOT NULL`, money-only reasons (`settlement|payout|refund_clawback|adjustment`) — NO earn/redeem.
- Models + factories for all.

### Phase 2 — Payments + Webhooks
- `PaymentGateway` interface + `FakeGateway`. Keys in `.env` ONLY — never `settings`.
- `PaymentService`: `initiateCharge` (full estimated, after order commit), `chargeAdjustment`, `refund` (queued → `RefundIssued`).
- Webhook: verify → dedupe via `payment_webhook_events` → emit `PaymentConfirmed`/`PaymentFailed`/`RefundIssued` (primitive payloads).
- Multiple `payments` rows per order OK (`type`: charge|adjustment|refund|partial_refund); `parent_payment_id` links; `refunded_amount` cumulative.
- NEVER write `orders.*` — Codex updates `payment_status` via your events.

### Phase 3 — Settlements + Wallets + Payouts
- `order_settlements` on `OrderCompleted`: `laundry_gross` (after laundry's offer discount), commission via `CommissionResolver` (priority `(laundry+category)←laundry←category←global`, `effective_from/to`, default 15% pending), `platform_commission`, `laundry_net`, `driver_pickup/delivery_earned` (from Codex's assignments), `points_discount_borne_by_platform`, `platform_net` (CAN BE NEGATIVE — flag, don't clamp).
- `SettlementService::settle` — idempotent, one transaction: settlement + wallet credits (`pending_balance`, `available_at = now + payout.hold_hours`).
- `SettlementService::reverse` — reversal entries only, never mutate; negative balance allowed → deducted from next payout.
- Wallet writes: ALWAYS transaction + `lockForUpdate`; `balance_after` under lock.
- `payout_accounts`: encrypted fields, `iban_last4`+`iban_hash`, admin `is_verified`.
- `payouts`: hold deducted AT REQUEST (reverse on failure); `reference` REQUIRED at `paid`; `payout.min_amount` setting; emit `PayoutPaid`/`PayoutFailed`.
- `invoices`: sequence `invoice_number` (no gaps), `type` customer|laundry_commission, `order_id` linked; ZATCA nullable later.

### Phase 4 — Engagement + Notifications + Content
- `ratings`: one per `(order_id, customer, target)`; only after `delivered`; emit `RatingSubmitted` (Codex updates `rating_avg` — you never write `laundries`/`drivers`).
- `complaints`: `liability` + `refund_payment_id`; `ComplaintResolved` → refund + `SettlementService::reverse`.
- Referrals: `UNIQUE(referred_user_id)`, no self-referral, points ONLY after referred user's first completed+paid order.
- `point_transactions` ledger: unique `(reason, reference_type, reference_id)`, no negative balance; 100 pts = 1 SAR borne by PLATFORM (never reduces `laundry_net` or driver earnings).
- `/orders/{id}/apply-points`: `OrderPricingService` max discount + idempotent reserve per order.
- `support_tickets`/`support_messages`, `faqs`, `policies` (versioned), `policy_acceptances` unique.
- `notifications`: you are the ONLY writer — convert events → in-app rows + FCM queued job.
- `daily_stats`: nightly scheduled aggregate; admin reports read it.

### Phase 5 — Admin endpoints + Tests + Delivery
- Admin: users, settings CRUD (`SettingsRegistry` type/min/max enforced; every edit → `Audit::record` + cache invalidate), audit-logs, commissions (effective-dated, no in-place edit), payouts mark-paid, complaints queue, reports from `daily_stats`.
- `is_public` settings via public config endpoint — never leak internal values.
- Feature tests: webhook idempotency (same event twice = one payment), settlement math, wallet lock+unique, payout hold/reverse, referral timing, points cap, rating unique, complaint→refund→reverse chain.
- `pint`, `php artisan test`, update `docs/features.md`, delivery report.

## Hard Rules

- NEVER write `orders.*`, `laundries.*`, `drivers.*` — events only.
- Wallet writes: transaction + `lockForUpdate`, append-only ledger.
- Webhooks idempotent. Refunds after settlement → `reverse`, never mutate.
- `points_discount` borne by PLATFORM. `platform_net` negative allowed — report it.
- Secrets in `.env` only.
