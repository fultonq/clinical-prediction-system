# DHHS Clinical Prediction System

An enterprise, framework-free **Pure Object-Oriented PHP 8.2+** clinical analytics and 30-day hospital readmission risk prediction platform powered by a **Python Machine Learning Computational Engine** (`PCA`, `TruncatedSVD`, `XGBoost`, `LightGBM`, `CatBoost`) and backed by a **Third Normal Form (3NF) PostgreSQL 16** database.

---

## Architecture Overview

The system enforces a strict separation of concerns between business orchestration and numerical computation:

1. **Authoritative PHP 8.2+ Application Layer (`src/`, `bootstrap/`, `public/`):**
   - Custom PSR-4 autoloader, Reflection-based Dependency Injection container, parameterized regex router, and centralized HTTP exception boundary—built with **zero third-party PHP frameworks**.
   - Validates and normalizes clinical payloads (`PredictionRequestDTO`), enriches encounters with longitudinal patient admission counts from PostgreSQL, persists normalized 3NF records (`patients`, `admissions`, `icd10_catalog`, `admission_diagnoses`), stratifies risk tiers (`LOW`, `MODERATE`, `HIGH`, `CRITICAL`), and records immutable audit trails (`prediction_audit_logs`).
2. **Swappable Python ML Engine (`ml/`):**
   - **Data Synthesis (`ml/generate_data.py`):** Generates realistic 3NF clinical cohorts with correlated Charlson Comorbidity Indices, multi-code ICD-10 profiles, and non-linear 30-day readmission outcomes.
   - **Feature Engineering & Ensemble (`ml/machine_learning.py`):** Combines clinical acuity/utilization ratios, standardized `PCA` on continuous variables, `TruncatedSVD` on multi-hot ICD-10 matrices, and a weighted soft-voting ensemble of **XGBoost (35%)**, **LightGBM (35%)**, and **CatBoost (30%)** with local baseline perturbation explainability.
   - **Dual Execution Drivers:** Defaults to a deadlock-safe multiplexed `proc_open()` CLI bridge (`ML_DRIVER=cli`) for zero-infrastructure development and switches seamlessly via configuration to a persistent FastAPI sidecar (`ML_DRIVER=fastapi`) for high-throughput production inference.
3. **Interactive Stakeholder Frontend (`views/dashboard.php`, `public/assets/`):**
   - Responsive **Bootstrap 5** & **Plotly.js** interface supporting real-time single-encounter risk scoring, drag-and-drop CSV/JSON bulk discharge scoring (up to 250 encounters/batch), 3NF SQL window-function cohort analytics, model validation metrics, and downloadable CSV audit reports. An in-app **Help & Guide** tab (also reachable from the top-bar **Help** button) explains every panel, metric, risk tier and the bulk-upload format.

---

## System Requirements

- **PHP:** `>= 8.2` with extensions `pdo`, `pdo_pgsql`, `json` (required), plus `curl` (FastAPI driver) and `zip` (`app:archive`)
- **Python:** `>= 3.10` with packages listed in `requirements.txt` (`pandas`, `numpy`, `scipy`, `scikit-learn`, `xgboost`, `lightgbm`, `catboost`, `joblib`, `fastapi`, `uvicorn`, `pytest`)
- **Database:** PostgreSQL `>= 15` (PostgreSQL 16 configured in `docker-compose.yml`)
- **Container Runtime (Optional):** Docker Engine & Docker Compose v2

---

## Quick Start (Docker Compose)

1. **Configure Environment Variables:**
   ```bash
   cp .env.example .env
   ```

2. **Build and Launch Services (PostgreSQL 16, PHP 8.3-FPM, Nginx):**
   ```bash
   docker compose up -d --build
   ```
   *(To also start the persistent FastAPI inference sidecar, set `ML_DRIVER=fastapi` in `.env` and run `docker compose --profile fastapi up -d --build`.)*

3. **Initialize 3NF Schema, Seed Historical Cohort & Train Ensemble Models:**
   ```bash
   docker compose exec php-fpm php bin/console.php db:migrate
   docker compose exec php-fpm php bin/console.php ml:generate 29000
   docker compose exec php-fpm php bin/console.php db:seed
   docker compose exec php-fpm php bin/console.php ml:train
   docker compose exec php-fpm php bin/console.php predict:e2e
   ```

4. **Access the Clinical Dashboard:**
   Open `http://127.0.0.1:8080` in your browser.

---

## Local Bare-Metal Setup

