# DHHS Clinical Prediction System — 3-Week Teaching Plan

**Audience:** Developers with working knowledge of PHP *or* Python and basic SQL.
**Format:** 3 weekly modules × 5 sessions (~2 h each: 45 min concept, 75 min lab). A practice quiz closes each week, with answers and explanations.
**Capstone:** End of Week 3 — each learner ships one new feature end-to-end (see Week 3, Session 5).

> Instructor's principle (27 years of scar tissue): *teach the boundaries first.* In this system nearly every defect that matters happens at a seam: PHP↔Python, app↔database, model↔clinician, dev↔prod. Each week is organized around one set of seams.

---

**Hands-on labs:** `labs/LAB_WEEK_1.md`, `labs/LAB_WEEK_2.md`, `labs/LAB_WEEK_3.md` (helpers in `labs/week1/` and `labs/week2/`).

## Course Map

| Week | Theme | Seams studied | Key repo areas |
|------|-------|---------------|----------------|
| 1 | The application core and the data it trusts | HTTP↔domain, domain↔database | `src/Container`, `src/Domain`, `src/Http`, `src/Foundation`, `src/Repository`, `ml/schema.sql`, `ml/queries.sql` |
| 2 | The ML engine and how it is wired in | PHP↔Python, training↔inference, model↔human | `ml/machine_learning.py`, `ml/cli_bridge.py`, `ml/fastapi_server.py`, `src/ML`, `data/model_evaluation.json` |
| 3 | Delivering, verifying and operating it | code↔test, container↔prod, internal↔external data | `views/`, `public/assets/js`, `src/External`, `tests/`, `.github/workflows/ci.yml`, `docker-compose.yml` |

### Prerequisites / Setup (before Day 1)
1. `composer`-free PHP 8.2+ with `pdo_pgsql`, `curl`, `zip`; Python 3.12 venv; Docker; PostgreSQL 16 (compose provides it).
2. Copy `.env.example` → `.env`. **Never commit `.env`**; learners generate their own `API_AUTH_KEY`.
3. `pip install -r requirements.txt`; `php tests/run_tests.php`; `pytest tests/test_ml_pipeline.py` must be green before class starts.
4. Read `project_summary_description.md` (10 min).

---

# WEEK 1 — Application Core & Data Architecture

### Learning objectives
By Friday, learners can: (1) trace a request from `public/index.php` to a JSON response; (2) explain why the system uses constructor injection and interfaces; (3) validate clinical input with immutable DTOs; (4) map failures to correct HTTP status codes; (5) justify the 3NF schema and write window-function queries.

### Session plan

| # | Topic | Concepts | Lab |
|---|-------|----------|-----|
| 1 | Zero-framework kernel | PSR-4 autoload (`bootstrap/autoload.php`), front controller, `Router` regex params, `Request` as immutable value object | Add a `GET /api/ping` route; trace it in the debugger |
| 2 | Dependency Injection | Reflection autowiring in `Container`, `bind` vs `singleton` vs `instance`, circular detection (`$resolving` + `finally`), interface-to-concrete bindings in `bootstrap/app.php` | Write a failing circular dependency test, then fix it; swap `LoggerInterface` for a null logger |
| 3 | Domain modeling | `PredictionRequestDTO` sanitizing/validation, `readonly` classes, backed enum `RiskTier::fromProbability()`, entity vs DTO | Add a validated field (e.g. `discharge_disposition`) with tests |
| 4 | Error & security boundary | `Application::classifyException` → 400/404/422/502/503, `X-Request-Id` correlation, `ApiSecurityMiddleware` (415 JSON guard, `hash_equals`, OWASP headers) | Force each status code; follow one request ID through `storage/logs` |
| 5 | 3NF + SQL analytics | Why `icd10_catalog` exists (transitive dependency), junction table `admission_diagnoses`, JSONB + GIN audit ledger, partial index on `is_primary`, `LEAD() OVER (PARTITION BY…)`, `DENSE_RANK()`, `ROW_NUMBER()` dedupe | Write a query: median days-to-readmission per category; read it with `EXPLAIN` |

