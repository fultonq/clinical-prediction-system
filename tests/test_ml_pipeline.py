from __future__ import annotations

import json
import subprocess
import sys
from pathlib import Path

import pandas as pd
import pytest

PROJECT_ROOT = Path(__file__).resolve().parent.parent
ML_DIR = PROJECT_ROOT / "ml"
sys.path.insert(0, str(ML_DIR))

from generate_data import generate_clinical_data
from machine_learning import ClinicalEnsembleEngine


def test_end_to_end_synthesis_training_and_inference(tmp_path: Path) -> None:
    data_dir = tmp_path / "data"
    gen_summary = generate_clinical_data(output_dir=str(data_dir), n_records=600, seed=123)

    assert gen_summary["records_generated"] == 600
    assert (data_dir / "patients.csv").is_file()
    assert (data_dir / "admissions.csv").is_file()
    assert (data_dir / "admission_diagnoses.csv").is_file()

    # Verify 3NF primary diagnosis integrity
    diag_df = pd.read_csv(data_dir / "admission_diagnoses.csv")
    primary_counts = diag_df[diag_df["is_primary"]].groupby("admission_id").size()
    assert (primary_counts == 1).all()

    # Train PCA/SVD + XGBoost/LightGBM/CatBoost ensemble
    engine = ClinicalEnsembleEngine(data_dir=str(data_dir), random_state=123)
    report = engine.train_and_evaluate()

    assert 0.50 <= report["validation_metrics"]["ensemble"]["roc_auc"] <= 1.0
    assert report["dimensionality_reduction"]["pca_components"] == 4
    assert report["dimensionality_reduction"]["svd_components"] >= 1
    assert (data_dir / "clinical_ensemble_bundle.joblib").is_file()

    # Single & batch inference + local feature attribution
    sample_patient = {
        "patient_id": "PAT-PYTEST-1",
        "age": 76,
        "gender": "F",
        "length_of_stay_days": 9,
        "admission_type": "EMERGENCY",
        "discharge_disposition": "SNF",
        "prior_admissions_count": 3,
        "emergency_visits_count": 2,
        "charlson_comorbidity_index": 6.5,
        "primary_icd10": "I50.9",
        "icd10_codes": ["I50.9", "N18.3"],
    }
    pred = engine.predict(sample_patient)
    assert 0.0 <= pred["ensemble_probability"] <= 1.0
    assert len(pred["top_feature_drivers"]) > 0


def test_cli_bridge_protocol_and_error_handling(tmp_path: Path) -> None:
    bridge_script = ML_DIR / "cli_bridge.py"
    data_dir = tmp_path / "bridge_data"

    # 1. Health check emits strictly valid JSON on STDOUT
    proc = subprocess.run(
        [sys.executable, str(bridge_script), "--action", "health", "--data-dir", str(data_dir)],
        capture_output=True,
        text=True,
        check=False,
    )
    assert proc.returncode == 0
    payload = json.loads(proc.stdout.strip())
    assert payload["status"] == "ok"

    # 2. Malformed STDIN JSON exits non-zero with structured JSON error
    err_proc = subprocess.run(
        [sys.executable, str(bridge_script), "--action", "predict", "--data-dir", str(data_dir)],
        input="{not-valid-json",
        capture_output=True,
        text=True,
        check=False,
    )
    assert err_proc.returncode == 1
    err_payload = json.loads(err_proc.stdout.strip())
    assert err_payload["status"] == "error"
    assert err_payload["error_type"] == "JSONDecodeError"
