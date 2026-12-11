#!/usr/bin/env python3
"""
Phase V — DHHS Clinical Readmission Ensemble Engine.

Combines:
  - Feature Engineering: Domain utilization/acuity ratios + OneHotEncoder
  - Dimensionality Reduction: PCA (continuous clinical metrics) & TruncatedSVD (ICD-10 multi-hot matrix)
  - Gradient Boosting Ensemble: XGBoost + LightGBM + CatBoost soft-voting classifier
  - Evaluation & Explainability: ROC-AUC, PR-AUC, Brier score, 3-fold CV, and per-patient top feature drivers
"""
from __future__ import annotations

import argparse
import json
import os
import warnings
from pathlib import Path
from typing import Any

os.environ["PYTHONWARNINGS"] = "ignore"
warnings.filterwarnings("ignore")

import joblib
import numpy as np
import pandas as pd
from catboost import CatBoostClassifier
from lightgbm import LGBMClassifier
from sklearn.decomposition import PCA, TruncatedSVD
from sklearn.metrics import (
    accuracy_score,
    average_precision_score,
    brier_score_loss,
    confusion_matrix,
    f1_score,
    precision_score,
    recall_score,
    roc_auc_score,
)
from sklearn.model_selection import StratifiedKFold, train_test_split
from sklearn.preprocessing import MultiLabelBinarizer, OneHotEncoder, StandardScaler
from xgboost import XGBClassifier

MODEL_VERSION = "dhhs-ensemble-pca-svd-v1.0"

NUMERIC_BASE_COLS = [
    "age",
    "length_of_stay_days",
    "prior_admissions_count",
    "emergency_visits_count",
    "charlson_comorbidity_index",
    "diagnosis_count",
    "utilization_velocity",
    "acuity_per_los_day",
]

CATEGORICAL_COLS = [
    "gender",
    "admission_type",
    "discharge_disposition",
    "primary_icd10",
]