### Instructor talking points (the non-obvious lessons)
- **Auth is opt-in.** `ApiSecurityMiddleware` only enforces the key when `API_AUTH_KEY` is non-empty, and only for non-GET API calls. An empty key = open write endpoints. Discuss "fail-open vs fail-closed" and when production should refuse to boot without a key.
- **Right-censoring.** The `LEAD()`-based 30-day flag treats a patient's *last* admission as "not readmitted" (`next_admit_date` is NULL). Recent discharges therefore look artificially safe. Compare to `readmitted_30d_actual` (nullable boolean — NULL means *unknown*, not *false*).
- **Audit tables are append-only** — and the FK to `admissions` uses `ON DELETE CASCADE`, which quietly contradicts "immutable ledger". Debate: should it be `RESTRICT`?
- **Case study — a fixed defect (Session 1):** originally `public/index.php` called `Request::capture()` *outside* `Application::handleHttp()`'s `try/catch`. `capture()` uses `JSON_THROW_ON_ERROR`, so malformed JSON died with an uncaught `JsonException` (HTTP 200 + PHP fatal text) instead of the documented 400. The baseline is now fixed: `handleHttp()` accepts a `Request` *or a factory* (`Request::capture(...)`), and `Request::captureMetadata()` supplies a body-free request for logging/rendering if capture fails. Regression tests: `tests/Unit/ApplicationBoundaryTest.php`. Lab: learners revert the fix, watch the new test fail, then restore it; discuss why tests that build `Request` directly never exercised `capture()`.
- **Container trade-off.** Reflection autowiring is convenient; it fails at runtime, not at compile time. Tests (`ContainerTest`) are the safety net.

### Week 1 Practice Quiz (15 questions)

**Part A — Multiple choice**

**Q1.** `Container::singleton(A::class, ...)` is called, then `get(A::class)` twice. What happens?
a) Two distinct objects b) The same object both times c) A `ContainerException` d) Depends on `bind()`

**Q2.** Why does `Container::get()` use `try { … } finally { unset($this->resolving[$id]); }`?
a) To free memory b) So a failed resolution doesn't leave a stale "resolving" flag that causes false circular-dependency errors later c) To make the container thread-safe d) To cache the instance

**Q3.** `RiskTier::fromProbability(0.50)` returns:
a) MODERATE b) HIGH c) CRITICAL d) LOW

**Q4.** A client POSTs a body that is not parseable JSON. The correct status is:
a) 400 b) 415 c) 422 d) 500

**Q5.** Python crashes inside the inference subprocess. The user should see:
a) 500 b) 502 c) 503 d) 422

**Q6.** PostgreSQL is down. Status?
a) 502 b) 500 c) 503 d) 404

**Q7.** `.env` has `API_AUTH_KEY=` (empty). A client sends `POST /api/predict` with no key. Result?
a) 401 b) 403 c) Request proceeds (auth disabled) d) 415

**Q8.** Why `hash_equals()` rather than `===` for the API key?
a) It is faster b) It compares in constant time, preventing timing attacks c) It handles Unicode d) It is required by PHP 8.2

**Q9.** Which normal-form violation does `icd10_catalog` prevent?
a) 1NF repeating groups b) 2NF partial dependency c) 3NF transitive dependency (code → category → description) d) BCNF only

**Q10.** `DENSE_RANK() OVER (ORDER BY rate DESC)` with rates 12%, 12%, 9%. Ranks are:
a) 1, 2, 3 b) 1, 1, 2 c) 1, 1, 3 d) 1, 2, 2

**Part B — Short answer**

**Q11.** In the `LEAD()` query, what does `PARTITION BY patient_id ORDER BY admit_date, admission_id` do, and why is `admission_id` in the ORDER BY?

**Q12.** A patient's last-ever admission is 10 days before today. How does the query classify it, and why is that a problem?

**Q13.** Why is `idx_admissions_patient_timeline` ordered `(patient_id, admit_date, discharge_date)`?