```bash
# 1. Create Python virtual environment & install ML dependencies
python3 -m venv .venv
.venv/bin/pip install --upgrade pip
.venv/bin/pip install -r requirements.txt

# 2. Configure environment
cp .env.example .env
# Update DB_HOST, DB_DATABASE, DB_USERNAME, DB_PASSWORD, and ML_PYTHON_BIN in .env

# 3. Apply 3NF schema, synthesize data, seed PostgreSQL, and train models
php bin/console.php db:migrate
php bin/console.php ml:generate 29000
php bin/console.php db:seed
php bin/console.php ml:train

# 4. Launch local PHP development server
php -S 127.0.0.1:8080 -t public
```

---

## CLI Management Commands (`bin/console.php`)

| Command | Description |
| :--- | :--- |
| `php bin/console.php config:check` | Prints the resolved configuration (review before sharing: contains DB credentials). |
| `php bin/console.php db:ping` | Verifies PostgreSQL connectivity. |
| `php bin/console.php db:migrate` | Applies `ml/schema.sql` idempotently to PostgreSQL. |
| `php bin/console.php db:seed` | Imports `data/*.csv` into 3NF tables and resets `BIGSERIAL` sequences. |
| `php bin/console.php ml:health` | Verifies Python binary, ML dependencies, and serialized `.joblib` model bundle. |
| `php bin/console.php ml:generate [rows]` | Synthesizes `rows` (default `29000`) 3NF clinical records into `data/`. |
| `php bin/console.php ml:train` | Trains PCA/SVD + XGBoost/LightGBM/CatBoost ensemble and writes `model_evaluation.json`. |
| `php bin/console.php ml:predict-sample` | Scores a built-in sample encounter through the active ML driver (no database). |
| `php bin/console.php predict:e2e` | Executes an end-to-end 3NF encounter insert, ML inference, and audit log roundtrip. |
| `php bin/console.php predict:batch <file.json>` | Scores a JSON batch of patient encounters from the CLI. |
| `php bin/console.php external:sync [hrrp\|places\|all]` | Downloads public CMS/CDC reference data into local tables (the only command that uses the network). Exits 1 if any source fails; existing data is kept. |
| `php bin/console.php external:status` | Shows last sync, source release date and freshness per dataset. Exits 1 if missing or stale. |
| `php bin/console.php app:archive [out.zip]` | Bundles the clean application source tree into a distributable `.zip` archive. |

---

## REST & Observability API Endpoints

| Method | Endpoint | Description |
| :--- | :--- | :--- |
| `GET` | `/` | Multi-tab Bootstrap 5 + Plotly.js stakeholder & clinician web interface. |
| `GET` | `/api/health` | Liveness/readiness check for PHP, PostgreSQL, and active ML driver. |
| `GET` | `/api/metrics` | Prometheus text-format telemetry (`dhhs_database_up`, `dhhs_predictions_total`, etc.). |
| `GET` | `/api/analytics/overview` | Full dashboard state (KPIs, window-function cohorts, trends, model evaluation). |
| `GET` | `/api/analytics/kpis` | Executive patient, admission, LOS, Charlson, and high-risk alert KPIs. |
| `GET` | `/api/analytics/cohorts` | 30-day readmission rates by primary ICD-10 category (recorded outcome, falling back to a `LEAD()` window on the next admission). |
| `GET` | `/api/analytics/model-evaluation` | Validation metrics (`ROC-AUC`, `PR-AUC`, `Brier`), PCA/SVD variance, and feature importance. |
| `GET` | `/api/analytics/predictions` | Most recent scored encounters from the audit ledger (JSON). |
| `GET` | `/api/reports/predictions.csv` | Streams a downloadable CSV audit export of recent scored encounters. |
| `POST` | `/api/predictions` | Validates, persists (3NF), scores, and logs a single patient encounter. |
| `POST` | `/api/predictions/batch` | Validates, persists (3NF), and scores up to 250 encounters in one batch pass. |
| `GET` | `/api/patients/{patientId}/predictions` | Retrieves longitudinal prediction audit history for a specific patient. |
| `GET` | `/api/benchmarks/readmissions` | Internal 30-day rates vs national CMS HRRP benchmarks for the mapped conditions (heart failure, AMI, COPD, pneumonia). |
| `GET` | `/api/benchmarks/population?state=XX` | CDC PLACES chronic-condition prevalence, national and optionally one state (population-weighted). |
| `GET` | `/api/benchmarks/status` | Freshness and provenance of each external dataset. |
| `POST` | `/api/pipeline/retrain` | Triggers synthetic cohort regeneration and ensemble model retraining. |

