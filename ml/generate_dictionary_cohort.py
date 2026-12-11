#!/usr/bin/env python3
"""
Synthetic hospital-readmission cohort that follows the project data dictionary (24 variables).

Writes to data/dictionary_cohort/ (never touches the existing training data or model):
  readmission_dictionary_raw.csv     one row per patient, categorical columns as in the dictionary
  readmission_dictionary_onehot.csv  spreadsheet layout: Male/Female, Medicare/Private/Medicaid,
                                     Urgent/Elective/Emergency, Cardiac/Others/Infection/Respiratory/Diabetes, ...

Beyond the dictionary it adds patient_id and two supplementary outcomes (60 / 90 days) because the program
monitors 30/60/90-day readmissions. 30d is a subset of 60d is a subset of 90d.

ALL DATA IS SYNTHETIC. Relationships are plausible but invented; do not use for clinical decisions.

    python ml/generate_dictionary_cohort.py [--rows 29938] [--seed 42] [--prevalence 0.18]
"""
from __future__ import annotations

import argparse
from pathlib import Path

import numpy as np
import pandas as pd

ROOT = Path(__file__).resolve().parents[1]
OUT_DIR = ROOT / "data" / "dictionary_cohort"

DIAGNOSES = ["Cardiac", "Others", "Infection", "Respiratory", "Diabetes"]
DISPOSITIONS = ["Home", "Home Health", "SNF", "Rehab", "AMA"]


def sigmoid(x: np.ndarray) -> np.ndarray:
    return 1.0 / (1.0 + np.exp(-x))