**Q14.** The `prediction_audit_logs` FK to `admissions` is `ON DELETE CASCADE`. Name the conflict with the "immutable audit ledger" claim.

**Q15.** (Design) Give two reasons the controller depends on `InferenceEngineInterface` rather than `PythonCliInferenceEngine`.

### Week 1 Answers & Explanations

| Q | Answer | Explanation |
|---|--------|-------------|
| 1 | **b** | `singleton` stores the built object in `$instances` after first resolution; subsequent `get()` hits the `array_key_exists` fast path. `bind` would build a new one each time. |
| 2 | **b** | `$resolving` is how circular dependencies are detected. If a constructor throws and the flag isn't cleared, the *next* legitimate `get()` of that id would falsely report a cycle. `finally` guarantees cleanup on success and failure. |
| 3 | **b** | The `match(true)` checks `>= 0.75` first, then `>= 0.50` → HIGH. Boundaries are inclusive on the lower edge: 0.50→HIGH, 0.75→CRITICAL, 0.25→MODERATE. Always test boundaries. |
| 4 | **a** | Malformed syntax is a client error at the transport level (400). 422 is for *well-formed* JSON that fails clinical rules. 415 is wrong Content-Type. |
| 5 | **b** | 502 Bad Gateway: our app is a gateway to an upstream (the ML engine) that failed. Mapped from `MlEngineException`. |
| 6 | **c** | 503 Service Unavailable: a dependency we need is down and may recover. 500 would hide that this is an infrastructure outage, not a bug. |
| 7 | **c** | The middleware only enforces when `trim(config) !== ''`. This is a deliberate dev convenience and a production hazard — the key point of the lesson. |
| 8 | **b** | `===` short-circuits at the first differing byte; response time leaks how many leading characters matched. `hash_equals` takes time independent of content. |
| 9 | **c** | `icd10_code → category_code → category_description` is a transitive dependency. Storing category data on each admission would repeat it and invite update anomalies. |
| 10 | **b** | `DENSE_RANK` gives ties the same rank and leaves **no gaps**: 1,1,2. (`RANK` would give 1,1,3.) |
| 11 | — | It restarts the window for each patient and orders their stays chronologically so `LEAD(admit_date)` is that patient's *next* admission. `admission_id` is a deterministic tie-breaker for two admissions on the same date; without it the result is non-deterministic. |
| 12 | — | `next_admit_date` is NULL → the CASE yields 0 → "not readmitted". But the 30-day window hasn't closed (right-censoring), so the true outcome is *unknown*. Rates for recent periods are biased low; mitigate by excluding discharges within 30 days of the data cut-off. |
| 13 | — | Matches `PARTITION BY patient_id ORDER BY admit_date`, so PostgreSQL can read rows already in window order and skip a sort. Equality-partition column first, then ordering columns. |
| 14 | — | Deleting an admission silently deletes its audit rows — the ledger is not append-only at the database level. Use `ON DELETE RESTRICT`, revoke `DELETE/UPDATE` from the app role, or add a trigger. |
| 15 | — | (1) Swappable drivers (`cli` vs `fastapi`) with no controller change (Open/Closed, Dependency Inversion). (2) Testability — tests inject a fake engine, so no Python/models are needed. |

---

# WEEK 2 — The Machine-Learning Engine & Integration

### Learning objectives
Learners can: (1) explain why PCA is used on continuous features and TruncatedSVD on sparse multi-hot ICD-10; (2) read the evaluation report critically; (3) explain soft-voting and per-patient perturbation explainability; (4) describe the STDOUT/STDERR IPC protocol and its failure modes; (5) choose between the CLI and FastAPI drivers.

### Session plan

