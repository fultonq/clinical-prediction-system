#!/usr/bin/env python3
"""
Week 2 Lab helper: how much variance do PCA(k) and TruncatedSVD(k) capture?
Fits ONLY the feature transformer (no boosters), on the training split, so it runs in seconds
and never touches data/clinical_ensemble_bundle.joblib.

    .venv/Scripts/python.exe labs/week2/variance_explorer.py          (Windows)
    .venv/bin/python3 labs/week2/variance_explorer.py                 (Linux/macOS)
"""
from __future__ import annotations

import sys
from pathlib import Path

import numpy as np
import pandas as pd
from sklearn.model_selection import train_test_split

ROOT = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(ROOT / "ml"))

from machine_learning import ClinicalFeatureTransformer  # noqa: E402


def main() -> None:
    df = pd.read_csv(ROOT / "data" / "clinical_training_cohort.csv")
    y = df["readmitted_30d"].to_numpy(dtype=int)
    train_df, _, _, _ = train_test_split(df, y, test_size=0.20, stratify=y, random_state=42)

    print(f"{'PCA k':>6} {'cum.var':>8}   {'SVD k':>6} {'cum.var':>8}")
    for k_pca, k_svd in [(2, 2), (3, 4), (4, 6), (5, 8), (6, 10)]:
        t = ClinicalFeatureTransformer(pca_components=k_pca, svd_components=k_svd, random_state=42)
        t.fit_transform(train_df)
        print(f"{k_pca:6d} {float(np.sum(t.pca.explained_variance_ratio_)):8.4f}   "
              f"{k_svd:6d} {float(np.sum(t.svd.explained_variance_ratio_)):8.4f}")

    t = ClinicalFeatureTransformer(pca_components=4, svd_components=6, random_state=42)
    X = t.fit_transform(train_df)
    print(f"\nengineered feature count (shipped config): {X.shape[1]}")
    print("ICD-10 vocabulary size (multi-hot columns):", len(t.mlb.classes_))


if __name__ == "__main__":
    main()