def generate(n: int, seed: int, prevalence: float) -> pd.DataFrame:
    rng = np.random.default_rng(seed)

    # --- demographics ------------------------------------------------------------------------
    age = np.clip(rng.normal(66, 16, n), 18, 95).round().astype(int)
    gender = rng.choice(["Male", "Female"], n, p=[0.48, 0.52])
    p_medicare = np.where(age >= 65, 0.82, 0.08)
    u = rng.random(n)
    insurance = np.where(u < p_medicare, "Medicare", np.where(rng.random(n) < 0.62, "Private", "Medicaid"))
    ses = np.clip(rng.normal(5.0, 2.3, n) + (insurance == "Medicaid") * 1.6 - (insurance == "Private") * 0.7, 1, 10).round().astype(int)

    # --- clinical history --------------------------------------------------------------------
    chronic = np.clip(rng.poisson(0.9 + (age - 18) / 45.0, n), 0, 8)
    comorb = np.clip(np.round(chronic * 0.8 + rng.poisson(0.6, n)), 0, 7).astype(int)
    prev_adm = np.clip(rng.poisson(0.35 + 0.25 * chronic + 0.04 * np.maximum(ses - 5, 0), n), 0, 6)
    prev_readm = np.minimum(rng.binomial(np.maximum(prev_adm, 0) + 1, 0.22), np.maximum(prev_adm + 1, 1)).astype(int)
    since_last = np.where(prev_adm == 0, 180, rng.integers(1, 181, n))

    # --- index admission ---------------------------------------------------------------------
    admission = rng.choice(["Elective", "Urgent", "Emergency"], n, p=[0.17, 0.28, 0.55])
    dx_p = np.array([0.27, 0.30, 0.15, 0.15, 0.13])
    diagnosis = rng.choice(DIAGNOSES, n, p=dx_p)
    severity = np.clip(np.round(1.2 + 0.35 * comorb + (admission == "Emergency") * 0.9 + (diagnosis == "Infection") * 0.6
                                + rng.normal(0, 0.9, n)), 1, 5).astype(int)
    icu = (rng.random(n) < sigmoid(-3.0 + 0.7 * (severity - 1) + 0.4 * (diagnosis == "Infection"))).astype(int)
    los = np.clip(np.round(rng.gamma(2.2, 1.9, n) + 0.6 * (severity - 1) + 2.5 * icu), 1, 30).astype(int)

    # --- labs & vitals -----------------------------------------------------------------------
    hba1c = np.clip(rng.normal(5.7, 0.6, n) + (diagnosis == "Diabetes") * rng.normal(2.1, 1.1, n) + 0.05 * chronic, 4.0, 14.0).round(1)
    creat = np.clip(rng.lognormal(np.log(0.95), 0.28, n) + 0.015 * np.maximum(age - 60, 0) + 0.12 * (chronic >= 4), 0.4, 6.0).round(2)
    hemo = np.clip(rng.normal(13.4, 1.5, n) - 0.35 * comorb - 0.2 * (gender == "Female") * 1.5 - 0.15 * (severity - 1), 6.0, 18.0).round(1)
    sbp = np.clip(rng.normal(124, 15, n) + 0.25 * (age - 60) + 1.2 * chronic, 80, 210).round().astype(int)

    # --- treatment & discharge ---------------------------------------------------------------
    meds = np.clip(np.round(2 + 1.1 * chronic + 0.5 * comorb + rng.poisson(1.5, n)), 0, 25).astype(int)
    med_change = np.clip(rng.binomial(np.maximum(meds, 1), 0.18), 0, 10).astype(int)
    high_risk_med = (rng.random(n) < sigmoid(-2.2 + 0.18 * meds + 0.25 * (diagnosis == "Cardiac"))).astype(int)
    followup = (rng.random(n) < sigmoid(1.4 - 0.12 * (ses - 5) - 0.5 * (admission == "Emergency") - 0.9 * (insurance == "Medicaid"))).astype(int)
    d_logits = np.stack([
        1.6 - 0.04 * (age - 66) - 0.3 * icu - 0.15 * (severity - 3),            # Home
        0.2 + 0.02 * (age - 66) + 0.2 * (severity - 3),                           # Home Health
        -0.6 + 0.045 * (age - 66) + 0.35 * (severity - 3) + 0.4 * icu,            # SNF
        -1.2 + 0.2 * (severity - 3),                                              # Rehab
        -3.4 + 0.12 * (ses - 5),                                                  # AMA
    ], axis=1)
    d_prob = np.exp(d_logits - d_logits.max(axis=1, keepdims=True))
    d_prob /= d_prob.sum(axis=1, keepdims=True)
    cum = d_prob.cumsum(axis=1)
    disposition = np.array(DISPOSITIONS)[(rng.random((n, 1)) > cum).sum(axis=1)]
    adherence = np.clip(rng.beta(5.5, 2.0, n) - 0.012 * (ses - 5) - 0.01 * np.maximum(meds - 8, 0), 0.05, 1.0).round(2)

    # --- outcome: 30-day readmission (logistic), intercept calibrated to the target prevalence --
    z = (0.55 * prev_readm + 0.22 * prev_adm + 0.012 * np.maximum(180 - since_last, 0) / 10
         + 0.20 * (severity - 3) + 0.14 * (comorb - 2) + 0.03 * (los - 5) + 0.25 * icu
         + 0.045 * (ses - 5) + 0.18 * (admission == "Emergency") - 0.35 * followup
         + 0.35 * high_risk_med + 0.04 * med_change + 0.012 * (meds - 8)
         - 1.1 * (adherence - 0.7) + 0.25 * (creat > 1.5) + 0.07 * (13 - hemo)
         + 0.012 * (hba1c - 6) * (diagnosis == "Diabetes") * 4
         + 0.30 * (disposition == "SNF") + 0.15 * (disposition == "Home Health") + 0.9 * (disposition == "AMA") - 0.1 * (disposition == "Rehab")
         + 0.2 * (insurance == "Medicaid") + 0.22 * (diagnosis == "Cardiac") + 0.18 * (diagnosis == "Respiratory")
         + rng.normal(0, 0.55, n))
    lo, hi = -10.0, 10.0
    for _ in range(60):
        mid = (lo + hi) / 2
        if sigmoid(z + mid).mean() > prevalence:
            hi = mid
        else:
            lo = mid
    p30 = sigmoid(z + (lo + hi) / 2)
    y30 = (rng.random(n) < p30).astype(int)

    # supplementary windows: nested, 30d subset of 60d subset of 90d
    p60 = np.minimum(p30 * 1.55, 0.98)
    p90 = np.minimum(p30 * 2.00, 0.99)
    y60 = np.where(y30 == 1, 1, (rng.random(n) < (p60 - p30) / np.maximum(1 - p30, 1e-6)).astype(int))
    y90 = np.where(y60 == 1, 1, (rng.random(n) < (p90 - p60) / np.maximum(1 - p60, 1e-6)).astype(int))

    return pd.DataFrame({
        "Patient_ID": [f"P{100000 + i}" for i in range(n)],
        "Age": age, "Gender": gender, "Insurance_Type": insurance, "Socioeconomic_Risk_Score": ses,
        "Previous_Admissions_6M": prev_adm, "Previous_Readmissions_1Y": prev_readm, "Time_Since_Last_Discharge": since_last,
        "Length_of_Stay": los, "Admission_Type": admission, "Primary_Diagnosis_Group": diagnosis,
        "Comorbidity_Index": comorb, "Chronic_Disease_Count": chronic, "ICU_Stay_Flag": icu, "Severity_Score": severity,
        "HbA1c_Level": hba1c, "Creatinine_Level": creat, "Hemoglobin_Level": hemo, "Average_Systolic_BP": sbp,
        "Number_of_Medications": meds, "Medication_Change_Count": med_change, "High_Risk_Medication_Flag": high_risk_med,
        "Followup_Appointment_Scheduled": followup, "Discharge_Disposition": disposition, "Medication_Adherence_Score": adherence,
        "Readmitted_Within_30_Days": y30, "Readmitted_Within_60_Days": y60, "Readmitted_Within_90_Days": y90,
    })


