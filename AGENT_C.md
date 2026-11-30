# AGENT C — Billing + Engagement + Admin + Notifications

> **MANDATORY FIRST STEP**: Read `AGENT_ENGINEERING_RULES.md`, then `docs/module-contracts.md`, `docs/conventions.md`, `docs/04-database-schema.md` (Billing + Engagement + Admin sections), `docs/security.md`, `docs/features.md`.
> Work ONLY inside your assigned worktree/branch. Never commit to `main`. Follow the delivery report format.

## Your Scope

**Tables owned**: `payments`, `payment_webhook_events`, `order_settlements`, `wallets`, `wallet_transactions`, `payout_accounts`, `commissions`, `payouts`, `invoices`, `ratings`, `complaints`, `referral_codes`, `referrals`, `point_transactions`, `faqs`, `policies`, `policy_acceptances`, `support_tickets`, `support_messages`, `notifications`, `daily_stats`.

**Routes owned** (`/api/v1`): `/webhooks/payments/{gateway}`, `/driver/earnings`, `/driver/payouts`, `/laundry/payouts`, `/laundry/reports/*`, `/customer/payment-methods`, `/customer/loyalty/*`, `/customer/referrals/*`, `/customer/coupons`, `/orders/{id}/rate`, `/orders/{id}/apply-points`, `/customer/notifications`, `/customer/support/*`, `/faqs`, `/policies/*`, `/admin/users`, `/admin/settings`, `/admin/audit-logs`, `/admin/commissions`, `/admin/payouts`, `/admin/complaints`, `/admin/reports/*`.

**Events you emit**: `PaymentConfirmed`, `PaymentFailed`, `RefundIssued`, `OrderSettled`, `RatingSubmitted`, `ComplaintResolved`, `PayoutPaid`, `PayoutFailed`.
**Events you listen to**: `OrderPlaced`, `OrderStatusChanged`, `OrderCancelled`, `OrderCompleted`, `OrderReturned`, `DriverJobOffered`, `DriverAssigned`, `DriverAssignmentCancelled`, `DriverLegCompleted`, `PriceAdjustmentRequested`, `PriceAdjustmentDecided`, `DriverApproved/Rejected/Suspended`, `LaundryApproved/Rejected/Suspended`, `UserRegistered` — mostly queued listeners for notifications/stats/settlement.

**Interfaces you implement**: `PaymentService` (`initiateCharge`, `chargeAdjustment`, `refund`), `PaymentGateway` (internal — start with `FakeGateway`, swap via config), `LoyaltyPointsService` (`balance`, `previewRedemption`, `reserve`, `release`), `CommissionResolver` (`resolve`), `SettlementService` (`settle`, `reverse`).

**Interfaces you consume**: `OrderPricingService` (A — for `apply-points` max discount), `OrderStateMachine` NOT needed (you emit events; A transitions).

## Phases (execute in order)

### Phase C0 — Prerequisites
- Verify shared kernel (`Money`, `Settings`, `Audit`, module loader) + contracts stubs. Fake implementations already bound — replace bindings in YOUR ServiceProvider only.

### Phase C1 — Migrations + Models + Factories (batch `2026_12_04_*`)
- 21 migrations per `docs/migration-order.md` group C. `wallets`/`payout_accounts` use polymorphic `owner_type`+`owner_id` — **no real FK** (enforce in code). `policies` created WITH `version`+`published_at` from day one (no soft delete — new versions instead).
- `payment_webhook_events`: `UNIQUE(gateway, event_id)` — idempotent webhook processing is critical.
- `wallet_transactions`: `UNIQUE(wallet_id, reference_type, reference_id, reason)` with `reference_id NOT NULL`; reasons are money-only (`settlement|payout|refund_clawback|adjustment`) — NO earn/redeem (points are separate).
- Models + factories for all tables.

### Phase C2 — Payments + Webhooks
- `PaymentGateway` interface + `FakeGateway` implementation (config-swappable for Moyasar/Tap/HyperPay later — gateway keys in `.env` ONLY, never in `settings`).
- `PaymentService`: `initiateCharge` (full estimated total, after order commit), `chargeAdjustment` (price-diff type=adjustment), `refund` (queued job → `RefundIssued`).
- Webhook endpoint: verify signature → record in `payment_webhook_events` (dedupe by unique) → emit `PaymentConfirmed`/`PaymentFailed`/`RefundIssued` with primitive payloads.
- `payments` supports MULTIPLE rows per order (`type`: charge|adjustment|refund|partial_refund); `parent_payment_id` links adjustments/refunds; `refunded_amount` tracks cumulative.
- `orders.payment_status` values (`pending|paid|failed|refunded|partially_refunded`) are updated by A via your events — you never write `orders`.

