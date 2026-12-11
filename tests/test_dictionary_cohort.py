"""Contract tests for the data-dictionary cohort (29,938 synthetic patients)."""
from __future__ import annotations

import sys
from pathlib import Path

import numpy as np
import pandas as pd
import pytest

sys.path.insert(0, str(Path(__file__).resolve().parents[1] / "ml"))
from generate_dictionary_cohort import generate, to_onehot  # noqa: E402

DICTIONARY = [
    "Age", "Gender", "Insurance_Type", "Socioeconomic_Risk_Score", "Previous_Admissions_6M", "Previous_Readmissions_1Y",
    "Time_Since_Last_Discharge", "Length_of_Stay", "Admission_Type", "Primary_Diagnosis_Group", "Comorbidity_Index",
    "Chronic_Disease_Count", "ICU_Stay_Flag", "Severity_Score", "HbA1c_Level", "Creatinine_Level", "Hemoglobin_Level",
    "Average_Systolic_BP", "Number_of_Medications", "Medication_Change_Count", "High_Risk_Medication_Flag",
    "Followup_Appointment_Scheduled", "Discharge_Disposition", "Medication_Adherence_Score", "Readmitted_Within_30_Days",
]


@pytest.fixture(scope="module")
def df() -> pd.DataFrame:
    return generate(29938, seed=42, prevalence=0.18)


def test_row_count_and_dictionary_columns(df: pd.DataFrame) -> None:
    assert len(df) == 29938
    assert df["Patient_ID"].is_unique
    assert len(DICTIONARY) == 25  # 24 predictors + target
    assert all(c in df.columns for c in DICTIONARY)
    assert not df.isna().any().any()


def test_categorical_domains(df: pd.DataFrame) -> None:
    assert set(df["Gender"]) == {"Male", "Female"}
    assert set(df["Insurance_Type"]) == {"Medicare", "Private", "Medicaid"}
    assert set(df["Admission_Type"]) == {"Elective", "Urgent", "Emergency"}
    assert set(df["Primary_Diagnosis_Group"]) == {"Cardiac", "Others", "Infection", "Respiratory", "Diabetes"}
    assert set(df["Discharge_Disposition"]) == {"Home", "Home Health", "SNF", "Rehab", "AMA"}


def test_numeric_ranges_are_clinically_plausible(df: pd.DataFrame) -> None:
    assert df["Age"].between(18, 95).all()
    assert df["Length_of_Stay"].between(1, 30).all()
    assert df["Socioeconomic_Risk_Score"].between(1, 10).all()
    assert df["HbA1c_Level"].between(4, 14).all()
    assert df["Creatinine_Level"].between(0.4, 6).all()
    assert df["Hemoglobin_Level"].between(6, 18).all()
    assert df["Average_Systolic_BP"].between(80, 210).all()
    assert df["Medication_Adherence_Score"].between(0, 1).all()
    assert df["Time_Since_Last_Discharge"].between(1, 180).all()
    for flag in ["ICU_Stay_Flag", "High_Risk_Medication_Flag", "Followup_Appointment_Scheduled", "Readmitted_Within_30_Days"]:
        assert set(df[flag]) <= {0, 1}


def test_outcomes_are_nested_and_prevalence_is_realistic(df: pd.DataFrame) -> None:
    y30, y60, y90 = (df[f"Readmitted_Within_{d}_Days"] for d in (30, 60, 90))
    assert (y30 <= y60).all() and (y60 <= y90).all()
    assert 0.17 < y30.mean() < 0.19
    assert y30.mean() < y60.mean() < y90.mean()


def test_signal_exists_but_is_not_trivially_separable(df: pd.DataFrame) -> None:
    from sklearn.linear_model import LogisticRegression
    from sklearn.metrics import roc_auc_score
    from sklearn.model_selection import train_test_split

    X = to_onehot(df).drop(columns=["Patient_ID", "Readmitted_Within_30_Days", "Readmitted_Within_60_Days", "Readmitted_Within_90_Days"])
    y = df["Readmitted_Within_30_Days"]
    Xtr, Xte, ytr, yte = train_test_split(X, y, test_size=0.2, stratify=y, random_state=0)
    mu, sd = Xtr.mean(), Xtr.std().replace(0, 1)
    auc = roc_auc_score(yte, LogisticRegression(max_iter=2000).fit((Xtr - mu) / sd, ytr).predict_proba((Xte - mu) / sd)[:, 1])
    assert 0.65 < auc < 0.85, auc


def test_onehot_layout_is_consistent(df: pd.DataFrame) -> None:
    oh = to_onehot(df)
    assert (oh[["Male", "Female"]].sum(axis=1) == 1).all()
    assert (oh[["Medicare", "Private", "Medicaid"]].sum(axis=1) == 1).all()
    assert (oh[["Urgent", "Elective", "Emergency"]].sum(axis=1) == 1).all()
    assert (oh[["Cardiac", "Others", "Infection", "Respiratory", "Diabetes"]].sum(axis=1) == 1).all()
    assert (oh[[c for c in oh.columns if c.startswith("Discharge_")]].sum(axis=1) == 1).all()
    assert list(oh.columns[:7]) == ["Patient_ID", "Age", "Male", "Female", "Medicare", "Private", "Medicaid"]  # spreadsheet order


def test_generation_is_deterministic() -> None:
    a, b = generate(500, 7, 0.18), generate(500, 7, 0.18)
    pd.testing.assert_frame_equal(a, b)
    assert not np.array_equal(a["Age"].to_numpy(), generate(500, 8, 0.18)["Age"].to_numpy())
