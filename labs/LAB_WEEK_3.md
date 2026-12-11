# Lab Week 3 — "Ship It Safely": Interface, External Data, Tests, Containers, Operations, Capstone

**Time:** 5 × 75 min (Session 5 = capstone) · **Deliverable:** `week3_lab_report.md` + capstone feature with tests + a 10-minute demo.
**Needs:** PHP, the Python venv, PostgreSQL (see Week 1 for start/stop). Docker is **optional**: where a step needs it, a "no Docker" alternative is given.
Baseline: `php tests/run_tests.php` → **26 passed, 0 failed**; `PY -m pytest -q tests/test_ml_pipeline.py` → **2 passed**.

---

## Lab 1 — Audit the interface for injection (Session 1, 75 min)
`public/assets/js/dashboard.js` builds HTML with template literals and `innerHTML`; PHP views use `ViewRenderer::escape()`.
1. **Inventory.** Grep every `${…}` that lands inside an `innerHTML` assignment: `grep -n '\${' public/assets/js/dashboard.js public/assets/js/benchmarks.js`. For each, classify the value as **(a)** escaped via `escapeHtml` / `esc`, **(b)** numeric (`Number()`, `.toFixed()`), **(c)** constant, or **(d)** neither. Produce a table.
   **What a careful reviewer finds in this repo:** string fields from the API (`patient_id`, `feature`, `risk_tier`, `recommended_protocol`) are escaped; numbers are coerced. The remaining *unescaped* interpolations are values the system itself writes — e.g. `m.roc_auc` … `m.f1_score` (from `data/model_evaluation.json`) and `evalData.model_version`. Argue whether that is acceptable. (Trust boundary: anyone who can write to `data/` already controls the model bundle, i.e. can execute code — so escaping those values buys little, but it is cheap and removes the argument.)
2. **Attack it.** Server-side validation allows `patient_id` only `[A-Za-z0-9\-_]{3,64}`, which blocks markup. Prove it: `curl -i -X POST localhost:8099/api/predictions -H 'Content-Type: application/json' -d '{"patient_id":"<img src=x onerror=alert(1)>", ...}'` → **422** naming `patient_id`. Now explain why `escapeHtml` is *still* required (the DB and imported data are not guaranteed to have passed this validator; defense in depth).
3. **CSV export.** `GET /api/reports/predictions.csv` uses `fputcsv`, which quotes fields but does **not** neutralise spreadsheet formulas (`= + - @` at the start of a cell). `patient_id` may legally start with `-` (e.g. `-A1`). Create such a record, export, open in a spreadsheet, and describe what happens. Propose the standard fix (prefix `'` or a tab to cells beginning with `= + - @`) and where to put it so *every* CSV path is covered (`CsvResponse::send`).
4. **Single source of truth.** Open `views/partials/help.php`; confirm tier descriptions come from `RiskTier`. Change a threshold in a scratch copy and show the help text follows automatically. Why is this better than documenting thresholds in prose?

