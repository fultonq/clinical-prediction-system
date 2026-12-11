#!/usr/bin/env python3
"""
Phase IV — DHHS Synthetic Clinical Data Synthesis Engine.

Generates 3NF relational CSV extracts (patients, admissions, admission_diagnoses)
and a denormalized feature cohort (clinical_training_cohort.csv) for PCA/SVD
dimensionality reduction and gradient-boosted readmission modeling.
"""
from __future__ import annotations

import argparse
import json
from datetime import date, timedelta
from pathlib import Path
from typing import Any

import numpy as np
import pandas as pd

PRIMARY_ICD10_CATALOG: list[tuple[str, str, float]] = [
    # (icd10_code, description, baseline_readmission_log_odds_shift)
    ("I50.9", "Heart failure, unspecified", 0.62),
    ("A41.9", "Sepsis, unspecified organism", 0.55),
    ("N18.3", "Chronic kidney disease, stage 3", 0.48),
    ("J44.1", "COPD with acute exacerbation", 0.44),
    ("N17.9", "Acute kidney failure, unspecified", 0.40),
    ("I21.9", "Acute myocardial infarction, unspecified", 0.32),
    ("I63.9", "Cerebral infarction, unspecified", 0.28),
    ("J18.9", "Pneumonia, unspecified organism", 0.18),
    ("E11.65", "Type 2 diabetes with hyperglycemia", 0.22),
    ("E11.9", "Type 2 diabetes without complications", -0.10),
]

SECONDARY_ICD10_CODES: list[str] = [
    "I10",     # Essential hypertension
    "E78.5",   # Hyperlipidemia
    "I48.91",  # Atrial fibrillation
    "D64.9",   # Anemia, unspecified
    "F32.9",   # Major depressive disorder
    "K21.9",   # GERD
    "G47.33",  # Obstructive sleep apnea
    "Z79.4",   # Long-term insulin use
    "N39.0",   # Urinary tract infection
    "M19.90",  # Osteoarthritis
]

ADMISSION_TYPES = ["EMERGENCY", "URGENT", "ELECTIVE", "TRAUMA"]
ADMISSION_TYPE_PROBS = [0.62, 0.18, 0.16, 0.04]

DISPOSITIONS = ["HOME", "HOME_HEALTH", "SNF", "REHAB", "AMA"]
DISPOSITION_PROBS = [0.48, 0.24, 0.16, 0.09, 0.03]