| # | Topic | Concepts | Lab |
|---|-------|----------|-----|
| 1 | Data & features | `generate_data.py` synthetic 3NF extracts, denormalized training cohort (29,000 rows), `ClinicalFeatureTransformer` | Inspect class balance (38.75 % positive); engineer one new feature |
| 2 | Dimensionality reduction | Standardize → PCA(4) on acuity/utilization; TruncatedSVD(6) on multi-hot ICD-10 (no centering → works on sparse); explained variance | Re-run with PCA 3/5; plot variance; refit-on-train-only discipline |
| 3 | Ensemble & metrics | XGB/LGBM/CatBoost, weights 0.35/0.35/0.30, stratified split, 3-fold CV, ROC-AUC, PR-AUC, Brier, F1, confusion matrix, threshold effects | Compute precision/recall by hand from the confusion matrix; sweep thresholds |
| 4 | Explainability & calibration | Cohort-baseline perturbation (`_explain_single_record`), why it is *local* and *approximate*, tier thresholds 0.25/0.50/0.75 | Compare drivers for two patients; discuss why drivers ≠ causation |
| 5 | Integration | `cli_bridge.py` protocol (one JSON object on STDOUT, everything else STDERR), `ProcOpenProcessRunner` with `stream_select()` + timeout, `PythonCliInferenceEngine`, FastAPI sidecar, `ML_DRIVER` | Break the protocol with a stray `print()`; observe the failure; fix it |

### Reference numbers from `data/model_evaluation.json` (use in class)
- Ensemble validation: ROC-AUC **0.733**, PR-AUC **0.650**, Brier **0.198**, accuracy 0.697, precision 0.658, recall **0.455**, F1 0.538.
- Confusion matrix @0.50: TN 3019, FP 533, FN 1225, TP 1023 (5,800 validation rows).
- 3-fold CV ROC-AUC 0.7324 ± 0.0062 → stable, not a lucky split.
- PCA 4 comps = 86.3 % cumulative variance; SVD 6 comps = 38.6 % (expected for sparse, near-independent comorbidity flags — not a bug).

### Instructor talking points
- **The model is moderate, and that is an honest result** (AUC ≈ 0.73 is typical for real readmission models). Teach learners to *say so* in the UI and docs.
- **Recall 45 % at a 0.50 threshold** means more than half of true readmissions are missed. In care management, threshold selection is a *capacity and cost* decision, not a default. Tiers at 0.25/0.50/0.75 are a policy, not a statistical fact.
- **Synthetic data.** Metrics describe the generator's signal, not real patients. Never claim clinical validity.
- **Leakage hunting.** Anything computed from information not available at discharge (post-discharge visits, the actual label) must never enter features. Transformers are fit on training data only, then reused at inference (bundle in `.joblib`).
- **Joblib/pickle is code execution.** Only load bundles you produced; treat `data/` write access as code-deploy access.
- **IPC discipline.** One stray `print()` to STDOUT corrupts the JSON contract; hence redirecting library noise to STDERR and the `PythonCliInferenceEngineTest` for non-zero exits.
- **CLI vs FastAPI.** CLI pays model-load cost per request (simple, isolated, slow); FastAPI keeps the bundle in memory (fast, but one more service to monitor and secure).

### Week 2 Practice Quiz (15 questions)

**Part A — Multiple choice**

**Q1.** Why TruncatedSVD for the ICD-10 matrix instead of PCA?
a) SVD is more accurate b) It operates directly on sparse matrices without mean-centering (which would make them dense) c) PCA can't handle binary data d) SVD is faster to import

**Q2.** From the confusion matrix (TP 1023, FP 533, FN 1225, TN 3019), recall is:
a) 0.658 b) 0.455 c) 0.697 d) 0.733

**Q3.** The same matrix gives precision of approximately:
a) 0.455 b) 0.658 c) 0.85 d) 0.38

**Q4.** Prevalence is 0.3875. A model that always predicts 0.3875 has Brier score ≈ p(1−p) = 0.237. The ensemble's Brier is 0.198. This means:
a) The model is worse than baseline b) The model is better calibrated/more informative than the constant baseline c) Brier can't be compared d) Calibration is perfect

**Q5.** Why report PR-AUC alongside ROC-AUC?
a) It's required by CMS b) With imbalanced positives, PR-AUC is more sensitive to performance on the positive class c) It is always larger d) ROC-AUC is deprecated