## Lab 2 — External benchmarks: policy, weighting, suppression (Session 2, 75 min)
1. **Policy tests.** Read `src/External/Http/CurlHttpClient.php` and `tests/Unit/ExternalDataPolicyTest.php`. It refuses `http://`, off-allowlist hosts, and look-alikes such as `https://data.cms.gov.evil.example/`. **Add** two more refusal cases and prove they pass or expose a bug: userinfo trick `https://data.cms.gov@evil.example/x` and a non-default port `https://data.cms.gov:8443/x`. (Decide whether the second *should* be refused; justify.) **Advanced:** try `https://evil.example\@data.cms.gov/x` — PHP's `parse_url` reports host `data.cms.gov`, but a different URL parser (libcurl) may disagree about where the host starts. Parser differentials are a classic SSRF bypass: research how cURL parses it, and propose validating with the same parser that makes the request or rejecting backslashes outright.
2. **Mutation testing, by hand.** In `CmsHrrpImporter::toInt`, change the suppressed-value branch so `"Too Few to Report"` becomes `0` instead of `null`. Run `php tests/run_tests.php` — which test fails (`testSuppressedValuesBecomeNullNotZero`)? Revert. Repeat once with a mutation of your choice in `CdcPlacesImporter` (e.g. take the *oldest* year instead of the latest). A test suite you cannot break is not a test suite.
3. **Weighting demo (SQL, no data changed).**
   ```sql
   WITH h(name, discharges, readmits) AS (VALUES ('Small',20,10),('Big',2000,200))
   SELECT ROUND(AVG(100.0*readmits/discharges),2)                    AS simple_mean_pct,
          ROUND(100.0*SUM(readmits)/SUM(discharges),2)               AS weighted_pct
   FROM h;
   ```
   **Expected:** simple mean **30.00 %** (the 20-discharge hospital dominates) vs weighted **10.40 %**. Map this to `PostgresExternalDataRepository` (`SUM(...)::numeric*100 / NULLIF(SUM(discharges) FILTER (WHERE readmissions IS NOT NULL),0)`): why is the denominator filtered on *readmissions not null*? (Suppressed rows must leave **both** numerator and denominator.)
4. **Status & staleness.** `php bin/console.php external:status` on this machine reports `hrrp … last attempt: failed | last success: never | STALE` and `places … last attempt: failed | last success: 2026-12-08 … | fresh`. Questions: What does "last attempt failed but fresh" mean for the dashboard? Where is the 120-day rule (`EXTERNAL_STALE_AFTER_DAYS`) applied (`ExternalBenchmarkService::decorateStatus`)? Why must a failed sync **not** wipe existing benchmark rows (see `testIncompleteDownloadLeavesExistingDataUntouched`)? Find the failure reason in the sync log table or application log (network? dataset id?), and propose a runbook entry.
5. **Network isolation.** Confirm only the CLI (`external:sync`) performs outbound HTTP: `grep -rn "CurlHttpClient\|getJson" src/Http src/Service` (expect no controller use). State the three reasons this matters (latency, SSRF surface, no public trigger).

## Lab 3 — Test strategy (Session 3, 75 min)
1. **Map the pyramid.** List each test file and place it as unit / component / integration. Which seams have *no* test? (Expected gaps: `PostgresClinicalRepository` SQL, `ViewRenderer` escaping, `dashboard.js`, `ProcOpenProcessRunner` timeouts, `ApiSecurityMiddleware`.)
2. **Write two missing tests**, test-first:
   - `ApiSecurityMiddleware`: (a) POST with `Content-Type: text/plain` → 415; (b) key configured + wrong key → 401; (c) key configured + correct key via `X-API-Key` **and** via `Authorization: Bearer` → request proceeds; (d) key empty → proceeds. Use a `Request` value object and a null logger (Week 1 Lab 4).
   - `ViewRenderer::escape`: `<script>`, quotes, `null`, and invalid UTF-8 (`ENT_SUBSTITUTE` must not return an empty string).
