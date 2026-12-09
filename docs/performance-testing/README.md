# Ravest Backend — Performance Testing

> Independent, **read-only** performance & load testing suite.
> This directory is the ONLY place this agent writes. The application code is never modified.

## 1. Application under test (discovered, not assumed)

| Item | Value |
|---|---|
| Framework | Laravel 13.44.1 |
| PHP | 8.3.2 (CLI, OPcache enabled, bcmath + pdo_mysql present) |
| Architecture | Modular monolith (`Modules/*`), API base `/api/v1` |
| DB | MySQL 8.0.40, `max_connections=151`, 71 tables, ~3.16 MB data |
| Cache / Session / Queue | all `database` driver (Redis configured but **not** used by app; phpredis ext not loaded in CLI) |
| Auth | Laravel Sanctum (Bearer token) |
| Realtime | Reverb (port 8080, not running) |
| Routes | ~180 API routes across 9 modules |

## 2. Test environment (current host)

| Resource | Value |
|---|---|
| CPU | 4 cores |
| RAM | ~16 GB total, **~1.8 GB free** at inspection |
| App server | **NOT running** (ports 8899/8000/8080 closed) |
| MySQL | listening on 3306 |
| Redis | listening on 6379 (unused by app) |
| Load generator | same host as server (localhost) — results are localhost-only, not VPS-representative |

## 3. Critical endpoints identified

Public (no auth):
- `GET /api/v1/config`, `/faqs`, `/policies`, `/policies/{slug}`
- `GET /api/v1/customer/categories`, `/garment-types`
- `GET /api/v1/customer/laundries`  ← **heaviest read** (haversine distance + deep eager loads: services→prices→garmentType, extras, offers, zones, favorites)
- `GET /api/v1/customer/laundries/{laundry}`

Authenticated (write / critical business ops):
- `POST /api/v1/customer/orders`  ← **heaviest write** (locked DB transaction, pricing, zone resolution, offers, event dispatch, payment intent)
- `GET /api/v1/customer/orders`, `/orders/{order}`, `/orders/{order}/tracking`
- laundry/driver/admin flows (gated by Sanctum + spatie permissions)

## 4. Rate limiting (dominates load-test design)

- `catalog-public`: **60 req/min per IP** (all public catalog endpoints)
- Most authed groups: `throttle:60,1` (60/min)
- `otp-send`, `login`, `driver-location`: custom named limiters
- No global `api` throttle

> A single-IP load test against public endpoints will return `429 Too Many Requests` after ~60 req/min. This is a real, expected limit — not a failure.

## 5. Planned scenarios (`scenarios/`)

| File | Purpose | Default profile |
|---|---|---|
| `smoke.js` | 1 VU, 1 iter, all critical endpoints | sanity |
| `baseline.js` | 1–5 VUs, steady | reference latency |
| `load.js` | ramp 5→10→25→50→100 VUs | find stable capacity |
| `stress.js` | ramp to breaking point | first degraded load |
| `spike.js` | sudden 0→100→0 | elasticity/recovery |
| `soak.js` | sustained 25 VUs, long | leaks/degradation |
| `recovery.js` | post-stress cooldown | recovery verification |

All scripts: thresholds auto-abort on error rate > 10 %, and never print secrets/tokens.

## 6. Prerequisites before intensive tests (BLOCKERS)

1. **App server must be started** (`php artisan serve`), or a reachable base URL provided.
2. **k6 is not installed** — authorization required to install, OR fall back to the existing `load-test.php` (curl_multi) generator.
3. **Low free RAM (1.8 GB)** + generator co-located with server → high risk of generator/resource saturation skewing results. Localhost results are not VPS-representative.
4. **Test data**: DB has minimal data (~3 MB). Authenticated journeys need dedicated test accounts + isolated seed data (created by the owner, not this agent).
5. **Rate limits**: decide whether to (a) accept 429 as the realistic ceiling, (b) test authenticated endpoints, or (c) whitelist the generator IP (owner action).

## 7. Safety

- No production testing without explicit written authorization.
- Auto-stop on: HTTP error > 10 %, CPU saturation, RAM exhaustion, DB connections near 151, unresponsive app, or generator saturation.
- Never modify app data, config, or code. Recommendations only.