class ClinicalFeatureTransformer:
    """
    Stateful clinical preprocessor combining domain interaction ratios,
    standardized PCA, multi-label ICD-10 TruncatedSVD, and One-Hot Encoding.
    """

    def __init__(self, pca_components: int = 4, svd_components: int = 6, random_state: int = 42) -> None:
        self.pca_components = pca_components
        self.svd_components = svd_components
        self.random_state = random_state

        self.scaler = StandardScaler()
        self.pca = PCA(n_components=pca_components, random_state=random_state)
        self.mlb = MultiLabelBinarizer()
        self.svd = TruncatedSVD(n_components=svd_components, random_state=random_state)
        self.ohe = OneHotEncoder(handle_unknown="ignore", sparse_output=False)

        self.feature_names_: list[str] = []
        self.baseline_reference_: dict[str, Any] = {}

    @staticmethod
    def _augment_dataframe(df: pd.DataFrame) -> pd.DataFrame:
        work = df.copy()
        def numeric(col: str, default: float) -> pd.Series:
            # Missing columns must yield a full-length Series, not a scalar.
            series = work[col] if col in work.columns else pd.Series(default, index=work.index)
            return pd.to_numeric(series, errors="coerce").fillna(default).astype(float)

        work["age"] = numeric("age", 60.0)
        work["length_of_stay_days"] = numeric("length_of_stay_days", 3.0)
        work["prior_admissions_count"] = numeric("prior_admissions_count", 0.0)
        work["emergency_visits_count"] = numeric("emergency_visits_count", 0.0)
        work["charlson_comorbidity_index"] = numeric("charlson_comorbidity_index", 0.0)
        work["diagnosis_count"] = numeric("diagnosis_count", 1.0)

        # Clinical utilization & acuity interaction features
        work["utilization_velocity"] = work["prior_admissions_count"] + 0.5 * work["emergency_visits_count"]
        work["acuity_per_los_day"] = work["charlson_comorbidity_index"] / (work["length_of_stay_days"] + 1.0)

        for col in CATEGORICAL_COLS:
            source = work[col] if col in work.columns else pd.Series("UNKNOWN", index=work.index)
            work[col] = source.fillna("UNKNOWN").astype(str).str.upper()

        return work

    @staticmethod
    def _extract_icd10_lists(df: pd.DataFrame) -> list[list[str]]:
        if "icd10_codes" in df.columns:
            return [
                [str(c).upper() for c in codes] if isinstance(codes, list) else [str(codes).upper()]
                for codes in df["icd10_codes"]
            ]
        if "icd10_codes_json" in df.columns:
            parsed: list[list[str]] = []
            for raw in df["icd10_codes_json"]:
                try:
                    items = json.loads(raw) if isinstance(raw, str) else []
                    parsed.append([str(c).upper() for c in items] or ["I50.9"])
                except json.JSONDecodeError:
                    parsed.append(["I50.9"])
            return parsed
        return [[str(c).upper()] for c in df.get("primary_icd10", ["I50.9"] * len(df))]

    def fit_transform(self, df: pd.DataFrame) -> np.ndarray:
        work = self._augment_dataframe(df)
        icd_lists = self._extract_icd10_lists(work)

        # Store cohort medians/modes for local baseline explainability
        self.baseline_reference_ = {
            "age": float(work["age"].median()),
            "length_of_stay_days": float(work["length_of_stay_days"].median()),
            "prior_admissions_count": 0.0,
            "emergency_visits_count": 0.0,
            "charlson_comorbidity_index": float(work["charlson_comorbidity_index"].median()),
            "diagnosis_count": 1.0,
            "gender": str(work["gender"].mode().iloc[0]),
            "admission_type": "ELECTIVE",
            "discharge_disposition": "HOME",
            "primary_icd10": "E11.9",
            "icd10_codes": ["E11.9"],
        }

        num_raw = work[NUMERIC_BASE_COLS].to_numpy(dtype=np.float64)
        num_scaled = self.scaler.fit_transform(num_raw)

        actual_pca = min(self.pca_components, num_scaled.shape[1])
        self.pca = PCA(n_components=actual_pca, random_state=self.random_state)
        pca_features = self.pca.fit_transform(num_scaled)

        icd_binary = self.mlb.fit_transform(icd_lists)
        actual_svd = max(1, min(self.svd_components, icd_binary.shape[1] - 1))
        self.svd = TruncatedSVD(n_components=actual_svd, random_state=self.random_state)
        svd_features = self.svd.fit_transform(icd_binary)

        cat_features = self.ohe.fit_transform(work[CATEGORICAL_COLS])

        self.feature_names_ = (
            list(NUMERIC_BASE_COLS)
            + [f"pca_acuity_{i + 1}" for i in range(actual_pca)]
            + [f"svd_icd10_{i + 1}" for i in range(actual_svd)]
            + list(self.ohe.get_feature_names_out(CATEGORICAL_COLS))
        )

        return np.hstack([num_raw, pca_features, svd_features, cat_features])

    def transform(self, df: pd.DataFrame) -> np.ndarray:
        work = self._augment_dataframe(df)
        icd_lists = self._extract_icd10_lists(work)

        num_raw = work[NUMERIC_BASE_COLS].to_numpy(dtype=np.float64)
        num_scaled = self.scaler.transform(num_raw)
        pca_features = self.pca.transform(num_scaled)

        icd_binary = self.mlb.transform(icd_lists)
        svd_features = self.svd.transform(icd_binary)

        cat_features = self.ohe.transform(work[CATEGORICAL_COLS])

        return np.hstack([num_raw, pca_features, svd_features, cat_features])


