# Project Summary: DHHS Clinical Prediction System

## Executive Overview
The **DHHS Clinical Prediction System** is an enterprise clinical decision-support and population health analytics platform engineered to predict **30-day hospital readmission risk** and analyze inpatient cohort outcomes. Built on a **pure Object-Oriented PHP 8.2+** application core paired with an isolated **Python Machine Learning computational engine** and a **Third Normal Form (3NF) PostgreSQL** warehouse, the system delivers real-time patient risk stratification, local feature attribution explainability, and interactive executive reporting without external PHP framework lock-in.

---

## Core Architectural Pillars

### 1. Authoritative Pure OOP PHP 8.2+ Application Layer
- **Zero-Framework Enterprise Kernel:** Implements a custom PSR-4 autoloader, a Reflection-powered Dependency Injection container, immutable configuration repositories, and a regex front-controller router.
- **Domain-Driven Clinical Validation:** Enforces strict clinical domain rules via immutable Data Transfer Objects (`PredictionRequestDTO`, `PredictionResponseDTO`, `BatchPredictionSummaryDTO`) and backed enums (`RiskTier`), automatically enriching incoming encounters with longitudinal patient admission history from PostgreSQL before inference.
- **Hardened Error & Security Boundary:** Maps malformed JSON (`400`), clinical validation failures (`422`), missing entities (`404`), ML engine failures (`502`), and database outages (`503`) into structured, correlation-ID-tagged responses (`X-Request-Id`), backed by constant-time API key authentication (`ApiSecurityMiddleware`).

### 2. Third Normal Form (3NF) Relational Data Architecture
- **Elimination of Data Redundancy:** Normalizes clinical records across four core tables—`patients`, `icd10_catalog`, `admissions`, and `admission_diagnoses`—plus a fifth append-only `prediction_audit_logs` table, ensuring ICD-10 category metadata is stored once and linked cleanly via composite keys.
- **SQL Window-Function Cohort Analytics:** Computes rolling 30-day readmission rates, discharge volumes, and cohort risk rankings across primary diagnosis categories directly inside PostgreSQL using `LEAD() OVER (PARTITION BY patient_id ORDER BY admit_date)` and `DENSE_RANK()` Common Table Expressions.
- **Public Reference Benchmarks:** Optionally loads aggregate, de-identified **CMS Hospital Readmissions Reduction Program** and **CDC PLACES** data into three separate `external_*` tables (separate from the five clinical tables) via a CLI-only sync. The dashboard compares internal 30-day readmission rates with national, discharge-weighted benchmarks for heart failure, AMI, COPD and pneumonia, and shows CDC community chronic-disease prevalence. These data are context only: never training data, and they do not alter internal KPI definitions.
- **Immutable Audit Ledger:** Logs every real-time and batch prediction in `prediction_audit_logs` alongside individual base-model probabilities and `JSONB`-indexed clinical risk drivers.

### 3. Hybrid Dimensionality Reduction & Gradient Boosting Engine
- **Two-Stage Dimensionality Reduction:** Applies standardized **Principal Component Analysis (PCA)** to continuous clinical acuity and utilization metrics alongside **Truncated Singular Value Decomposition (TruncatedSVD)** on sparse multi-hot ICD-10 comorbidity matrices to capture latent clinical patterns.
- **Soft-Voting Ensemble Classifier:** Combines **XGBoost**, **LightGBM**, and **CatBoost** classifiers evaluated via stratified train/validation splits and 3-fold cross-validation (`ROC-AUC`, `PR-AUC`, `Brier Score`, `F1`).
- **Clinical Explainability:** Performs cohort-baseline perturbation analysis during inference to surface the top patient-specific clinical factors driving each readmission probability upward or downward.
- **Swappable Execution Drivers:** Supports both a multiplexed `stream_select()` `proc_open()` CLI bridge (`ML_DRIVER=cli`) and a persistent FastAPI inference sidecar (`ML_DRIVER=fastapi`) behind a single `InferenceEngineInterface`.

### 4. Interactive Clinical & Stakeholder Web Interface
- **Multi-Tab Bootstrap 5 & Plotly.js Workspace:** Provides clinicians and administrators with:
  - **Real-Time & Bulk Risk Scoring:** Single-encounter intake forms plus drag-and-drop CSV/JSON batch upload (up to 250 discharges per run) paired with interactive Plotly probability breakdowns and care-protocol recommendations.
  - **Cohort & Trend Analytics:** Interactive Plotly bar, donut, and dual-axis time-series visualizations driven by 3NF PostgreSQL window queries.
  - **Model Governance & Audit Reporting:** Live inspection of PCA/SVD explained variance, ensemble vs. base classifier metrics, patient-level audit history lookup, Prometheus `/api/metrics` telemetry, and one-click CSV audit report exports.