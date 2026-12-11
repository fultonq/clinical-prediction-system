-- ============================================================================
-- DHHS Clinical Analytics — CTE & Window Function Queries
-- ============================================================================

-- Query 1: 30-Day Readmission Rate & Rolling Cohort Rank by Primary ICD-10 Category
WITH OrderedEncounters AS (
    SELECT
        a.admission_id,
        a.patient_id,
        a.admit_date,
        a.discharge_date,
        a.length_of_stay_days,
        ic.category_code,
        ic.category_description,
        LEAD(a.admit_date) OVER (
            PARTITION BY a.patient_id
            ORDER BY a.admit_date ASC, a.admission_id ASC
        ) AS next_admit_date
    FROM admissions a
             INNER JOIN admission_diagnoses ad
                        ON ad.admission_id = a.admission_id AND ad.is_primary = TRUE
             INNER JOIN icd10_catalog ic
                        ON ic.icd10_code = ad.icd10_code
),
     CohortAggregation AS (
         SELECT
             category_code,
             category_description,
             COUNT(*) AS total_discharges,
             ROUND(AVG(length_of_stay_days)::numeric, 2) AS avg_los_days,
             SUM(
                     CASE
                         WHEN next_admit_date IS NOT NULL
                             AND (next_admit_date - discharge_date) BETWEEN 0 AND 30
                             THEN 1 ELSE 0
                         END
             ) AS readmitted_30d_count
         FROM OrderedEncounters
         GROUP BY category_code, category_description
     )
SELECT
    category_code,
    category_description,
    total_discharges,
    avg_los_days,
    readmitted_30d_count,
    ROUND((readmitted_30d_count::numeric / NULLIF(total_discharges, 0)) * 100, 2) AS readmission_rate_pct,
    DENSE_RANK() OVER (
        ORDER BY (readmitted_30d_count::numeric / NULLIF(total_discharges, 0)) DESC
    ) AS risk_rank
FROM CohortAggregation
ORDER BY readmission_rate_pct DESC, total_discharges DESC;

-- Query 2: Latest Model Prediction per Admission (ROW_NUMBER Window Deduplication)
WITH RankedPredictions AS (
    SELECT
        pal.prediction_id,
        pal.admission_id,
        pal.patient_id,
        pal.ensemble_probability,
        pal.risk_tier,
        pal.xgboost_probability,
        pal.lightgbm_probability,
        pal.catboost_probability,
        pal.top_feature_drivers,
        pal.scored_at,
        ROW_NUMBER() OVER (
            PARTITION BY pal.admission_id
            ORDER BY pal.scored_at DESC, pal.prediction_id DESC
        ) AS rn
    FROM prediction_audit_logs pal
)
SELECT
    prediction_id,
    admission_id,
    patient_id,
    ensemble_probability,
    risk_tier,
    xgboost_probability,
    lightgbm_probability,
    catboost_probability,
    top_feature_drivers,
    scored_at
FROM RankedPredictions
WHERE rn = 1
ORDER BY scored_at DESC;