def to_onehot(df: pd.DataFrame) -> pd.DataFrame:
    """Spreadsheet layout: categorical columns expanded to 0/1 indicators in the original column order."""
    cols: dict[str, pd.Series] = {"Age": df["Age"]}
    for g in ["Male", "Female"]:
        cols[g] = (df["Gender"] == g).astype(int)
    for i in ["Medicare", "Private", "Medicaid"]:
        cols[i] = (df["Insurance_Type"] == i).astype(int)
    for c in ["Socioeconomic_Risk_Score", "Previous_Admissions_6M", "Previous_Readmissions_1Y", "Time_Since_Last_Discharge", "Length_of_Stay"]:
        cols[c] = df[c]
    for a in ["Urgent", "Elective", "Emergency"]:
        cols[a] = (df["Admission_Type"] == a).astype(int)
    for d in DIAGNOSES:
        cols[d] = (df["Primary_Diagnosis_Group"] == d).astype(int)
    for c in ["Comorbidity_Index", "Chronic_Disease_Count", "ICU_Stay_Flag", "Severity_Score", "HbA1c_Level", "Creatinine_Level",
              "Hemoglobin_Level", "Average_Systolic_BP", "Number_of_Medications", "Medication_Change_Count",
              "High_Risk_Medication_Flag", "Followup_Appointment_Scheduled"]:
        cols[c] = df[c]
    for d in DISPOSITIONS:
        cols["Discharge_" + d.replace(" ", "_")] = (df["Discharge_Disposition"] == d).astype(int)
    for c in ["Medication_Adherence_Score", "Readmitted_Within_30_Days", "Readmitted_Within_60_Days", "Readmitted_Within_90_Days"]:
        cols[c] = df[c]
    out = pd.DataFrame(cols)
    out.insert(0, "Patient_ID", df["Patient_ID"])
    return out


def main() -> None:
    ap = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    ap.add_argument("--rows", type=int, default=29938)
    ap.add_argument("--seed", type=int, default=42)
    ap.add_argument("--prevalence", type=float, default=0.18, help="target 30-day readmission rate")
    ap.add_argument("--out-dir", type=Path, default=OUT_DIR)
    args = ap.parse_args()

    df = generate(args.rows, args.seed, args.prevalence)
    args.out_dir.mkdir(parents=True, exist_ok=True)
    df.to_csv(args.out_dir / "readmission_dictionary_raw.csv", index=False)
    to_onehot(df).to_csv(args.out_dir / "readmission_dictionary_onehot.csv", index=False)
    print(f"wrote {len(df):,} patients to {args.out_dir} (seed={args.seed}, 30d prevalence={df['Readmitted_Within_30_Days'].mean():.4f})")


if __name__ == "__main__":
    main()