def generate_clinical_data(
    output_dir: str = "../data",
    n_records: int = 29000,
    seed: int = 42,
) -> dict[str, Any]:
    """
    Synthesizes 3NF patient, admission, and diagnosis records along with a
    modeling-ready cohort table.
    """
    rng = np.random.default_rng(seed)
    out_path = Path(output_dir).resolve()
    out_path.mkdir(parents=True, exist_ok=True)

    # Create ~68% unique patients so ~32% have repeat longitudinal encounters
    n_patients = max(500, int(n_records * 0.68))
    patient_ids = np.array([f"PAT-{100000 + i}" for i in range(n_patients)])

    patient_ages = np.clip(rng.normal(loc=65.0, scale=15.5, size=n_patients).round().astype(int), 18, 96)
    patient_genders = rng.choice(["F", "M", "OTHER"], size=n_patients, p=[0.51, 0.48, 0.01])
    patient_zip3 = np.array([f"{rng.integers(100, 999):03d}" for _ in range(n_patients)])

    reference_year = 2026
    patients_df = pd.DataFrame({
        "patient_id": patient_ids,
        "birth_year": reference_year - patient_ages,
        "gender": patient_genders,
        "zip3_prefix": patient_zip3,
    })

    # Sample encounters across patients
    encounter_patient_idx = rng.choice(n_patients, size=n_records, replace=True)
    enc_patient_ids = patient_ids[encounter_patient_idx]
    enc_ages = patient_ages[encounter_patient_idx]
    enc_genders = patient_genders[encounter_patient_idx]

    # Generate admit dates across a 24-month window
    base_date = date(2024, 10, 1)
    day_offsets = rng.integers(0, 720, size=n_records)
    admit_dates = [base_date + timedelta(days=int(d)) for d in day_offsets]

    # Sort encounters chronologically per patient to derive true prior_admissions_count
    sort_order = np.lexsort((day_offsets, enc_patient_ids))
    enc_patient_ids = enc_patient_ids[sort_order]
    enc_ages = enc_ages[sort_order]
    enc_genders = enc_genders[sort_order]
    admit_dates = [admit_dates[i] for i in sort_order]

    prior_admissions = np.zeros(n_records, dtype=int)
    seen_counts: dict[str, int] = {}
    for idx, pid in enumerate(enc_patient_ids):
        count = seen_counts.get(pid, 0)
        # Add realistic baseline historical admissions for older/chronic patients
        baseline_hist = int(rng.poisson(lam=0.45 if enc_ages[idx] >= 65 else 0.15))
        prior_admissions[idx] = min(25, count + baseline_hist)
        seen_counts[pid] = count + 1

    admission_type = rng.choice(ADMISSION_TYPES, size=n_records, p=ADMISSION_TYPE_PROBS)
    discharge_disposition = rng.choice(DISPOSITIONS, size=n_records, p=DISPOSITION_PROBS)

    # Primary ICD-10 selection weighted by clinical prevalence
    primary_probs = np.array([0.18, 0.10, 0.12, 0.13, 0.08, 0.09, 0.07, 0.11, 0.06, 0.06])
    primary_indices = rng.choice(len(PRIMARY_ICD10_CATALOG), size=n_records, p=primary_probs)
    primary_codes = [PRIMARY_ICD10_CATALOG[i][0] for i in primary_indices]
    primary_risk_shifts = np.array([PRIMARY_ICD10_CATALOG[i][2] for i in primary_indices])

    # Secondary comorbidities (1 to 5 additional ICD-10 codes per encounter)
    secondary_counts = np.clip(
        rng.poisson(lam=1.4 + (enc_ages - 50) * 0.025, size=n_records),
        0,
        6,
    )

    icd10_lists: list[list[str]] = []
    diagnosis_rows: list[dict[str, Any]] = []

    for i in range(n_records):
        adm_id = i + 1
        p_code = primary_codes[i]
        k_sec = int(secondary_counts[i])
        sec_codes = (
            list(rng.choice(SECONDARY_ICD10_CODES, size=k_sec, replace=False))
            if k_sec > 0
            else []
        )
        all_codes = [p_code] + sec_codes
        icd10_lists.append(all_codes)

        for seq, code in enumerate(all_codes, start=1):
            diagnosis_rows.append({
                "admission_id": adm_id,
                "icd10_code": code,
                "sequence_num": seq,
                "is_primary": seq == 1,
            })

    diagnosis_counts = np.array([len(codes) for codes in icd10_lists])

    # Charlson Comorbidity Index correlated with age and diagnosis burden
    charlson = np.round(
        np.clip(
            0.045 * np.maximum(0, enc_ages - 40)
            + 0.65 * (diagnosis_counts - 1)
            + rng.normal(0.5, 1.1, size=n_records),
            0.0,
            18.0,
        ),
        2,
    )

    # Length of stay (log-normal driven by comorbidity burden and admission type)
    los_mu = 1.15 + 0.08 * charlson + np.where(admission_type == "EMERGENCY", 0.25, 0.0)
    los_days = np.clip(np.round(rng.lognormal(mean=los_mu, sigma=0.55)).astype(int), 1, 60)
    discharge_dates = [admit_dates[i] + timedelta(days=int(los_days[i])) for i in range(n_records)]

    ed_visits_6m = np.clip(
        rng.poisson(lam=0.35 + 0.35 * prior_admissions + 0.06 * charlson),
        0,
        20,
    )

    # Non-linear clinical log-odds model for 30-day readmission ground truth
    disp_shift = np.select(
        [
            discharge_disposition == "AMA",
            discharge_disposition == "SNF",
            discharge_disposition == "HOME_HEALTH",
            discharge_disposition == "REHAB",
        ],
        [0.85, 0.42, 0.25, 0.15],
        default=-0.12,
    )
    adm_shift = np.where(admission_type == "EMERGENCY", 0.28, -0.10)

    # Interaction term: high comorbidity + multiple prior admissions
    synergy = 0.14 * np.minimum(prior_admissions, 5) * np.log1p(charlson)

    log_odds = (
        -2.55
        + 0.014 * (enc_ages - 60)
        + 0.36 * np.minimum(prior_admissions, 6)
        + 0.24 * np.minimum(ed_visits_6m, 6)
        + 0.13 * charlson
        + 0.032 * np.minimum(los_days, 21)
        + primary_risk_shifts
        + disp_shift
        + adm_shift
        + synergy
        + rng.normal(0.0, 0.25, size=n_records)
    )

    readmit_prob = 1.0 / (1.0 + np.exp(-log_odds))
    readmitted_30d = rng.binomial(1, readmit_prob).astype(int)

    admissions_df = pd.DataFrame({
        "admission_id": np.arange(1, n_records + 1),
        "patient_id": enc_patient_ids,
        "admit_date": [d.isoformat() for d in admit_dates],
        "discharge_date": [d.isoformat() for d in discharge_dates],
        "length_of_stay_days": los_days,
        "admission_type": admission_type,
        "discharge_disposition": discharge_disposition,
        "prior_admissions_12m": prior_admissions,
        "emergency_visits_6m": ed_visits_6m,
        "charlson_comorbidity_index": charlson,
        "readmitted_30d_actual": readmitted_30d,
    })

    diagnoses_df = pd.DataFrame(diagnosis_rows)

    # Denormalized modeling cohort table used directly by machine_learning.py
    cohort_df = pd.DataFrame({
        "admission_id": np.arange(1, n_records + 1),
        "patient_id": enc_patient_ids,
        "age": enc_ages,
        "gender": enc_genders,
        "length_of_stay_days": los_days,
        "admission_type": admission_type,
        "discharge_disposition": discharge_disposition,
        "prior_admissions_count": prior_admissions,
        "emergency_visits_count": ed_visits_6m,
        "charlson_comorbidity_index": charlson,
        "primary_icd10": primary_codes,
        "icd10_codes_json": [json.dumps(codes) for codes in icd10_lists],
        "diagnosis_count": diagnosis_counts,
        "readmitted_30d": readmitted_30d,
    })

    patients_path = out_path / "patients.csv"
    admissions_path = out_path / "admissions.csv"
    diagnoses_path = out_path / "admission_diagnoses.csv"
    cohort_path = out_path / "clinical_training_cohort.csv"

    patients_df.to_csv(patients_path, index=False)
    admissions_df.to_csv(admissions_path, index=False)
    diagnoses_df.to_csv(diagnoses_path, index=False)
    cohort_df.to_csv(cohort_path, index=False)

    return {
        "records_generated": int(n_records),
        "unique_patients": int(n_patients),
        "positive_readmission_rate": round(float(readmitted_30d.mean()), 4),
        "files": {
            "patients": str(patients_path),
            "admissions": str(admissions_path),
            "admission_diagnoses": str(diagnoses_path),
            "training_cohort": str(cohort_path),
        },
    }


def main() -> dict[str, Any]:
    parser = argparse.ArgumentParser(description="Generate synthetic DHHS clinical data")
    parser.add_argument("--output-dir", default="../data", help="Destination directory for CSV files")
    parser.add_argument("--rows", type=int, default=29000, help="Number of admission encounters to generate")
    args = parser.parse_args()
    return generate_clinical_data(output_dir=args.output_dir, n_records=args.rows)


if __name__ == "__main__":
    summary = main()
    print(json.dumps(summary, indent=2))