### Phase C3 — Settlements + Wallets + Payouts
- `order_settlements` (created on `OrderCompleted` listener): `laundry_gross` (services total after laundry's own offer discount), `commission_rate/type_snapshot` (via `CommissionResolver`), `platform_commission`, `laundry_net`, `driver_pickup_earned`, `driver_delivery_earned` (from B's `DriverLegCompleted`/`driver_assignments`), `points_discount_borne_by_platform`, `platform_net` (CAN BE NEGATIVE — flag for admin report).
- `SettlementService::settle` — idempotent, single transaction: settlement row + wallet credits (`pending_balance`, `available_at = now + payout.hold_hours`).
- `SettlementService::reverse` — reversal entries (never edit old rows); negative balance allowed, deducted from next payout.
- `wallet_transactions` writes: ALWAYS `lockForUpdate` on wallet row inside transaction; `balance_after` computed under lock.
- `CommissionResolver` priority: `(laundry+category) ← laundry ← category ← global`, respecting `effective_from/to`; default 15% (pending client) seeded in `settings`/`commissions`.
- `payout_accounts`: encrypted `account_number`/`account_holder_name`, `iban_last4`+`iban_hash` for dedup/search, `is_verified` via admin review.
- `payouts`: hold deducted from wallet AT REQUEST time (reverse entry on failure); `reference` REQUIRED when `paid`; min amount from `settings` (`payout.min_amount`); admin `mark-paid` endpoint; emit `PayoutPaid`/`PayoutFailed`.
- `invoices`: `invoice_number` from DB sequence (no gaps), `type` (customer|laundry_commission), follows `order_id`; ZATCA fields nullable for later phase.

### Phase C4 — Engagement: ratings, complaints, referrals, points, support, content
- `ratings`: one per `(order_id, rater_type=customer, target_type)`; only after `delivered`; emit `RatingSubmitted` (A/B update `rating_avg` via their listeners — you never write `laundries`/`drivers`).
- `complaints`: `liability` (laundry|driver|platform|none) + `refund_payment_id` link; `ComplaintResolved` → refund + `SettlementService::reverse` per liability.
- Referrals anti-abuse: `UNIQUE(referred_user_id)` on `referrals`, self-referral blocked, points awarded ONLY after referred user's first completed+paid order (`OrderCompleted` listener).
- `point_transactions` ledger: `UNIQUE(reason, reference_type, reference_id)`, no negative balance; `LoyaltyPointsService` (100 points = 1 SAR discount borne by PLATFORM — does not reduce `laundry_net` or driver earnings).
- `/orders/{id}/apply-points`: calls A's `OrderPricingService` for max discount, reserves points idempotently per order.
- `support_tickets` + `support_messages`, `faqs`, `policies` (versioned, `is_current` flag), `policy_acceptances` (`UNIQUE(user_id, policy_id)`).
- `notifications`: table + read endpoints; ALL push/in-app notifications are generated HERE from events (no other module writes `notifications`). FCM via queued job.
- `daily_stats`: scheduled command (nightly) aggregates orders/gmv/commissions by scope; admin reports read from it (live monitoring stays on `orders` with status filters).

### Phase C5 — Admin endpoints + Tests + Delivery
- Admin: users management, settings CRUD (via `SettingsRegistry` validation — type/min/max enforced; every change → `Audit::record` + cache invalidation), audit-logs viewer, commissions CRUD (effective-dated, no in-place edits), payouts processing, complaints queue, reports (from `daily_stats`).
- `is_public` settings exposed via public config endpoint — never leak internal values (platform commission etc.).
- Feature tests: webhook idempotency (same event twice = one payment), settlement math (commission snapshot, driver earnings, points borne by platform, negative platform_net flagged), wallet ledger uniqueness + lock, payout hold/reverse, referral qualification timing, points redemption cap, rating uniqueness, complaint→refund→reversal chain.
- `pint`, full `php artisan test`, update `docs/features.md`, delivery report.

## Hard Rules for Agent C

- NEVER write `orders.*`, `laundries.*`, `drivers.*` — emit events; owners update their tables.
- Wallet writes: always inside transaction + `lockForUpdate`; ledger is append-only.
- Webhook handlers MUST be idempotent (`payment_webhook_events` unique) — providers retry.
- `points_discount` reduces what the CUSTOMER pays but is borne by the PLATFORM — never reduce `laundry_net` or driver `earned_amount`.
- `platform_net` may be negative — compute honestly, surface in admin report; do not clamp.
- Refund after settlement → `SettlementService::reverse` (reversal entries), never mutate settled rows.
- Secrets: gateway/Brevo/Maps keys in `.env` only — `settings` must reject them via `SettingsRegistry`.
