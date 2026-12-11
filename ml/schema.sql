-- ============================================================================
-- DHHS Clinical Prediction System — Third Normal Form (3NF) PostgreSQL Schema
-- ============================================================================

BEGIN;

-- 1. Patients (De-identified demographic master table)
CREATE TABLE IF NOT EXISTS patients (
                                        patient_id      VARCHAR(64) PRIMARY KEY,
    birth_year      SMALLINT NOT NULL CHECK (birth_year BETWEEN 1900 AND 2026),
    gender          VARCHAR(16) NOT NULL CHECK (gender IN ('M', 'F', 'OTHER', 'UNKNOWN')),
    zip3_prefix     CHAR(3) NOT NULL DEFAULT '000',
    created_at      TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    updated_at      TIMESTAMPTZ NOT NULL DEFAULT NOW()
    );

-- 2. ICD-10 Reference Catalog (Eliminates transitive category dependencies)
CREATE TABLE IF NOT EXISTS icd10_catalog (
                                             icd10_code           VARCHAR(16) PRIMARY KEY,
    category_code        VARCHAR(16) NOT NULL,
    category_description VARCHAR(255) NOT NULL,
    clinical_description VARCHAR(255) NOT NULL
    );

-- 3. Hospital Admissions (Encounter fact table)
CREATE TABLE IF NOT EXISTS admissions (
                                          admission_id               BIGSERIAL PRIMARY KEY,
                                          external_encounter_id      VARCHAR(64) UNIQUE,
    patient_id                 VARCHAR(64) NOT NULL REFERENCES patients(patient_id) ON DELETE RESTRICT,
    admit_date                 DATE NOT NULL,
    discharge_date             DATE NOT NULL,
    length_of_stay_days        INTEGER NOT NULL CHECK (length_of_stay_days >= 0),
    admission_type             VARCHAR(32) NOT NULL DEFAULT 'EMERGENCY',
    discharge_disposition      VARCHAR(48) NOT NULL DEFAULT 'HOME',
    prior_admissions_12m       INTEGER NOT NULL DEFAULT 0 CHECK (prior_admissions_12m >= 0),
    emergency_visits_6m        INTEGER NOT NULL DEFAULT 0 CHECK (emergency_visits_6m >= 0),
    charlson_comorbidity_index NUMERIC(5, 2) NOT NULL DEFAULT 0.00 CHECK (charlson_comorbidity_index >= 0),
    readmitted_30d_actual      BOOLEAN NULL,
    created_at                 TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    CONSTRAINT chk_discharge_after_admit CHECK (discharge_date >= admit_date)
    );

-- Composite index optimized for PARTITION BY patient_id ORDER BY admit_date window functions
CREATE INDEX IF NOT EXISTS idx_admissions_patient_timeline
    ON admissions (patient_id, admit_date ASC, discharge_date ASC);

-- 4. Admission Diagnoses (3NF associative table linking admissions to ICD-10 catalog)
CREATE TABLE IF NOT EXISTS admission_diagnoses (
                                                   admission_id    BIGINT NOT NULL REFERENCES admissions(admission_id) ON DELETE CASCADE,
    icd10_code      VARCHAR(16) NOT NULL REFERENCES icd10_catalog(icd10_code) ON DELETE RESTRICT,
    sequence_num    SMALLINT NOT NULL DEFAULT 1 CHECK (sequence_num >= 1),
    is_primary      BOOLEAN NOT NULL DEFAULT FALSE,
    PRIMARY KEY (admission_id, icd10_code)
    );

CREATE INDEX IF NOT EXISTS idx_admission_diagnoses_primary
    ON admission_diagnoses (icd10_code)
    WHERE is_primary = TRUE;

-- 5. Prediction Audit Ledger (Immutable record of ensemble & base model probabilities)
CREATE TABLE IF NOT EXISTS prediction_audit_logs (
                                                     prediction_id        BIGSERIAL PRIMARY KEY,
                                                     admission_id         BIGINT NOT NULL REFERENCES admissions(admission_id) ON DELETE CASCADE,
    patient_id           VARCHAR(64) NOT NULL REFERENCES patients(patient_id) ON DELETE RESTRICT,
    ensemble_probability NUMERIC(6, 4) NOT NULL CHECK (ensemble_probability BETWEEN 0.0000 AND 1.0000),
    risk_tier            VARCHAR(16) NOT NULL CHECK (risk_tier IN ('LOW', 'MODERATE', 'HIGH', 'CRITICAL')),
    xgboost_probability  NUMERIC(6, 4) NOT NULL,
    lightgbm_probability NUMERIC(6, 4) NOT NULL,
    catboost_probability NUMERIC(6, 4) NOT NULL,
    top_feature_drivers  JSONB NOT NULL DEFAULT '[]'::jsonb,
    model_version        VARCHAR(64) NOT NULL DEFAULT 'ensemble-v1',
    scored_at            TIMESTAMPTZ NOT NULL DEFAULT NOW()
    );