**Q6.** Fold ROC-AUCs are 0.7337, 0.7393, 0.7243. The best interpretation:
a) Overfitting b) Stable generalization (low variance across folds) c) Data leakage d) Underfitting

**Q7.** In soft voting, the ensemble probability is:
a) Majority class vote b) Weighted average of the base models' predicted probabilities c) The max of the three d) The XGBoost output only

**Q8.** Python's `print("loading model…")` is added to `cli_bridge.py`'s normal path (to STDOUT). Result?
a) Nothing b) PHP receives non-JSON output and the call fails with a 502 c) Logs go to a file d) The model reloads

**Q9.** Where should the PCA scaler/components be fit?
a) On the full dataset before splitting b) On training data only, then applied to validation/inference c) Separately at inference time d) On validation data

**Q10.** Perturbation explainability here replaces a patient's feature with a cohort baseline and measures the probability change. It tells you:
a) The cause of readmission b) How much *this model's* score for *this patient* depends on that feature c) Global feature importance d) Statistical significance

**Part B — Short answer**

**Q11.** Recall is 0.455 at threshold 0.50. Name two operational options and their trade-offs.

**Q12.** Why can `ProcOpenProcessRunner` deadlock if it reads STDOUT fully and *then* reads STDERR? How does `stream_select()` solve it?

**Q13.** List three scenarios where switching from `ML_DRIVER=cli` to `fastapi` is justified, and one new risk it introduces.

**Q14.** The SVD cumulative variance is only 38.6 %. Is that a defect? Defend your answer.

**Q15.** (Governance) A hospital asks, "Can we use these scores for care decisions?" Give a responsible answer in 3 bullets.

### Week 2 Answers & Explanations

