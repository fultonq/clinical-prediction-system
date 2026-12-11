# Data Dictionary — Readmission Cohort (29,938 synthetic patients)

Readmissions within 30, 60 or 90 days are closely monitored (notably under Medicare programs) because they signal gaps in
care, discharge planning and follow-up. This cohort lets providers move from reactive to proactive, data-driven decisions.

> **All records are synthetic.** Relationships are plausible but invented. Not for clinical use.

Generate / regenerate (deterministic, seed 42): `python ml/generate_dictionary_cohort.py` → `data/dictionary_cohort/`

| Variable | Type | Description | Values / range in the cohort |
|---|---|---|---|
| Age | Numeric | Age of patient | 18–95 |
| Gender | Categorical | Male/Female | Male, Female |
| Insurance_Type | Categorical | Payer | Medicare, Private, Medicaid |
| Socioeconomic_Risk_Score | Numeric | Socioeconomic vulnerability score | 1–10 (higher = more vulnerable) |
| Previous_Admissions_6M | Numeric | Admissions in last 6 months | 0–6 |
| Previous_Readmissions_1Y | Numeric | Readmissions in last year | 0–7 |
| Time_Since_Last_Discharge | Numeric | Days since last discharge | 1–180 (180 = no admission in the last 6 months) |
| Length_of_Stay | Numeric | Hospital stay duration (days) | 1–30 |
| Admission_Type | Categorical | Elective/Urgent/Emergency | Elective, Urgent, Emergency |
| Primary_Diagnosis_Group | Categorical | Diagnosis category | Cardiac, Others, Infection, Respiratory, Diabetes |
| Comorbidity_Index | Numeric | Multiple-disease score | 0–7 |
| Chronic_Disease_Count | Numeric | Number of chronic diseases | 0–8 |
| ICU_Stay_Flag | Binary | ICU admission indicator | 0/1 |
| Severity_Score | Numeric | Clinical severity | 1–5 |
| HbA1c_Level | Numeric | Blood sugar (%) | 4.0–14.0 |
| Creatinine_Level | Numeric | Kidney function (mg/dL) | 0.4–6.0 |
| Hemoglobin_Level | Numeric | Blood hemoglobin (g/dL) | 6.0–18.0 |
| Average_Systolic_BP | Numeric | Blood pressure (mmHg) | 80–210 |
| Number_of_Medications | Numeric | Medication count | 0–25 |
| Medication_Change_Count | Numeric | Medication adjustments | 0–10 |
| High_Risk_Medication_Flag | Binary | High-risk drugs present | 0/1 |
| Followup_Appointment_Scheduled | Binary | Follow-up planned | 0/1 |
| Discharge_Disposition | Categorical | Post-discharge location | Home, Home Health, SNF, Rehab, AMA |
| Medication_Adherence_Score | Float | Compliance score | 0.05–1.00 |
| **Readmitted_Within_30_Days** | Binary | **Target variable** | 0/1 (≈18.1 % positive) |

**Additions beyond the dictionary:** `Patient_ID` (unique key) and the supplementary outcomes `Readmitted_Within_60_Days`
(≈27.8 %) and `Readmitted_Within_90_Days` (≈35.2 %). Outcomes are nested: 30-day ⊆ 60-day ⊆ 90-day.

## Files
| File | Layout |
|---|---|
| `data/dictionary_cohort/readmission_dictionary_raw.csv` | One row per patient; categorical columns as above (28 columns) |
| `data/dictionary_cohort/readmission_dictionary_onehot.csv` | Spreadsheet layout: `Male, Female, Medicare, Private, Medicaid, … Urgent, Elective, Emergency, Cardiac, Others, Infection, Respiratory, Diabetes, …, Discharge_Home … Discharge_AMA, …` |

## How the synthetic outcome is built (for reviewers)
30-day readmission is drawn from a logistic model whose intercept is calibrated to the target prevalence (default 18 %).
Drivers increase risk: prior readmissions/admissions, recent discharge, severity, comorbidity, ICU stay, longer stay,
emergency admission, socioeconomic risk, high-risk medications, more medications/changes, low adherence, high creatinine,
low hemoglobin, SNF/Home-Health/AMA discharge, Medicaid, cardiac/respiratory diagnosis; a scheduled follow-up reduces risk.
Contract tests: `tests/test_dictionary_cohort.py`.

## Status
The cohort is generated and validated but **not yet loaded into PostgreSQL or used to retrain the deployed model**; the
running application still uses the original `data/clinical_training_cohort.csv` pipeline. Frailty scoring and complication
tracking are not in either schema.
