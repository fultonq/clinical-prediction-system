# DHHS Clinical Prediction System — Final Production Directory Structure

```text
clinical_prediction_system/
├── .env.example                                   # Environment configuration template (DB, ML driver, API key)
├── .gitignore                                     # Excludes .env, .idea/, .venv/, logs, model bundle
├── _archive/                                      # Retired material, not autoloaded/tested/deployed
│   ├── cli-snippets.txt                           # Early phase-by-phase manual verification commands
│   ├── old-app/                                   # Legacy pre-refactor PHP implementation
│   └── router/                                    # Superseded service/view drafts
├── .github/
│   └── workflows/
│       └── ci.yml                                 # GitHub Actions CI pipeline (PHP lint/tests, Pytest, Docker)
├── bin/
│   └── console.php                                # CLI entrypoint (db:migrate, db:seed, ml:*, predict:*, app:archive)
├── bootstrap/
│   ├── app.php                                    # DI container bindings, middleware, router & kernel bootstrap
│   └── autoload.php                               # Composer PSR-4 autoloader with pure-PHP fallback
├── composer.json                                  # PSR-4 namespace mapping & PHP 8.2+ extension constraints
├── config/
│   ├── app.php                                    # Application environment, timezone, logging & API key settings
│   ├── external.php                               # Public HHS/CDC dataset IDs, host allowlist, ICD-10 to HRRP mapping
│   ├── database.php                               # PostgreSQL 16 connection & schema configuration
│   └── ml.php                                     # Python CLI vs. FastAPI inference driver configuration
├── data/                                          # Runtime datasets & serialized ML artifacts (.gitignore tracked)
│   ├── admission_diagnoses.csv                    # Generated 3NF junction table extract
│   ├── admissions.csv                             # Generated 3NF hospital encounters extract
│   ├── clinical_ensemble_bundle.joblib            # Serialized PCA + TruncatedSVD + XGB/LGB/CatBoost bundle
│   ├── clinical_training_cohort.csv               # Denormalized 29,000-row feature matrix for model training
│   ├── model_evaluation.json                      # Cross-validated ROC-AUC, PR-AUC, Brier & variance report
│   └── patients.csv                               # Generated 3NF patient demographics extract
├── docker/
│   ├── nginx/
│   │   └── default.conf                           # Hardened Nginx reverse proxy & static asset cache rules
│   └── php/
│       └── php.ini                                # Production OPcache, memory & error-suppression settings
├── docker-compose.yml                             # Multi-container orchestration (PostgreSQL, PHP-FPM, Nginx, FastAPI)
├── Dockerfile                                     # Unified PHP 8.3-FPM + Python 3 ML virtual environment image
├── ml/
│   ├── cli_bridge.py                              # Strict JSON STDOUT / STDERR IPC bridge invoked by PHP
│   ├── fastapi_server.py                          # Optional persistent FastAPI inference sidecar
│   ├── generate_data.py                           # Synthetic 3NF clinical encounter & comorbidity generator
│   ├── machine_learning.py                        # PCA/SVD dimensionality reduction & gradient boosting ensemble
│   ├── queries.sql                                # Standalone CTE & LEAD()/DENSE_RANK() window analytics
│   ├── run_pipeline.sh                            # Reproducible Bash batch orchestration script
│   └── schema.sql                                 # Third Normal Form (3NF) PostgreSQL DDL & ICD-10 seed data
├── public/
│   ├── assets/
│   │   ├── css/
│   │   │   └── clinical.css                       # Custom clinical styling, risk badges & batch dropzone UI
│   │   └── js/
│   │       ├── benchmarks.js                      # National Benchmarks panel loader (calls local /api/benchmarks/*)
│   │       └── dashboard.js                       # Interactive Plotly.js charts, CSV/JSON parser & API client
│   └── index.php                                  # HTTP front controller entrypoint
├── project_summary_description.md                 # Executive project summary
├── readme_documentation.md                        # Setup, CLI, API & testing guide
├── requirements.txt                               # Python ML, FastAPI & Pytest software dependencies
├── src/
│   ├── Config/
│   │   ├── ConfigRepository.php                   # Immutable dot-notation configuration store
│   │   └── EnvLoader.php                          # Dependency-free .env file parser
│   ├── Container/
│   │   ├── Container.php                          # Reflection-based PSR-11-style DI container
│   │   └── ContainerException.php                 # Dependency resolution & circular reference exception
│   ├── Contracts/
│   │   ├── ClinicalRepositoryInterface.php        # 3NF persistence & cohort analytics contract
│   │   ├── ConfigInterface.php                    # Configuration accessor contract
│   │   ├── ContainerInterface.php                 # Service container contract
│   │   ├── DatabaseConnectionInterface.php        # PDO abstraction & transaction contract
│   │   ├── InferenceEngineInterface.php           # Swappable ML inference contract (CLI vs. FastAPI)
│   │   ├── LoggerInterface.php                    # Structured logging contract
│   │   ├── ExternalDataImporterInterface.php      # One importer per public dataset
│   │   ├── ExternalDataRepositoryInterface.php    # Benchmark storage, sync log & weighted aggregates
│   │   ├── HttpClientInterface.php                # JSON HTTP transport (faked in tests)
│   │   ├── PipelineOrchestratorInterface.php      # Synthetic generation & model retraining contract
│   │   └── ResponseInterface.php                  # Unified HTTP response contract (HTML, JSON, CSV)
│   ├── Database/
│   │   ├── DatabaseException.php                  # PostgreSQL driver & query exception
│   │   ├── PostgresClinicalSeeder.php             # Batched 3NF CSV importer with BIGSERIAL sequence reset
│   │   └── PostgresConnection.php                 # Lazy PDO PostgreSQL wrapper with native prepared statements
│   ├── Domain/
│   │   ├── DTO/
│   │   │   ├── BatchPredictionSummaryDTO.php      # Aggregated batch scoring summary value object
│   │   │   ├── PredictionRequestDTO.php           # Clinical payload sanitizer & domain validator
│   │   │   └── PredictionResponseDTO.php          # Structured ensemble probability & explainability DTO
│   │   ├── Entity/
│   │   │   ├── Admission.php                      # 3NF Hospital Admission entity
│   │   │   ├── Diagnosis.php                      # 3NF ICD-10 Diagnosis entity
│   │   │   ├── Patient.php                        # 3NF Patient master entity
│   │   │   └── PredictionRecord.php               # Immutable prediction audit record entity
│   │   ├── Enum/
│   │   │   └── RiskTier.php                       # Risk stratification enum (LOW, MODERATE, HIGH, CRITICAL)
│   │   └── Exception/
│   │       ├── ClinicalValidationException.php    # Field-level 422 clinical validation exception
│   │       └── EntityNotFoundException.php        # 404 domain entity exception
│   ├── External/
│   │   ├── Http/
│   │   │   └── CurlHttpClient.php                 # HTTPS-only, allowlisted, TLS-verified cURL client
│   │   ├── Importer/
│   │   │   ├── CdcPlacesImporter.php              # CDC PLACES county prevalence (latest year, crude)
│   │   │   └── CmsHrrpImporter.php                # CMS HRRP hospital readmission measures
│   │   ├── ExternalDataException.php
│   │   ├── ExternalDataSyncService.php            # Runs importers and writes the sync log
│   │   └── SyncResult.php
│   ├── Foundation/
│   │   ├── Application.php                        # HTTP kernel & centralized exception-to-HTTP mapper
│   │   ├── FileLogger.php                         # Thread-safe JSON-lines audit & error logger
│   │   └── ReleasePackager.php                    # Native ZipArchive (.zip) release bundler
│   ├── Http/
│   │   ├── Controller/
│   │   │   ├── AnalyticsController.php            # KPIs, window-function cohorts, model metrics & CSV export
│   │   │   ├── BenchmarkController.php            # /api/benchmarks/* read-only endpoints
│   │   │   ├── DashboardController.php            # Server-side rendered Bootstrap 5 + Plotly dashboard
│   │   │   ├── HealthController.php               # /api/health readiness & liveness probe
│   │   │   ├── MetricsController.php              # /api/metrics Prometheus exposition endpoint
│   │   │   └── PredictionController.php           # Single/batch inference, patient history & retrain APIs
│   │   ├── CsvResponse.php                        # Streaming CSV attachment HTTP response
│   │   ├── HtmlResponse.php                       # Security-hardened UTF-8 HTML HTTP response
│   │   ├── JsonResponse.php                       # Standard UTF-8 JSON HTTP response
│   │   ├── Middleware/
│   │   │   └── ApiSecurityMiddleware.php          # Constant-time X-API-Key auth, JSON guard & OWASP headers
│   │   ├── Request.php                            # Immutable HTTP request value object
│   │   └── Router.php                             # Parameterized regex front-controller router
│   ├── ML/
│   │   ├── Engine/
│   │   │   ├── FastApiInferenceEngine.php         # HTTP cURL adapter for persistent FastAPI inference
│   │   │   ├── PythonCliInferenceEngine.php       # Subprocess JSON IPC adapter for ml/cli_bridge.py
│   │   │   └── PythonPipelineOrchestrator.php     # Subprocess orchestrator for generate_data & training
│   │   ├── Exception/
│   │   │   └── MlEngineException.php              # Subprocess timeout, exit-code & transport exception
│   │   └── Process/
│   │       ├── ProcessExecutionResult.php         # Immutable subprocess STDOUT/STDERR/timing result
│   │       ├── ProcessRunnerInterface.php         # Testable subprocess execution contract
│   │       └── ProcOpenProcessRunner.php          # Multiplexed stream_select() proc_open() IPC runner
│   ├── Repository/
│   │   ├── PostgresClinicalRepository.php         # 3NF UPSERTs, LEAD() window queries & JSONB audit ledger
│   │   └── PostgresExternalDataRepository.php     # Transactional replace of HRRP/PLACES data, weighted benchmark queries
│   ├── Service/
│   │   ├── ClinicalAnalyticsService.php           # Cohort analytics, CSV builder & evaluation report loader
│   │   ├── ClinicalPredictionService.php          # End-to-end encounter scoring & persistence orchestrator
│   │   └── ExternalBenchmarkService.php           # Read-only internal-vs-national comparison & freshness status
│   └── View/
│       └── ViewRenderer.php                       # Isolated PHP view renderer with XSS escaping helper
├── storage/
│   └── logs/                                      # Application JSON-lines runtime logs
├── tests/
│   ├── run_tests.php                              # Zero-dependency PHP unit & service test runner
│   ├── test_ml_pipeline.py                        # Pytest suite for synthesis, PCA/SVD, ensemble & IPC bridge
│   └── Unit/
│       ├── AssertsTrait.php                       # Assertion helpers for the zero-dependency runner
│       ├── CdcPlacesImporterTest.php              # PLACES filtering, latest-year selection & safe-replace tests
│       ├── ClinicalPredictionServiceTest.php      # Service orchestration & risk stratification tests
│       ├── CmsHrrpImporterTest.php                # HRRP parsing, suppression, paging & completeness tests
│       ├── ContainerTest.php                      # Reflection DI autowiring & circular dependency tests
│       ├── ExternalDataPolicyTest.php             # HTTPS/allowlist refusal & sync-failure logging tests
│       ├── FakeExternalSupport.php                # Fake HTTP client & repository (no network in tests)
│       ├── PredictionRequestDtoTest.php           # Clinical input validation & ICD-10 normalization tests
│       └── PythonCliInferenceEngineTest.php       # Subprocess JSON parsing & non-zero exit error tests
└── views/
    ├── dashboard.php                              # Multi-tab responsive Bootstrap 5 + Plotly.js stakeholder UI
    └── partials/
        ├── benchmarks.php                         # National Benchmarks panel (reads local tables only)
        └── help.php                               # In-app Help & Guide tab (tiers generated from RiskTier enum)
```

## Additions: dashboard shell, admin console, alerts, dictionary cohort

```text
docs/DATA_DICTIONARY.md                      # 24-variable data dictionary + generation notes
labs/                                        # LAB_WEEK_1..3.md and helper scripts (teaching labs)
teaching_plan_3_weeks.md                     # 3-week teaching plan with quizzes
ml/generate_dictionary_cohort.py             # 29,938-patient synthetic cohort (raw + one-hot CSV)
data/dictionary_cohort/                      # generated cohort files
public/assets/css/adminlte-lite.css          # AdminLTE-inspired shell styles (no AdminLTE/jQuery runtime)
public/assets/js/{shell,notifications,overview,windows,admin}.js
src/Domain/Alert/Alert.php, src/Domain/Enum/AlertSeverity.php
src/Service/{SystemAlertService,AdminOverviewService,ReadmissionWindowService}.php
src/Http/Controller/{AlertController,AdminController}.php
src/Http/Middleware/AdminAccessGuard.php     # fail-closed admin access policy (GET included)
views/{admin,admin_login,admin_denied}.php, views/partials/{shell_start,shell_end}.php
tests/Unit/{ApplicationBoundaryTest,AlertAndAdminTest}.php, tests/test_dictionary_cohort.py
```