| Q | Answer | Explanation |
|---|--------|-------------|
| 1 | **b** | PCA centers data, destroying sparsity. TruncatedSVD skips centering, so multi-hot matrices stay sparse. (PCA *can* run on binary data; it's just inefficient and conceptually mismatched.) |
| 2 | **b** | Recall = TP/(TP+FN) = 1023/2248 = 0.455. |
| 3 | **b** | Precision = TP/(TP+FP) = 1023/1556 = 0.657. Of those flagged, ~66 % truly readmit. |
| 4 | **b** | Lower Brier = better probabilistic accuracy. 0.198 < 0.237 shows real signal. It does not prove calibration is perfect (that needs a reliability curve). |
| 5 | **b** | ROC-AUC includes the true-negative-rich region and can look flattering under imbalance; PR-AUC focuses on precision/recall for the positive class. (Here prevalence is 39 %, only moderately imbalanced — mention both anyway.) |
| 6 | **b** | Std ≈ 0.006 → the estimate is stable across splits. It doesn't rule out leakage, which would inflate *all* folds equally. |
| 7 | **b** | `0.35·p_xgb + 0.35·p_lgb + 0.30·p_cat`. Averaging probabilities reduces variance of individual learners and yields a usable probability (hard voting would not). |
| 8 | **b** | Protocol: exactly one JSON object on STDOUT. Extra text → JSON parse fails → `MlEngineException` → mapped to 502. All diagnostics belong on STDERR. |
| 9 | **b** | Fit-on-all leaks validation distribution information into training. The fitted transformer is saved in the bundle so inference reuses identical parameters. |
| 10 | **b** | It is a *local, model-conditional* sensitivity measure. It is not causal and depends on the chosen baseline and on feature correlations. |
| 11 | — | (a) Lower the threshold (e.g. 0.30): recall rises, precision falls → more false alarms and care-team workload. (b) Use tiers with capacity-based cut-offs (e.g. top 10 % get TCM) → predictable workload, but requires re-calibrating as case-mix changes. (Also: improve the model/features; evaluate cost-weighted metrics.) |
| 12 | — | Pipes have finite buffers. If the child fills STDERR while the parent blocks reading STDOUT, both wait forever. `stream_select()` multiplexes both pipes, reading whichever is ready, and enforces a timeout. |
| 13 | — | High request volume / latency SLAs; many workers (avoid repeated model load); batch scoring; shared model across hosts. New risk: another network service — needs auth/network isolation, health checks, and version consistency between PHP and sidecar (`ML_FASTAPI_URL`). |
| 14 | — | No. Multi-hot comorbidity flags are weakly correlated, so no small number of components captures most variance; 6 comps still compress ~N indicator columns to 6 latent features. Judge SVD by downstream validation AUC, not variance alone. |
| 15 | — | • Scores are decision *support*, never a diagnosis; clinician judgment prevails. • Trained on synthetic data — require local validation on real, governed data (discrimination, calibration, subgroup fairness) before any use. • Keep the audit ledger, model_version, and monitor drift; document intended use. |

---

# WEEK 3 — Delivery, Verification & Operations

### Learning objectives
Learners can: (1) read and extend the dashboard and its Plotly charts safely (XSS); (2) explain external benchmark ingestion and why it is isolated; (3) write fast, network-free tests using fakes; (4) read the CI pipeline and the Docker topology; (5) deploy and operate the system with metrics and health checks.

### Session plan

| # | Topic | Concepts | Lab |
|---|-------|----------|-----|
| 1 | Interface | `ViewRenderer` + escaping helper, `views/dashboard.php`, `dashboard.js` (CSV/JSON parser, 250-row batch cap, Plotly), `help.php` generated from `RiskTier` (single source of truth) | Add a chart; confirm every dynamic value is escaped or sent as JSON |
| 2 | External benchmarks | `CurlHttpClient` (HTTPS-only, host allowlist, TLS verify), `CmsHrrpImporter` / `CdcPlacesImporter`, CLI-only sync, transactional replace, discharge-weighted aggregation, staleness status | Run a sync against the fakes; trace a refusal of `http://` |
| 3 | Testing strategy | Zero-dependency `run_tests.php`, `AssertsTrait`, `FakeExternalSupport`, Pytest for ML/IPC, test pyramid, what *not* to mock | Add a test for a new `RiskTier` boundary and one importer edge case (suppressed values) |
| 4 | Ops & CI/CD | `ci.yml` stages, `Dockerfile`, `docker-compose.yml` (postgres healthcheck, php-fpm, nginx, optional `fastapi` profile), `/api/health`, `/api/metrics` (Prometheus), `ReleasePackager`, `app:archive` | Bring up the stack; scrape `/api/metrics`; kill Postgres and watch 503 |
| 5 | Capstone | Plan → implement → test → document | Feature options below; 10-min demo each |

### Instructor talking points
- **Benchmarks are context, never training data.** They live in `external_*` tables, separate from the five clinical tables, and don't alter internal KPI definitions. Mixing aggregate public data into patient-level features would break the ecological-fallacy boundary.
- **Network only in CLI sync.** The web process never calls out; this limits SSRF/availability risks and keeps request latency predictable.
- **Fakes over mocks of internals.** `FakeExternalSupport` replaces the *edges* (HTTP, repository) so importer logic is tested for real.
- **Housekeeping discoveries to review as a class:** a stray `ml/%SystemDrive%/ProgramData/...` directory (Windows path-expansion accident; should be deleted and git-ignored); `Dockerfile` uses PHP 8.3 while `composer.json` requires `^8.2` (fine, but state the supported matrix); `.pgdata/` and `.env` must be ignored/never shipped; CI does not run a DB-backed integration test — the SQL in `PostgresClinicalRepository` is only covered by hand. Ask: *what would you add?*
- **Docker Compose default password** (`change_me_in_production`) — discuss why defaults like this are dangerous and how to force failure instead.

### Capstone feature options (pick one)
1. **Threshold policy:** make tier cut-offs configurable (`config/ml.php`) with validation and tests; expose in `/api/model`.
2. **Censoring fix:** exclude discharges <30 days from the cut-off in the cohort query; add a unit/SQL test.
3. **Fail-closed auth:** refuse to start in `APP_ENV=production` when `API_AUTH_KEY` is empty.
4. **Calibration panel:** add a reliability curve to the Model Governance tab from validation predictions.
5. **Integration test:** CI job with a Postgres service container exercising `PostgresClinicalRepository`.

Grading rubric (100 pts): correctness 30 · tests 25 · security/error handling 20 · clarity & docs 15 · demo 10.

### Week 3 Practice Quiz (15 questions)

**Part A — Multiple choice**

**Q1.** `CurlHttpClient` is asked to fetch `http://data.cms.gov/…`. Expected behavior?
a) Fetch it b) Refuse — HTTPS only (and host must be allowlisted) c) Upgrade silently d) Fetch with TLS verification off