*Note: When `API_AUTH_KEY` is set in `.env`, all mutating `POST` endpoints require an `X-API-Key: <token>` or `Authorization: Bearer <token>` header.*

---

## Public HHS & CDC Reference Data

Two open, aggregate, de-identified datasets can be loaded for benchmarking and community context:

| Source | Dataset | Used for |
| :--- | :--- | :--- |
| CMS (HHS) | Hospital Readmissions Reduction Program (`9n3s-kdb3`) | National 30-day readmission rates for heart failure, AMI, COPD, pneumonia, CABG and hip/knee replacement |
| CDC | PLACES county data (`swc5-untb`) | Adult prevalence of diabetes, COPD, heart disease, stroke, hypertension, obesity, smoking, depression, asthma and uninsured rate |

```bash
php bin/console.php db:migrate          # creates the external_* tables
php bin/console.php external:sync       # network access happens only here
php bin/console.php external:status
```

Design rules:
- **Benchmarks only.** These datasets are never used for model training and never change the internal KPI definitions. They contain no patient-level data, so they cannot replace a real patient cohort.
- **No network from the web app.** The dashboard reads local tables and shows how to sync when they are empty.
- **Safe loading.** HTTPS only, exact-host allowlist (`data.cms.gov`, `data.cdc.gov`), TLS verification always on, and each sync replaces data in one transaction, so a failed or incomplete download leaves the previous copy intact. The HRRP row count is checked against the source total.
- **Correct aggregation.** National rates are weighted by discharges (HRRP) or adult population (PLACES); suppressed values (`N/A`, `Too Few to Report`) are stored as NULL, never zero.
- **Provenance.** Each sync records the dataset title, source release date and fetch time. Dataset IDs change with releases and are configurable (`CMS_HRRP_DATASET_ID`, `CDC_PLACES_DATASET_ID`).
- **Comparison scope.** HRRP reports Medicare fee-for-service patients over a multi-year window; the comparison is context, not validation.

## Dashboard & Admin Console

* **Clinical dashboard** (`/`): AdminLTE-inspired shell (collapsible sidebar, top bar, breadcrumbs). Executive Overview with KPI tiles,
  trend/age/diagnosis/tier charts and auto-generated key insights (rule-based; no external AI service); Cohort & KPIs (including
  **30/60/90-day readmission windows**, right-censoring aware); Risk Scoring; Audit Ledger; Model Evaluation; Help.
* **Notifications & alerts** (`GET /api/alerts`, bell + banners + toasts): derived live, never stored. Covers database/ML-runtime outages,
  missing/stale model, low model AUC, benchmark sync failures/staleness, high-risk encounters in the last 24 h, and a data-quality alert when
  recorded 30-day outcomes disagree with the admission timeline. Security/log alerts appear only in the admin feed (`/api/admin/alerts`).
* **Admin console** (`/admin`): system health, notification center, warehouse tables and sync status, model governance, methodology and
  data-lineage manifest (SHA-256 of every data/model artifact), system log viewer, redacted configuration, and a typed-confirmation retrain action.
  **Access policy (fail closed, applies to GET too):** with `API_AUTH_KEY` set, sign in with that key (HttpOnly, SameSite=Strict session cookie) or send
  `X-API-Key`/`Bearer`; with no key it opens only when `APP_ENV=local` **and** the request comes from loopback; otherwise it is disabled.
* Run locally with `php -S 127.0.0.1:8080 -t public` (do **not** pass `public/index.php` as a router script: static assets would be answered by the API).

## Data dictionary cohort

`python ml/generate_dictionary_cohort.py` creates 29,938 synthetic patients following the 24-variable data dictionary (see `docs/DATA_DICTIONARY.md`),
in raw and one-hot spreadsheet layouts under `data/dictionary_cohort/`. It is not yet wired into PostgreSQL or the deployed model.

## Automated Testing

```bash
# Run Pure PHP Unit & Service Orchestration Suite
php tests/run_tests.php

# Run Python ML Pipeline & CLI Bridge Protocol Suite
.venv/bin/pytest -v tests/test_ml_pipeline.py
```

---

## Repository Notes

- `.env` is git-ignored; always copy it from `.env.example` and set a strong `DB_PASSWORD` and `API_AUTH_KEY` outside local development.
- `storage/logs/` is created at runtime for JSON-lines logs.
- `_archive/` holds retired material (legacy `old-app/` code, an earlier `router/` experiment, and `cli-snippets.txt`). It is not autoloaded, tested, or deployed.
- Directory and class names are case-sensitive on Linux/Docker/CI (`src/Service`, `MlEngineException`); keep them exact.