3. **Python side.** `PY -m pytest -v tests/test_ml_pipeline.py`. Read both tests. Which behaviours of `cli_bridge.py` do they pin (JSON-only STDOUT, error JSON, exit code)? Add a test that a stray STDOUT write *inside* `run_predict` does not corrupt output (see Week 2 Part 5a).
4. **Speed budget.** Time the PHP suite and the Python suite (`time php tests/run_tests.php`; pytest ≈ 6 s here). Which would you run on every save, and which only in CI? Why is the zero-dependency PHP runner a feature *and* a limitation (no filtering, no coverage, no data providers)?
5. **Fakes vs mocks.** In `FakeExternalSupport.php`, the `FakeHttpClient` records requests. Show one test where asserting on the *recorded request* (not on a mock's call count) caught a real behaviour (`testSyncSendsCuratedFilterAndExplicitColumns`).

## Lab 4 — CI/CD, containers, and the secrets problem (Session 4, 75 min)
### 4a. Read the pipeline
Open `.github/workflows/ci.yml`. List each step and the *failure class* it catches (PHP syntax, PHP logic, Python, compose YAML). **What does it not catch?** Expected answers: SQL against a real database; the Docker image actually building; the HTTP front controller (`index.php`); front-end JS.

### 4b. A real defect to find — the Docker build context
> **Baseline note:** the original project had **no `.dockerignore`**; the published baseline now includes one. To run this exercise as written, temporarily rename it (`mv .dockerignore .dockerignore.off`) and restore it afterwards.

The `Dockerfile` ends with `COPY . /var/www/html`; without a `.dockerignore` the whole directory is sent as build context.
1. Measure what would be sent: `du -sh .pgdata .venv data` → on this machine **~102 MB, ~902 MB, ~8 MB**; plus `.env`, `_archive/`, `.idea/`, and logs.
   *No Docker?* Reason it through: Docker sends the whole context unless excluded.
2. List the consequences. Expected: **(i) secrets** — `.env` (DB password, API key) is baked into an image layer; **(ii) raw database files** from `.pgdata` ship to production; **(iii) the host's `.venv` overwrites the image's Linux venv** created two steps earlier (it contains Windows binaries here), so `ML_PYTHON_BIN=/var/www/html/.venv/bin/python3` would not run; **(iv)** a ~1 GB context makes builds slow and caches useless.
3. **Fix it.** Add `.dockerignore`:
   ```
   .env
   .env.*
   !.env.example
   .venv/
   .pgdata/
   .idea/
   .git/
   .pytest_cache/
   __pycache__/
   _archive/
   storage/logs/*
   data/*.joblib
   ```
   Then check: with Docker, `docker build --no-cache -t cps-test . && docker run --rm cps-test ls -la /var/www/html | grep -E '\.env$|\.pgdata'` must print nothing. Without Docker, review by simulating the context: `tar --exclude-from=.dockerignore -cf - . | wc -c`.
4. **Other compose findings** (`docker-compose.yml`): default `DB_PASSWORD:-change_me_in_production`; the default `API_AUTH_KEY:-` is empty (writes open — Week 1). Replace with `${DB_PASSWORD:?DB_PASSWORD is required}` and decide how production should treat an empty `API_AUTH_KEY`. Validate: `docker compose config -q` (or review YAML).
5. **Healthcheck truth.** `depends_on: condition: service_healthy` guarantees Postgres accepts connections at start only. It does not apply schema later (init scripts run on first volume creation only) and says nothing about runtime outages. Draw what happens when Postgres restarts under load; which HTTP status do clients get and which endpoint tells the orchestrator?

### 4c. Make CI catch what it misses (stretch)
Add a job with a `postgres:16` service container that runs `php bin/console.php db:migrate`, `db:seed`, and a script that exercises `PostgresClinicalRepository` (e.g. cohort query returns rows; `ON CONFLICT` upsert is idempotent). Also add a smoke step: start `php -S` and `curl` malformed JSON, expecting **400** (this would have caught the `index.php` regression from Week 1).

## Lab 5 — Observability: health & metrics (Session 4, second half; 35 min)
1. With the database running and the PHP dev server up: `curl -s localhost:8099/api/health` → `{"status":"ok", … "postgres_database":"connected"}` **[200]**. Stop Postgres (`pg_ctl -D .pgdata stop -m fast`) and repeat → `{"status":"degraded", … "unreachable"}` **[503]**. Restart and confirm recovery.
2. `curl -s localhost:8099/api/metrics`. Metrics present: `dhhs_database_up`, `dhhs_ml_engine_up`, `dhhs_patients_total`, `dhhs_admissions_total`, `dhhs_predictions_total`, `dhhs_high_risk_predictions_total`. **They are all state gauges/counters read from the database — there is no request-latency histogram and no error-rate counter.** So the three alerts the course suggests (5xx rate, inference p95 latency, benchmark staleness) *cannot* be built from `/api/metrics` today. Design the additions (names, types, labels) and decide where to increment them (`Application::handleException`, the inference engines).
3. **Exposure.** `nginx/default.conf` routes everything to `index.php`, so `/api/metrics` and `/api/health` are public. Decide: restrict by network/ACL, require the API key (note the middleware protects only non-GET), or both.
4. Production `php.ini` sets `display_errors = Off`; the dev server did not (Week 1 showed raw fatals). Verify with `php -i | grep display_errors` and explain how that, plus `APP_DEBUG=false`, prevents information disclosure.

---

## Lab 6 — Capstone (Session 5, 75 min build + 10 min demos each)
Pick **one**; follow the process: *spec → failing test → implement → docs → demo*.
1. **Threshold policy.** Tier cut-offs configurable (`config/ml.php`), validated (strictly increasing within (0,1)), `RiskTier::fromProbability` uses them; help page and tests follow. Required tests: boundaries, invalid config rejected.
2. **Censoring fix.** Make the cohort query (`ml/queries.sql` and the repository) exclude discharges inside the open 30-day window from the denominator (Week 1 Lab 7 E1). Test with literal rows.
3. **Fail-closed auth.** In production, refuse to serve writes when `API_AUTH_KEY` is empty; test the middleware matrix (Lab 3.2).
4. **Calibration panel.** Add reliability-curve data (deciles of predicted vs observed) to `model_evaluation.json` generation or a new endpoint, plus a Plotly chart. Be honest in the UI about the synthetic labels.
5. **Integration CI.** The Lab 4c Postgres-backed job.
6. **Metrics that matter.** Implement the request-latency and error-rate metrics from Lab 5.2 with tests.
7. **EXPIRED/labels hygiene (data).** Fix the generator so `readmitted_30d` is consistent with each patient's admission timeline (Week 1 Lab 7 E2), retrain on a scratch copy, and report the effect on AUC. Discuss: why would a *more honest* dataset likely lower the AUC?

### Demo checklist (10 min)
Problem statement · the failing test you wrote first · the diff (≤ 100 lines) · a live run · one thing you chose *not* to do and why.

---

## Rubric (100 pts)
| Item | Pts |
|---|---|
| Lab 1 audit table is complete; CSV-formula risk understood and a fix proposed | 10 |
| Lab 2 refusals, mutation tests, weighting demo, status runbook | 15 |
| Lab 3 two new tests (middleware matrix, escape) written test-first and passing | 15 |
| Lab 4 `.dockerignore` fixed with consequences explained; compose findings; CI-gap analysis | 15 |
| Lab 5 health/metrics experiments and metric-design proposal | 10 |
| Capstone correctness, tests, security/error handling | 25 |
| Demo clarity and honesty about limits | 10 |

## Instructor key (short)
- **Lab 1:** string fields are escaped; unescaped = numbers and model-evaluation values from `data/`. `patient_id` regex rejects markup with 422, so a payload cannot be stored through the API. CSV: `fputcsv` quoting does not stop formulas; fix in `CsvResponse::send` by prefixing a single quote.
- **Lab 2.3:** simple mean 30.00 % vs weighted 10.40 %. Suppressed rows leave both numerator and denominator.
- **Lab 2.1 (verified with `parse_url`):** `https://data.cms.gov@evil.example/x` → host `evil.example` → refused (good). `https://data.cms.gov:8443/x` → host `data.cms.gov` → **accepted**: the policy checks scheme and host only, never the port. Impact is low (TLS is still verified against the real host) but it is a policy gap; a good answer adds a port check (443 only) and a test.
- **Lab 4b:** no `.dockerignore` — verified. Consequences (i)–(iv) as listed.
- **Lab 5:** `/api/health` 200→503 verified when Postgres stops; `/api/metrics` exposes only state metrics.
- **Capstone grading:** reward a tiny, tested, honest change over a large one.

## Cleanup
Stop the PHP server and Postgres; delete scratch routes/records; keep `.dockerignore` only if your instructor accepts it into the baseline; ensure `.env` is not included in any archive or report you submit.