**Q2.** Why is the external sync a CLI command and not a web endpoint?
a) CLI is faster b) Keeps outbound network calls out of the request path (latency, SSRF surface, no public trigger) c) PHP-FPM can't use cURL d) Cron requires it

**Q3.** National benchmarks are aggregated "discharge-weighted". Why not a simple mean of hospital rates?
a) Simple means are illegal b) A 20-discharge hospital would otherwise count the same as a 2,000-discharge hospital c) Weighted means are faster d) CMS requires medians

**Q4.** CMS suppresses small counts (NULL discharges with a footnote). The importer should:
a) Convert NULL to 0 b) Store NULL and exclude it from weighted sums c) Drop the dataset d) Guess from neighbors

**Q5.** Why does `help.php` generate tier descriptions from the `RiskTier` enum?
a) Less HTML b) A single source of truth — docs can't drift from thresholds in code c) Enums can't be hard-coded d) Faster rendering

**Q6.** A patient name from a CSV upload is rendered into the dashboard. The safe approach:
a) `strip_tags` once at upload b) Escape for the output context (HTML-escape in views; `textContent` or JSON in JS) at the point of output c) Trust the DTO d) Rely on CSP only

**Q7.** In the test pyramid for this repo, which belongs at the *base* (most numerous)?
a) Browser E2E b) Fast unit tests with fakes (DTO validation, importers, container) c) Manual QA d) Load tests

**Q8.** `/api/health` is best used by:
a) Users b) Orchestrators/load balancers to decide readiness/liveness c) The ML model d) The audit ledger

**Q9.** In `docker-compose.yml`, `php-fpm` has `depends_on: postgres: condition: service_healthy`. This guarantees:
a) Postgres is *accepting connections* before php-fpm starts b) Postgres never fails later c) The schema is migrated d) Data is seeded

**Q10.** The CI file runs `php -l`, PHP tests, Pytest and `docker compose config -q`. What failure class does it NOT catch?
a) PHP syntax errors b) Python regression c) Broken SQL in `PostgresClinicalRepository` against a real database d) Invalid compose YAML

**Part B — Short answer**

**Q11.** `docker-compose.yml` defaults `DB_PASSWORD` to `change_me_in_production`. Explain the risk and a safer pattern.

**Q12.** Why mount `ml_artifacts` as a named volume shared by `php-fpm` and `ml-fastapi`? What breaks if only one has the retrained bundle?

**Q13.** Describe three metrics you'd alert on from `/api/metrics` for this system.

**Q14.** A learner commits `.env` and `.pgdata/` to a repository. List the consequences and the remediation steps.

**Q15.** (Synthesis) Trace a single-encounter score from browser click to audit row, naming each layer and the failure status it could return.

### Week 3 Answers & Explanations

