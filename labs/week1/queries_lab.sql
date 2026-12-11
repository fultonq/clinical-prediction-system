-- Week 1 Lab, Part D/E. Run read-only:  psql -h 127.0.0.1 -p 5433 -U dhhs_app -d dhhs_clinical -f labs/week1/queries_lab.sql

-- D1. Median days-to-readmission per primary diagnosis category (window + ordered-set aggregate)
WITH o AS (
  SELECT a.admission_id, a.patient_id, a.discharge_date, ic.category_description,
         LEAD(a.admit_date) OVER (PARTITION BY a.patient_id ORDER BY a.admit_date, a.admission_id) AS next_admit
  FROM admissions a
  JOIN admission_diagnoses ad ON ad.admission_id = a.admission_id AND ad.is_primary
  JOIN icd10_catalog ic       ON ic.icd10_code = ad.icd10_code)
SELECT category_description, COUNT(*) AS readmits,
       PERCENTILE_CONT(0.5) WITHIN GROUP (ORDER BY next_admit - discharge_date) AS median_days
FROM o WHERE next_admit - discharge_date BETWEEN 0 AND 30
GROUP BY 1 ORDER BY 3;

-- D2. The plan: expect "Index Only Scan using idx_admissions_patient_timeline" feeding a WindowAgg (no Sort node)
EXPLAIN SELECT patient_id, admit_date,
        LEAD(admit_date) OVER (PARTITION BY patient_id ORDER BY admit_date) FROM admissions;

-- E1. Right-censoring on literal rows (no data modified). A NULL "next admission" is NOT "no readmission".
WITH adm(patient_id, admit_date, discharge_date) AS (VALUES
  ('P1', DATE '2026-01-01', DATE '2026-01-05'), ('P1', DATE '2026-01-15', DATE '2026-01-18'),
  ('P2', DATE '2026-12-01', DATE '2026-12-05'),
  ('P3', DATE '2026-09-01', DATE '2026-09-05')),
o AS (SELECT *, LEAD(admit_date) OVER (PARTITION BY patient_id ORDER BY admit_date) AS nxt FROM adm)
SELECT patient_id, discharge_date, nxt,
       CASE WHEN nxt - discharge_date BETWEEN 0 AND 30 THEN 'readmitted'
            WHEN discharge_date > DATE '2026-12-10' - 30 THEN 'UNKNOWN (window still open)'
            ELSE 'not readmitted' END AS correct_label
FROM o ORDER BY 1, 2;

-- E2. Does the stored label agree with the timeline-derived one?
--     NB: a plain AVG over (next_admit - discharge BETWEEN 0 AND 30) silently drops NULLs (patients with no
--     later admission) and OVERSTATES the rate (12.3% here). The correct 30-day rate counts those as 'no return':
--     1,711 / 29,000 = 5.9%.
WITH o AS (SELECT admission_id, readmitted_30d_actual AS stored, discharge_date,
           LEAD(admit_date) OVER (PARTITION BY patient_id ORDER BY admit_date, admission_id) AS nxt
           FROM admissions)
SELECT stored, (nxt - discharge_date BETWEEN 0 AND 30) AS derived_from_timeline, COUNT(*)
FROM o GROUP BY 1, 2 ORDER BY 1, 2;

-- E3. Which delete rule guards the "immutable" audit ledger?  c = CASCADE, r = RESTRICT
SELECT conname, confdeltype FROM pg_constraint
WHERE conrelid = 'prediction_audit_logs'::regclass AND contype = 'f';