CREATE INDEX IF NOT EXISTS idx_prediction_audit_scored_at
    ON prediction_audit_logs (scored_at DESC);

CREATE INDEX IF NOT EXISTS idx_prediction_audit_patient
    ON prediction_audit_logs (patient_id, scored_at DESC);

CREATE INDEX IF NOT EXISTS idx_prediction_audit_drivers_gin
    ON prediction_audit_logs USING GIN (top_feature_drivers);

-- Seed core ICD-10 clinical categories used in DHHS readmission cohorts
INSERT INTO icd10_catalog (icd10_code, category_code, category_description, clinical_description)
VALUES
    ('I50.9', 'I50', 'Heart Failure', 'Heart failure, unspecified'),
    ('I21.9', 'I21', 'Acute Myocardial Infarction', 'Acute myocardial infarction, unspecified'),
    ('J44.1', 'J44', 'COPD', 'Chronic obstructive pulmonary disease with acute exacerbation'),
    ('J18.9', 'J18', 'Pneumonia', 'Pneumonia, unspecified organism'),
    ('E11.9', 'E11', 'Type 2 Diabetes Mellitus', 'Type 2 diabetes mellitus without complications'),
    ('E11.65','E11', 'Type 2 Diabetes Mellitus', 'Type 2 diabetes mellitus with hyperglycemia'),
    ('N18.3', 'N18', 'Chronic Kidney Disease', 'Chronic kidney disease, stage 3'),
    ('N17.9', 'N17', 'Acute Kidney Failure', 'Acute kidney failure, unspecified'),
    ('A41.9', 'A41', 'Sepsis', 'Sepsis, unspecified organism'),
    ('I63.9', 'I63', 'Cerebral Infarction', 'Cerebral infarction, unspecified')
    ON CONFLICT (icd10_code) DO NOTHING;

-- ---------------------------------------------------------------------------
-- External public reference data (aggregate, de-identified; benchmarks only)
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS external_hrrp_measures (
    facility_id                VARCHAR(16)  NOT NULL,
    facility_name              VARCHAR(200) NOT NULL,
    state                      CHAR(2)      NOT NULL,
    measure_name               VARCHAR(48)  NOT NULL,
    period_start               DATE         NOT NULL,
    period_end                 DATE         NOT NULL,
    number_of_discharges       INTEGER      NULL,
    number_of_readmissions     INTEGER      NULL,
    excess_readmission_ratio   NUMERIC(8, 4) NULL,
    predicted_readmission_rate NUMERIC(8, 4) NULL,
    expected_readmission_rate  NUMERIC(8, 4) NULL,
    footnote                   VARCHAR(64)  NULL,
    PRIMARY KEY (facility_id, measure_name, period_start, period_end)
);
CREATE INDEX IF NOT EXISTS idx_hrrp_measure_period ON external_hrrp_measures (measure_name, period_end);

CREATE TABLE IF NOT EXISTS external_places_county (
    measure_id      VARCHAR(24)  NOT NULL,
    measure_label   VARCHAR(120) NOT NULL,
    data_year       SMALLINT     NOT NULL,
    location_id     VARCHAR(8)   NOT NULL,
    state_abbr      CHAR(2)      NOT NULL,
    county_name     VARCHAR(120) NOT NULL,
    value_pct       NUMERIC(6, 2) NULL,
    low_ci_pct      NUMERIC(6, 2) NULL,
    high_ci_pct     NUMERIC(6, 2) NULL,
    adult_population INTEGER     NULL,
    PRIMARY KEY (measure_id, data_year, location_id)
);
CREATE INDEX IF NOT EXISTS idx_places_state ON external_places_county (measure_id, state_abbr);

CREATE TABLE IF NOT EXISTS external_data_sync_log (
    sync_id         BIGSERIAL PRIMARY KEY,
    source          VARCHAR(32)  NOT NULL,
    dataset_id      VARCHAR(32)  NOT NULL,
    dataset_title   VARCHAR(255) NULL,
    source_modified TIMESTAMPTZ  NULL,
    fetched_at      TIMESTAMPTZ  NOT NULL DEFAULT NOW(),
    row_count       INTEGER      NOT NULL DEFAULT 0,
    status          VARCHAR(16)  NOT NULL CHECK (status IN ('success', 'failed')),
    message         TEXT         NULL
);
CREATE INDEX IF NOT EXISTS idx_sync_log_source ON external_data_sync_log (source, fetched_at DESC);

COMMIT;
