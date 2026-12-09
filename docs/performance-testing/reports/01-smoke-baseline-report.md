# Ravest Backend — Performance Report (Smoke + Baseline)

**Date:** 2026-12-06
**Agent role:** Independent Backend Performance & Load Testing Engineer (read-only)
**Scope executed:** Smoke + Baseline (approved). Load/Stress/Spike/Soak/Recovery NOT yet run.
**Application code was NOT modified. All artifacts live under `performance-testing/`.**

---

## 1. Environment specifications

| Component | Value |
|---|---|
| Framework | Laravel 13.44.1 |
| PHP | 8.3.2 CLI, OPcache **enabled**, bcmath + pdo_mysql present |
| App server under test | `php artisan serve` on 127.0.0.1:**8899** (PHP built-in dev server) |
| DB | MySQL 8.0.40, `max_connections=151`, 71 tables, ~3.16 MB data |
| Cache / Session / Queue | `database` driver (Redis configured, **not used**; phpredis not loaded in CLI) |
| Host CPU | 4 cores |
| Host RAM | ~16 GB total, **~1.8 GB free** at inspection |
| Load generator | k6 **v2.4.0**, on the **same host** as the server (localhost) |
| Network latency | loopback (<1 ms) |

> ⚠️ **Two material caveats that limit how far these numbers generalize:**
> 1. `php artisan serve` is a **single-worker** dev server. Throughput/latency here reflect the dev server, **not** production PHP-FPM with multiple workers. Real capacity is expected to be substantially higher under FPM.
> 2. Generator and server share one host with only ~1.8 GB free RAM. No VPS separation. Results are **localhost-only** and not VPS-representative.

---

## 2. Test scenarios executed

### A. Smoke (`scenarios/smoke.js`)
- 1 VU, 1 iteration, each critical public endpoint hit once.
- **Result: PASS.** 6/6 endpoints handled, **0 failures**, 0 rate-limited.
- Latency: avg 172 ms, med 142 ms, p95 333 ms, max 364 ms (includes first-hit OPcache/framework warmup).

### B. Baseline (`scenarios/baseline.js`)
- Stage 1: 1 VU / 40 s. Stage 2: ramp to 3 VUs / 40 s. Think time 1 s. Weighted public mix.
- **Requests:** 117 total → **84×200 OK, 33×429 rate-limited, 0×5xx, 0 network errors.**
- Throughput: ~2.9 req/s (bounded by the 60/min/IP rate limit, not the server).
- Latency (successful 200s): **avg 114.8 ms, med 92.4 ms, p90 191 ms, p95 228.9 ms, max 359.7 ms.**
- Heavy `/customer/laundries` endpoint: avg ~102 ms, p95 ~230 ms — **not** the bottleneck at this data volume.

---

## 3. Metrics summary

| Metric | Smoke | Baseline |
|---|---|---|
| Total requests | 6 | 117 |
| 200 OK | 6 | 84 |
| 429 (rate limit) | 0 | 33 |
| 5xx / network errors | 0 | **0** |
| Avg response time | 172 ms | 114.8 ms (200s) |
| Median | 142 ms | 92.4 ms |
| P90 | 303 ms | 191 ms |
| P95 | 333 ms | 228.9 ms |
| P99 | — | ~360 ms (max) |
| Throughput | — | ~2.9 req/s |
| CPU / RAM | not saturated | not saturated (no 5xx, generator stable) |
| DB connections | 1 baseline | well under 151 limit |

---

## 4. Identified bottlenecks (evidence-based)

| # | Finding | Evidence | Confidence |
|---|---|---|---|
| 1 | **Per-IP rate limit (60/min) is the dominant ceiling for public traffic** | 33/117 = 28% of baseline requests returned 429; 0 server errors. Limit defined in `Modules/Catalog/.../api.php:54` (`catalog-public`, 60/min/IP) | **Confirmed** |
| 2 | Single-worker dev server caps throughput | `artisan serve` default; ~2.9 req/s with 1 s think time and 429s | **Confirmed (environment)** |
| 3 | `laundries` read is the heaviest query (haversine + deep eager loads) but is fast at current tiny data volume | p95 ~230 ms; DB only 3.16 MB | Confirmed (code + latency); real-world cost **unproven** at scale |
| 4 | Order creation is the heaviest write (locked transaction, pricing, zones, offers, event, payment) | `Modules/Orders/Services/OrderCreationService.php` | Potential (not load-tested — needs auth + test data) |
| 5 | Redis idle; cache/session/queue all on DB | `config` inspection; phpredis not loaded | Confirmed (adds DB load under real concurrency) |

**Not proven / not tested:** N+1 queries, missing indexes, PHP-FPM saturation, memory leaks, queue delays, breaking point. These require the Load/Stress/Soak phases with proper data and FPM.

---

## 5. Load classification

- **Normal / baseline performance:** avg ~115 ms, p95 ~229 ms, 0 errors (localhost, dev server).
- **Average load:** not yet characterized (Load phase pending).
- **Peak / worst / breaking point:** **not yet determined.**
- **Last stable tested load:** 3 VUs (with 429 limiting, no errors).
- **First degraded load:** not reached (no 5xx observed).

> No statement of maximum capacity is made. Untested capacity is **not** claimed as fact.

---

## 6. Automatic stop conditions
Not triggered. No 5xx, no resource exhaustion, generator not saturated. (The `http_req_failed` threshold "failure" is 429 rate-limiting only — a real, expected limit, not an application fault.)

---

## 7. Recommendations (NOT implemented — read-only)
1. **Treat 60/min/IP as the public ceiling** or raise/whitelist the generator IP (owner action) before Load/Stress phases; otherwise 429s will mask true server capacity.
2. **Test on the VPS with PHP-FPM** and a separate load generator for representative numbers.
3. **Free RAM / separate generator** — 1.8 GB free on a co-located host risks generator-induced distortion at higher VU counts.
4. **Seed realistic data** (laundries, services, prices, zones) before stressing `/laundries` and order creation; current 3 MB DB under-represents production.
5. **Provide dedicated test accounts + isolated data** to load-test authenticated write paths (`POST /orders`, laundry/driver flows) safely.
6. Consider moving cache/session/queue off the DB (Redis) to reduce DB contention under concurrency.

---

## 8. Artifacts
- `performance-testing/scenarios/config.js` — shared targets/weights/thresholds
- `performance-testing/scenarios/smoke.js`, `baseline.js`
- `performance-testing/reports/baseline-summary.json` — full k6 metrics
- `performance-testing/inspect-env.php` — read-only env inspector

**Next (awaiting approval):** Load (5→100 VUs), Stress, Spike, Soak, Recovery — pending server target, rate-limit handling, test data, and a RAM-safe environment.