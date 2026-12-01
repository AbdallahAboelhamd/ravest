# AGENT ENGINEERING RULES — Mandatory Standards

> This document is **mandatory** for every agent (A / B / C / Coordinator) working on this project through Git Worktrees.
> Every agent MUST read and follow it before modifying any code. These are requirements, not recommendations.

## 0. Project Context (read first)

Before any implementation, an agent MUST read:

- `docs/module-contracts.md` — the single source of truth for inter-module contracts (events, interfaces, permissions, table ownership, routes)
- `docs/conventions.md` — data types, enums, soft-delete policy, indexing, naming
- `docs/04-database-schema.md` — the approved ERD for its scope
- `docs/security.md` — security checklist for every endpoint
- `docs/features.md` — feature tracking (update status as you go)
- `AGENTS.md` / `CLAUDE.md` — Laravel Boost guidelines

## 1. Core Principles

- Security, correctness, maintainability, and performance take priority over implementation speed.
- Never introduce a security vulnerability to simplify implementation.
- Never sacrifice existing functionality to complete a task.
- Never assume existing code is secure or correct.
- Never make unrelated changes outside the assigned scope.
- Prefer simple, maintainable solutions over unnecessary abstractions.
- Follow the existing architecture and `docs/module-contracts.md` unless there is a documented reason to change it.

## 2. Security Requirements (Mandatory)

Every agent MUST:

1. Validate and sanitize untrusted input via Form Requests — never `$request->all()`.
2. Enforce authorization on every protected operation and resource via Policies/Gates — authentication alone is not enough.
3. Prevent IDOR and unauthorized cross-user/cross-tenant access (e.g., laundry staff cannot touch another laundry's orders).
4. Prevent SQL injection through Eloquent/parameterized queries only — no raw string interpolation.
5. Prevent mass assignment — `$fillable`/`$guarded` explicit; sensitive fields never fillable.
6. Apply secure authentication and authorization practices (Sanctum tokens, token revocation on logout).
7. Protect sensitive operations against abuse and brute force (named `RateLimiter::for` — see `docs/security.md` and `docs/conventions.md`).
8. Never expose passwords, tokens, secrets, internal stack traces, or sensitive data in responses or logs.
9. Protect file uploads: strict MIME/extension/size validation, private disk + signed URLs only.
10. Review XSS, CSRF, CORS, SSRF, and injection risks where applicable.
11. Never hardcode credentials, API keys, or secrets — `.env` only; **gateway/Brevo/Google Maps keys must never go into `settings`**.
12. Never disable security middleware or validation to make functionality work.
13. Ensure logs do not expose sensitive information (use the hidden-fields list in `docs/conventions.md`; `Audit::record` strips them automatically).
14. Apply secure defaults and least-privilege (Spatie permissions per `docs/module-contracts.md` §8).
15. Review dependencies for known vulnerabilities when introducing or updating them.
16. **Passwords are bcrypt-hashed only; OTP codes are stored hashed (`code_hash`); payment card data is never stored — tokens + last4 only.**

Every new endpoint MUST be reviewed for:

- Authentication requirements.
- Authorization requirements (Policy + ownership check).
- Input validation (Form Request).
- Data ownership (IDOR).
- Sensitive data exposure in the Resource.
- Abuse and rate-limiting risks.
- Error handling (no stack traces to clients).

## 3. Performance Requirements (Mandatory)

Every agent MUST:

1. Prevent N+1 queries — use `with()`/`load()` eager loading; watch API Resources.
2. Avoid unnecessary database queries; reuse loaded relations.
3. Use pagination (`cursor`/`paginate`) for all list endpoints — never return unbounded collections.
4. Review indexes for frequently queried/filtered columns (see `docs/conventions.md` §Indexing).
5. Avoid loading unnecessary columns (`select`) and relationships.
6. Avoid expensive operations inside loops (batch queries, `whereIn`).
7. Use the `database` queue for long-running work (no Redis on shared hosting) — never block HTTP requests with external calls (payment gateway, FCM, Google Maps) unless the contract requires it.
8. Use caching only when beneficial and define invalidation (e.g., `settings:all` cache, invalidated on edit).
9. Avoid unnecessary memory consumption; stream large exports.
10. Handle concurrent requests and race conditions — use `lockForUpdate` inside transactions where contracts require it (order cancellation vs pickup confirm, offer redemption, wallet ledger writes).
11. Use database transactions for multi-step operations (order creation, settlement, wallet entries).
12. Avoid redundant API calls and repeated computations.
13. Remember: **queue workers run via cron every minute on shared hosting** — design listeners/jobs accordingly (idempotent, retry-safe).

Do not introduce caching, queues, indexes, or abstractions without understanding their actual purpose and trade-offs.

## 4. Testing Requirements (Mandatory)

Every agent MUST:

1. Write automated tests for every new feature/behavior — **Pest or PHPUnit Feature tests** (project uses PHPUnit; follow `testing-best-practices` skill).
2. Update existing tests when behavior changes.
3. Cover successful scenarios, validation failures, unauthorized/forbidden, and relevant edge cases.
4. Cover database integrity and relationships (FK constraints, unique keys, ledger idempotency).
5. Test business rules independently of implementation details.
6. Test that a user cannot access another user's data (IDOR coverage).
7. Never delete or weaken existing tests to obtain a passing result.
8. Never mock the behavior the test is supposed to verify.
9. Never claim tests passed without actually executing them — report exact commands and results.
10. Before requesting integration: run relevant tests, then the full suite when feasible, plus `vendor/bin/pint --dirty --format agent`.
11. Use model factories (never seeders) inside tests.
12. **Use Laravel Boost MCP tools when the MCP server is available in your session** (it may not be — if unavailable, say so in the delivery report and use `php artisan`/schema docs as fallback):
    - `database-schema` — inspect real table structure before writing queries, factories, or migrations; never guess column names/types.
    - `database-query` — read-only SQL for data checks instead of tinker scripts.
    - `search-docs` — consult version-specific Laravel docs before relying on framework/package APIs.
    - `last-error` / `read-log-entries` — check the application log after test failures or unexpected behavior before debugging blind.
    - `browser-logs` — for any frontend-facing change.
    Report in the delivery report which Boost tools were used and what they confirmed.

## 5. Laravel-Specific Requirements (Mandatory)

- Use `php artisan make:` commands; follow existing conventions (singular controllers per `docs/conventions.md`).
- API responses via **Eloquent API Resources** with versioning under `/api/v1`.
- Validation via **Form Requests**; authorization via **Policies/Gates** (Spatie permissions, `web` guard).
- Money handling via the `Money` value object (bcmath) — **never float**.
- Enums per `docs/enums-list.md`; casts in models.
- Events per `docs/module-contracts.md` §6: `ShouldDispatchAfterCommit`, primitive/`Money` payloads, idempotent listeners, sync for state changes / queued for side effects.
- Interfaces per `docs/module-contracts.md` §5: implemented by the owning module, bound in its ServiceProvider.
- `orders.status` changes **only** through `OrderStateMachine`.
- Table writes only by the owning module per `docs/module-contracts.md` §2.
- Morph maps registered per-module in its ServiceProvider with `Relation::enforceMorphMap`.
- **Run `vendor/bin/pint --dirty --format agent` before every commit that touches PHP.**
- **Prefer Laravel Boost MCP tools over manual alternatives** (`database-schema` over reading migrations to infer structure, `database-query` over tinker SQL, `search-docs` over memory for Laravel APIs).
- Static analysis: if Larastan/PHPStan is configured, run it; do not add it without Coordinator approval.

## 6. Database Requirements

- Never modify existing production data.
- Never execute destructive database operations without explicit approval.
- Never use destructive migrations to simplify schema changes.
- Preserve existing data and backward compatibility.
- Add indexes based on actual query patterns.
- Enforce appropriate foreign keys and database constraints (`restrictOnDelete` default; `cascade` only for dependents).
- Use transactions for multi-step operations.
- Every new migration gets a unique filename; **never modify another agent's migration without coordination**.
- `is_current`/`is_active` columns: value `1` or `NULL` only — never `0` — when combined with UNIQUE.
- Local dev uses SQLite; schema must remain MySQL-compatible (avoid SQLite-only features).

## 7. Git Worktree Isolation (Mandatory)

- Work exclusively inside your assigned Worktree.
- Never modify another agent's working directory.
- Never commit directly to `main`.
- Never merge your own branch into `main` — only the Coordinator integrates.
- Never force-push, reset, or discard changes belonging to others.
- Do not modify shared files (`app/Contracts`, `docs/module-contracts.md`, migrations outside your scope) without coordination.
- Keep commits focused and descriptive; no unrelated files.
- Branch naming: `feature/{agent}-{short-name}`, `fix/{short-name}`, `refactor/{short-name}`.
- Resolve conflicts within your own scope before requesting merge.

## 8. Code Quality

- Follow existing naming conventions (`docs/conventions.md`).
- Use clear and meaningful names.
- Avoid duplicated business logic — extract to the owning module's service.
- Avoid unnecessary complexity.
- Keep controllers and services focused; separate responsibilities.
- Handle exceptions explicitly; avoid silent failures and broad `catch (\Throwable)` that hides errors.
- Preserve existing API contracts unless the task explicitly requires a change.
- Maintain backward compatibility wherever possible.

## 9. Dependency Management

- Do not introduce dependencies without clear justification (prefer existing capabilities; ask the Coordinator).
- Review security, maintenance, compatibility, and licensing before adding packages.
- Never update unrelated dependencies.
- Do not commit environment secrets or local configuration.

## 10. Mandatory Pre-Delivery Review

Before marking a task complete, every agent MUST verify:

- [ ] Assigned scope completed (tables/routes/events owned by my module only).
- [ ] No unrelated modifications.
- [ ] Security requirements reviewed (authn + authz + IDOR + validation + rate limits).
- [ ] Authorization and data ownership verified via Policies.
- [ ] Performance implications reviewed (N+1, pagination, indexes, transactions, locks).
- [ ] Database changes reviewed (FKs, uniques, no destructive ops).
- [ ] Contracts honored: no writes to other modules' tables; events/interfaces used correctly.
- [ ] Automated tests written or updated and **actually executed**.
- [ ] `vendor/bin/pint --dirty --format agent` run on changed PHP files.
- [ ] No secrets or sensitive information exposed.
- [ ] Changes committed to the assigned branch only (not `main`).

## 11. Mandatory Delivery Report

Every agent MUST provide:

1. Summary of implemented changes.
2. List of modified and created files.
3. Security review findings.
4. Performance considerations.
5. Tests added and exact execution results.
6. Known limitations or unresolved issues.
7. Database and migration changes.
8. Commit hash(es) and branch name.
9. Confirmation that no changes were made outside the assigned Worktree/scope.

## 12. Critical Violation Policy

Critical violations include:

- Introducing an exploitable security vulnerability.
- Bypassing authorization.
- Exposing sensitive information.
- Deleting or weakening existing tests to hide failures.
- Making unauthorized production database changes.
- Modifying another agent's Worktree.
- Committing directly to `main`.
- Claiming successful tests without execution.
- Writing to tables owned by another module.
- Changing `orders.status` outside `OrderStateMachine`.

If an agent discovers a critical security issue or a potentially destructive operation, it MUST stop the affected operation, document the issue, and notify the Coordinator.

No task is considered complete until its implementation, verification, and delivery report are reviewed by the Coordinator.