class ClinicalEnsembleEngine:
    """
    Production ML Engine orchestrating PCA/SVD dimensionality reduction,
    XGBoost + LightGBM + CatBoost training, cross-validated evaluation,
    and real-time risk inference with feature driver attribution.
    """

    ENSEMBLE_WEIGHTS = {
        "xgboost": 0.35,
        "lightgbm": 0.35,
        "catboost": 0.30,
    }

    def __init__(self, data_dir: str = "../data", random_state: int = 42) -> None:
        self.data_dir = Path(data_dir).resolve()
        self.data_dir.mkdir(parents=True, exist_ok=True)
        self.random_state = random_state

        self.cohort_csv_path = self.data_dir / "clinical_training_cohort.csv"
        self.bundle_path = self.data_dir / "clinical_ensemble_bundle.joblib"
        self.evaluation_path = self.data_dir / "model_evaluation.json"

        self._bundle: dict[str, Any] | None = None

    def _build_base_models(self) -> tuple[XGBClassifier, LGBMClassifier, CatBoostClassifier]:
        xgb = XGBClassifier(
            n_estimators=260,
            max_depth=5,
            learning_rate=0.05,
            subsample=0.85,
            colsample_bytree=0.85,
            reg_lambda=1.5,
            eval_metric="logloss",
            random_state=self.random_state,
            n_jobs=4,
        )

        lgb = LGBMClassifier(
            n_estimators=260,
            num_leaves=31,
            learning_rate=0.05,
            subsample_for_bin=50000,
            subsample=0.85,
            colsample_bytree=0.85,
            reg_lambda=1.5,
            random_state=self.random_state,
            n_jobs=4,
            verbose=-1,
        )

        cat = CatBoostClassifier(
            iterations=320,
            depth=6,
            learning_rate=0.05,
            l2_leaf_reg=3.0,
            random_seed=self.random_state,
            thread_count=4,
            verbose=0,
            allow_writing_files=False,
        )

        return xgb, lgb, cat

    @staticmethod
    def _compute_binary_metrics(y_true: np.ndarray, y_prob: np.ndarray, threshold: float = 0.50) -> dict[str, Any]:
        y_pred = (y_prob >= threshold).astype(int)
        tn, fp, fn, tp = confusion_matrix(y_true, y_pred).ravel()

        return {
            "roc_auc": round(float(roc_auc_score(y_true, y_prob)), 4),
            "pr_auc": round(float(average_precision_score(y_true, y_prob)), 4),
            "brier_score": round(float(brier_score_loss(y_true, y_prob)), 4),
            "accuracy": round(float(accuracy_score(y_true, y_pred)), 4),
            "precision": round(float(precision_score(y_true, y_pred, zero_division=0)), 4),
            "recall": round(float(recall_score(y_true, y_pred, zero_division=0)), 4),
            "f1_score": round(float(f1_score(y_true, y_pred, zero_division=0)), 4),
            "confusion_matrix": {
                "tn": int(tn),
                "fp": int(fp),
                "fn": int(fn),
                "tp": int(tp),
            },
        }

    def train_and_evaluate(self) -> dict[str, Any]:
        if not self.cohort_csv_path.is_file():
            from generate_data import generate_clinical_data

            generate_clinical_data(output_dir=str(self.data_dir), n_records=29000, seed=self.random_state)

        df = pd.read_csv(self.cohort_csv_path)
        y = df["readmitted_30d"].to_numpy(dtype=int)

        train_df, val_df, y_train, y_val = train_test_split(
            df,
            y,
            test_size=0.20,
            stratify=y,
            random_state=self.random_state,
        )

        transformer = ClinicalFeatureTransformer(
            pca_components=4,
            svd_components=6,
            random_state=self.random_state,
        )
        X_train = transformer.fit_transform(train_df)
        X_val = transformer.transform(val_df)

        xgb, lgb, cat = self._build_base_models()
        xgb.fit(X_train, y_train)
        lgb.fit(X_train, y_train)
        cat.fit(X_train, y_train)

        p_xgb = xgb.predict_proba(X_val)[:, 1]
        p_lgb = lgb.predict_proba(X_val)[:, 1]
        p_cat = cat.predict_proba(X_val)[:, 1]

        w = self.ENSEMBLE_WEIGHTS
        p_ens = w["xgboost"] * p_xgb + w["lightgbm"] * p_lgb + w["catboost"] * p_cat

        # 3-Fold Stratified Cross-Validation on full matrix for robustness reporting
        full_transformer = ClinicalFeatureTransformer(pca_components=4, svd_components=6, random_state=self.random_state)
        X_full = full_transformer.fit_transform(df)
        skf = StratifiedKFold(n_splits=3, shuffle=True, random_state=self.random_state)
        cv_aucs: list[float] = []

        for tr_idx, te_idx in skf.split(X_full, y):
            m_xgb, m_lgb, m_cat = self._build_base_models()
            m_xgb.fit(X_full[tr_idx], y[tr_idx])
            m_lgb.fit(X_full[tr_idx], y[tr_idx])
            m_cat.fit(X_full[tr_idx], y[tr_idx])

            fold_prob = (
                w["xgboost"] * m_xgb.predict_proba(X_full[te_idx])[:, 1]
                + w["lightgbm"] * m_lgb.predict_proba(X_full[te_idx])[:, 1]
                + w["catboost"] * m_cat.predict_proba(X_full[te_idx])[:, 1]
            )
            cv_aucs.append(float(roc_auc_score(y[te_idx], fold_prob)))

        # Aggregate normalized feature importances across all 3 gradient boosters
        raw_imp = (
            w["xgboost"] * xgb.feature_importances_
            + w["lightgbm"] * (lgb.feature_importances_ / max(1.0, float(lgb.feature_importances_.sum())))
            + w["catboost"] * (cat.get_feature_importance() / max(1.0, float(cat.get_feature_importance().sum())))
        )
        top_global_indices = np.argsort(raw_imp)[::-1][:12]
        global_feature_importance = [
            {
                "feature": transformer.feature_names_[int(idx)],
                "importance": round(float(raw_imp[int(idx)]), 4),
            }
            for idx in top_global_indices
        ]

        evaluation_report: dict[str, Any] = {
            "model_version": MODEL_VERSION,
            "dataset_summary": {
                "total_records": int(len(df)),
                "train_records": int(len(train_df)),
                "validation_records": int(len(val_df)),
                "readmission_prevalence": round(float(y.mean()), 4),
                "engineered_feature_count": int(X_train.shape[1]),
            },
            "dimensionality_reduction": {
                "pca_components": int(transformer.pca.n_components_),
                "pca_explained_variance_ratio": [
                    round(float(v), 4) for v in transformer.pca.explained_variance_ratio_
                ],
                "pca_cumulative_variance": round(float(transformer.pca.explained_variance_ratio_.sum()), 4),
                "svd_components": int(transformer.svd.n_components),
                "svd_explained_variance_ratio": [
                    round(float(v), 4) for v in transformer.svd.explained_variance_ratio_
                ],
                "svd_cumulative_variance": round(float(transformer.svd.explained_variance_ratio_.sum()), 4),
            },
            "ensemble_weights": self.ENSEMBLE_WEIGHTS,
            "cross_validation_3fold": {
                "mean_roc_auc": round(float(np.mean(cv_aucs)), 4),
                "std_roc_auc": round(float(np.std(cv_aucs)), 4),
                "fold_roc_aucs": [round(v, 4) for v in cv_aucs],
            },
            "validation_metrics": {
                "ensemble": self._compute_binary_metrics(y_val, p_ens),
                "xgboost": self._compute_binary_metrics(y_val, p_xgb),
                "lightgbm": self._compute_binary_metrics(y_val, p_lgb),
                "catboost": self._compute_binary_metrics(y_val, p_cat),
            },
            "global_feature_importance": global_feature_importance,
        }

        bundle = {
            "model_version": MODEL_VERSION,
            "transformer": transformer,
            "xgboost": xgb,
            "lightgbm": lgb,
            "catboost": cat,
            "weights": self.ENSEMBLE_WEIGHTS,
            "evaluation": evaluation_report,
        }

        joblib.dump(bundle, self.bundle_path)
        self.evaluation_path.write_text(json.dumps(evaluation_report, indent=2), encoding="utf-8")
        self._bundle = bundle

        return evaluation_report

    def _load_bundle(self) -> dict[str, Any]:
        if self._bundle is not None:
            return self._bundle
        if not self.bundle_path.is_file():
            raise FileNotFoundError(
                f"Trained ensemble bundle not found at {self.bundle_path}. Run training first (--action train)."
            )
        self._bundle = joblib.load(self.bundle_path)
        return self._bundle

    def _score_matrix(self, X: np.ndarray, bundle: dict[str, Any]) -> tuple[np.ndarray, np.ndarray, np.ndarray, np.ndarray]:
        p_xgb = bundle["xgboost"].predict_proba(X)[:, 1]
        p_lgb = bundle["lightgbm"].predict_proba(X)[:, 1]
        p_cat = bundle["catboost"].predict_proba(X)[:, 1]
        w = bundle["weights"]
        p_ens = w["xgboost"] * p_xgb + w["lightgbm"] * p_lgb + w["catboost"] * p_cat
        return p_ens, p_xgb, p_lgb, p_cat

    def _explain_single_record(
        self,
        record: dict[str, Any],
        base_prob: float,
        bundle: dict[str, Any],
    ) -> list[dict[str, Any]]:
        """
        Computes local clinical feature attributions by comparing the patient's
        predicted risk against cohort-healthy baseline values for each clinical input.
        """
        transformer: ClinicalFeatureTransformer = bundle["transformer"]
        ref = transformer.baseline_reference_

        perturbation_candidates: list[tuple[str, str, Any]] = [
            ("prior_admissions_count", f"Prior Admissions ({record.get('prior_admissions_count', 0)})", ref["prior_admissions_count"]),
            ("charlson_comorbidity_index", f"Charlson Index ({record.get('charlson_comorbidity_index', 0.0)})", ref["charlson_comorbidity_index"]),
            ("emergency_visits_count", f"ED Visits 6m ({record.get('emergency_visits_count', 0)})", ref["emergency_visits_count"]),
            ("length_of_stay_days", f"Length of Stay ({record.get('length_of_stay_days', 1)}d)", ref["length_of_stay_days"]),
            ("age", f"Patient Age ({record.get('age', 60)}y)", ref["age"]),
            ("discharge_disposition", f"Discharge ({record.get('discharge_disposition', 'HOME')})", ref["discharge_disposition"]),
            ("admission_type", f"Admission ({record.get('admission_type', 'EMERGENCY')})", ref["admission_type"]),
            ("primary_icd10", f"Primary ICD-10 ({record.get('primary_icd10', 'I50.9')})", ref["primary_icd10"]),
        ]

        perturbed_rows: list[dict[str, Any]] = []
        labels: list[str] = []

        for field, label, baseline_val in perturbation_candidates:
            if record.get(field) == baseline_val:
                continue
            clone = dict(record)
            clone[field] = baseline_val
            if field == "primary_icd10":
                clone["icd10_codes"] = [baseline_val]
            perturbed_rows.append(clone)
            labels.append(label)

        if not perturbed_rows:
            return []

        X_pert = transformer.transform(pd.DataFrame(perturbed_rows))
        pert_probs, _, _, _ = self._score_matrix(X_pert, bundle)

        drivers: list[dict[str, Any]] = []
        for idx, label in enumerate(labels):
            delta = float(base_prob - pert_probs[idx])
            drivers.append({
                "feature": label,
                "contribution": round(delta, 4),
            })

        drivers.sort(key=lambda item: abs(item["contribution"]), reverse=True)
        return drivers[:5]

    def predict(self, record: dict[str, Any]) -> dict[str, Any]:
        results = self.predict_batch([record])
        return results[0]

    def predict_batch(self, records: list[dict[str, Any]]) -> list[dict[str, Any]]:
        if not records:
            return []

        bundle = self._load_bundle()
        transformer: ClinicalFeatureTransformer = bundle["transformer"]

        df = pd.DataFrame(records)
        X = transformer.transform(df)
        p_ens, p_xgb, p_lgb, p_cat = self._score_matrix(X, bundle)

        outputs: list[dict[str, Any]] = []
        for i, rec in enumerate(records):
            ens_val = float(p_ens[i])
            drivers = self._explain_single_record(rec, ens_val, bundle)

            outputs.append({
                "patient_id": str(rec.get("patient_id", "UNKNOWN")),
                "ensemble_probability": round(ens_val, 4),
                "xgboost_probability": round(float(p_xgb[i]), 4),
                "lightgbm_probability": round(float(p_lgb[i]), 4),
                "catboost_probability": round(float(p_cat[i]), 4),
                "top_feature_drivers": drivers,
                "model_version": str(bundle.get("model_version", MODEL_VERSION)),
            })

        return outputs


def train_pipeline(data_dir: str = "../data") -> dict[str, Any]:
    engine = ClinicalEnsembleEngine(data_dir=data_dir)
    return engine.train_and_evaluate()


def main() -> dict[str, Any]:
    parser = argparse.ArgumentParser(description="Train and evaluate DHHS Clinical Ensemble")
    parser.add_argument("--data-dir", default="../data", help="Directory containing training data and artifacts")
    args = parser.parse_args()
    return train_pipeline(data_dir=args.data_dir)


if __name__ == "__main__":
    report = main()
    print(json.dumps(report, indent=2))