| Q | Answer | Explanation |
|---|--------|-------------|
| 1 | **b** | Policy is enforced in the client itself: scheme must be HTTPS, host in the allowlist (`config/external.php`), TLS verified. Failing closed also makes `ExternalDataPolicyTest` meaningful. |
| 2 | **b** | A web endpoint that triggers outbound requests is an SSRF/abuse and availability risk; request latency would depend on a third party. Cron/CLI is controlled, loggable and safe to retry. |
| 3 | **b** | Weighted by discharges, the national figure reflects patient experience, not hospital count. Unweighted means let tiny hospitals dominate. |
| 4 | **b** | NULL means "suppressed/unknown", which is not zero. Treating it as 0 biases rates down. Exclude from both numerator and denominator and surface completeness. |
| 5 | **b** | Duplicated thresholds in prose rot. Generating from code keeps clinician-facing help correct when `fromProbability` changes. |
| 6 | **b** | Escape at output, for the context. Sanitizing at input corrupts data and misses other contexts; CSP is defense-in-depth, not the primary control. |
| 7 | **b** | Many fast, deterministic tests at the base; fewer integration tests; very few E2E. The repo's no-network fakes embody this. |
| 8 | **b** | Readiness/liveness probes. It should check dependencies (DB, model bundle) and return 503 when not ready. |
| 9 | **a** | Only start-order on the healthcheck (`pg_isready`). It says nothing about later failures (hence 503 handling), nor schema/seed (schema is loaded by the init script on first volume creation only). |
| 10 | **c** | No job runs the repository SQL against Postgres. Recommended capstone: a Postgres service container + integration test. |
| 11 | — | Default credentials get shipped unchanged and are guessable; anyone reaching the DB port owns patient data. Fix: use `${DB_PASSWORD:?DB_PASSWORD is required}` so compose fails if unset; use secrets/vault; don't publish the DB port; rotate. |
| 12 | — | `train` writes `clinical_ensemble_bundle.joblib` and `model_evaluation.json` into `data/`; both services must read the same artifact. If only one is updated, PHP (CLI) and FastAPI return different probabilities for the same patient while the audit log's `model_version` is inconsistent. |
| 13 | — | Examples: (1) 5xx/502/503 error rate; (2) inference latency p95 and timeouts; (3) prediction volume and the share of CRITICAL/HIGH tiers (drift signal); also last benchmark sync age (`EXTERNAL_STALE_AFTER_DAYS`). |
| 14 | — | `.env` leaks DB/API secrets; `.pgdata/` leaks raw database files (all data, even if synthetic here). Remediate: rotate all secrets immediately, purge from history (`git filter-repo`/BFG), force-push and invalidate clones, add to `.gitignore`, add secret scanning pre-commit/CI. Deleting in a new commit is **not** enough. |
| 15 | — | Browser (`dashboard.js`) → nginx → `public/index.php` → `ApiSecurityMiddleware` (415/401) → `Router` → `PredictionController` → `PredictionRequestDTO` (400 bad JSON / 422 validation) → `ClinicalPredictionService` enriches history from `PostgresClinicalRepository` (503 DB down; 404 entity) → `InferenceEngineInterface` → Python bridge/FastAPI (502) → `RiskTier` mapping → repository writes `prediction_audit_logs` (JSONB drivers) → `PredictionResponseDTO` JSON with `X-Request-Id` → Plotly render. |

---

## Appendix A — Cumulative Final Review (optional, 10 questions, 30 min)

1. Draw the container diagram and mark every trust boundary.
2. Which two statuses would an ML outage and a DB outage produce, and why do they differ?
3. Given FN = 1225, argue for or against lowering the threshold to 0.35.
4. Rewrite the readmission-flag query to eliminate right-censoring bias.
5. Explain why PCA is fit on training data only, and where the fitted object lives at inference.
6. Why is an empty `API_AUTH_KEY` dangerous in production, and how would you make it fail closed?
7. What does a perturbation-based driver *not* tell you?
8. Why are external benchmarks separate from the clinical tables?
9. Which CI gap would you close first, and why?
10. List three things you must do before this system could touch real PHI (HIPAA: access control, encryption at rest/in transit, audit, BAAs, minimum necessary, validation).

## Appendix B — Instructor Notes
- Keep every lab on a clean branch; run all three suites before each session.
- Calibrate difficulty: Week 1 rewards precision, Week 2 rewards skepticism, Week 3 rewards discipline.
- Pass mark: 70 % on each quiz; learners below it redo the lab for that topic before advancing.
- Never use real patient data in class; the synthetic generator (`ml/generate_data.py`) is the only source.
