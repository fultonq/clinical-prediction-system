# Lab Week 1 — "Trust Nothing at the Seams": Kernel, Container, Boundaries, SQL

**Time:** 5 × 75 min (one block per session) · **Work in:** a scratch copy/branch · **Deliverable:** a short `week1_lab_report.md` plus passing tests.
**Needs:** PHP 8.2+ (`php -v`), PostgreSQL reachable per `.env` (this project's cluster is on port **5433**), `psql`.

### Start the database (if it isn't running)
```bash
# Windows (Git Bash) — adjust path to your PostgreSQL install
export PATH="$PATH:/c/Program Files/PostgreSQL/17/bin"
pg_ctl -D .pgdata -o "-p 5433" -l storage/logs/pg.log start      # stop later with: pg_ctl -D .pgdata stop -m fast
php bin/console.php db:ping                                          # expect: success
export PGPASSWORD=...   # read from your own .env; never paste it into reports or commits
```
Baseline check before you begin: `php tests/run_tests.php` → **26 passed, 0 failed**.

---

## Lab 1 — Trace a request (Session 1, 20 min)
1. In `bootstrap/app.php`, add `$router->get('/api/ping', fn ($r) => new \App\Http\JsonResponse(['status' => 'ok']));`
   (the route block sits near the other `$router->get(...)` lines).
2. `php -S 127.0.0.1:8099 -t public public/index.php` then `curl -i localhost:8099/api/ping`.
3. Put a temporary `error_log(__METHOD__);` in `Request::capture`, `ApiSecurityMiddleware::handle`, `Router::dispatch`, and your closure. Record the order in which they fire.
   **Expected:** capture → handle → dispatch → closure.
4. Remove the logging; keep the route only if your instructor says so.

## Lab 2 — The error boundary (Session 1, 35 min)
Background: `Request::capture()` once ran *outside* `Application::handleHttp()`'s `try/catch`, so malformed JSON crashed with an uncaught `JsonException` instead of a 400. It is fixed; you will prove the test guards it.
1. Run: `curl -i -X POST localhost:8099/api/predictions -H 'Content-Type: application/json' -d '{bad json'` → **400**, `"status":"malformed_json"`, an `X-Request-Id` header.
2. **Break it on purpose.** In `public/index.php` change `Request::capture(...)` back to `Request::capture()`. Re-run curl → fatal error. Run `php tests/run_tests.php`.
   *Question:* does `ApplicationBoundaryTest` fail? (It tests the `handleHttp(callable)` path, so it will **not** notice `index.php` regressing.) Write down why, and propose one way to close that gap (e.g. an HTTP smoke test in CI that curls `php -S`).
3. Restore the fix. Confirm 400 again and 26/26 tests.
4. Add **one** new test to `ApplicationBoundaryTest`: a `ClinicalValidationException` thrown inside a route returns status `validation_error` with an `errors` object.

## Lab 3 — Routing is behavior (Session 1, 10 min)
Predict, then run (`php` snippet or test): register `GET /api/patients/{patientId}` **before** `GET /api/patients/export`, then dispatch `GET /api/patients/export`.
**Expected:** `{"hit":"param","p":{"patientId":"export"}}` — the parameter route swallows it. Fix by registering the literal route first. Note that `/api/patients/{patientId}/predictions` is *not* affected: `$` anchors the regex and `[^/]+` can't cross `/`.

## Lab 4 — The container (Session 2, 75 min)
1. Read `src/Container/Container.php`. Annotate `get()`, `autowire()`, `$resolving`.
2. Classify every registration in `bootstrap/app.php` as `instance` / `singleton` / `bind` and justify each in one sentence.
3. **Failure cleanup test.** Add to `tests/Unit/ContainerTest.php`: bind `'bad'` to a closure that throws; call `get('bad')` twice inside try/catch.
   **Expected:** both calls throw the *original* exception — never `ContainerException` "Circular dependency". Then temporarily remove the `finally { unset(...) }` block, rerun, observe the second call now fails with a false cycle, and restore it.
4. **Swap an implementation.** Create a `NullLogger implements LoggerInterface` in `tests/Unit/` and bind it in a test container; assert nothing is written to `storage/logs/app.log`.
5. Explain in 3 sentences why `Router` receives `ContainerInterface` (not `Container`).

## Lab 5 — DTOs, enums, and clinical validation (Session 3, 75 min)
1. Read `PredictionRequestDTO` and `PredictionRequestDtoTest`.
2. **Find the domain gap.** `ALLOWED_DISPOSITIONS` includes `EXPIRED`, but (a) a deceased patient cannot be readmitted, and (b) the training data contains only `AMA, HOME, HOME_HEALTH, REHAB, SNF` (check: `cut -d, -f7 data/clinical_training_cohort.csv | sort -u`), so the model has never seen `EXPIRED` and its score would be meaningless. Write the **failing test first**: a request with `discharge_disposition = EXPIRED` must produce a 422 whose `errors` object contains `discharge_disposition` and a clear message. Then implement it in `PredictionRequestDTO`. Discuss: should `EXPIRED` stay in the list but be rejected, or be removed? (Hint: think about CSV batch uploads and error messages.)
3. `RiskTier` boundary test: assert `fromProbability` for `0.0, 0.2499, 0.25, 0.4999, 0.50, 0.7499, 0.75, 1.0` → LOW, LOW, MODERATE, MODERATE, HIGH, HIGH, CRITICAL, CRITICAL.
4. Discuss: why is `RiskTier` a backed enum and not a class constant array? Where else in the repo is it consumed (`views/partials/help.php`, DB `CHECK` constraint on `prediction_audit_logs.risk_tier`)? What breaks if you add a fifth tier?

## Lab 6 — Status codes and security (Session 4, 75 min)
Produce each response with `curl -i` (server from Lab 1; stop Postgres for 503) and fill the table:

| Trigger | Expected status | `status` field | How you produced it |
|---|---|---|---|
| Malformed JSON | 400 | `malformed_json` | |
| Valid JSON, invalid clinical value | 422 | `validation_error` | |
| `POST` with `Content-Type: text/plain` | 415 | `unsupported_media_type` | |
| Unknown route | 404 | `error` | |
| DB stopped, `GET /api/patients/PAT-1/predictions` | 503 | `database_unavailable` | `pg_ctl -D .pgdata stop -m fast` |
| ML bridge broken (`ML_PYTHON_BIN` pointing at a bad path) | 502 | `ml_engine_unavailable` | |
| `API_AUTH_KEY` set, no key sent, POST | 401 | `unauthorized` | |
| `API_AUTH_KEY` **empty**, no key sent, POST | **not 401** (request proceeds) | — | |

Then:
1. Follow one `X-Request-Id` into `storage/logs/app.log` (JSON lines). Which level did a 4xx vs a 5xx get logged at?
2. With `APP_DEBUG=true`, find what the 503 body discloses (host, port, driver message). Why is that unacceptable in production, and where does `docker-compose.yml` set it off?
3. **Fail-closed auth (graded stretch):** make the app refuse to serve write endpoints when `APP_ENV=production` and `API_AUTH_KEY` is empty. Put it in the middleware, add a test, document the new behavior in `readme_documentation.md`.

## Lab 7 — 3NF and window functions (Session 5, 75 min)
Open `labs/week1/queries_lab.sql` and run it section by section.
1. **D1** — median days-to-readmission by category. *Reference result (this dataset):* Heart Failure 12, COPD 13, Pneumonia 14, … Acute Kidney Failure 16.5. Why `PERCENTILE_CONT` instead of `AVG`?
2. **D2** — `EXPLAIN`. Expect an *Index Only Scan* on `idx_admissions_patient_timeline` feeding a `WindowAgg` with **no Sort**. Drop that index inside a transaction, re-explain, `ROLLBACK`, and describe the change.
   ```sql
   BEGIN; DROP INDEX idx_admissions_patient_timeline; EXPLAIN ...; ROLLBACK;
   ```
3. **E1** — right-censoring on literal rows. P2 (discharged 5 days before the cut-off) must be `UNKNOWN`, not "not readmitted". Rewrite the production query in `ml/queries.sql` so discharges inside the open window are excluded from the denominator.
4. **E2 — a finding to discuss.** Compare the stored `readmitted_30d_actual` with the timeline-derived flag. In this dataset they **barely agree**: e.g. of rows stored `TRUE`, only a minority have a follow-up admission within 30 days, and the timeline-derived 30-day rate is ≈5.9% (1,711 of 29,000 eligible discharges; the `/api/analytics/readmission-windows` endpoint reports this) while the label prevalence used for ML is 38.75%. The synthetic generator draws labels independently of the admission timeline. Questions: Which one do the *dashboard KPIs* use? Which one trains the model? What would a clinician conclude from putting them side by side? How would you fix the generator?
5. **E3** — `confdeltype = 'c'` on `prediction_audit_logs_admission_id_fkey`: deleting an admission silently deletes its audit trail. Write the `ALTER TABLE ... ON DELETE RESTRICT` migration (do **not** run it on the shared database), and a `REVOKE DELETE, UPDATE ON prediction_audit_logs FROM dhhs_app` proposal.

---

## Deliverable & rubric (100 pts)
| Item | Pts |
|---|---|
| Lab 1–3 trace/boundary findings, including why the test misses an `index.php` regression | 20 |
| Container tests (failure cleanup, NullLogger) pass | 15 |
| `EXPIRED` rule + `RiskTier` boundary tests (test-first evidence) | 15 |
| Status-code table complete and reproducible | 15 |
| SQL: D1/D2/E1 correct, E2/E3 reasoning sound | 25 |
| Report clarity; no secrets or real credentials included | 10 |

## Instructor key (short)
- Lab 2 step 2: `ApplicationBoundaryTest` passes even with the broken `index.php` — expected; the gap is intentional. Good answers: CI curl smoke test; or move capture into `Application::run()` so there is one code path.
- Lab 3: first match wins; literal routes first.
- Lab 4: container tests above already pass on the baseline; the `finally` removal demo must fail then be restored.
- Lab 6: debug output contains host, port and driver text; production compose sets `APP_DEBUG=false`.
- Lab 7 E2: stored `TRUE` ↔ derived: 4,384 no follow-up vs 646 follow-up vs 6,208 last-admission (NULL) — the label is essentially independent of the timeline. Stored `FALSE`: 7,778 / 1,065 / 8,919. (Counts from the baseline dataset; they will change if data is regenerated.)

## Cleanup
Stop the PHP server (Ctrl+C), `pg_ctl -D .pgdata stop -m fast`, revert experiments (`index.php`, dropped index rolled back), delete scratch routes.
