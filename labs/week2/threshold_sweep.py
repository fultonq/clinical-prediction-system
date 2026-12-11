#!/usr/bin/env python3
"""
Week 2 Lab helper: sweep the decision threshold on the SAME validation split the
trainer used (test_size=0.20, stratified, random_state=42) and print the trade-off.

Run from the project root:
    .venv/Scripts/python.exe labs/week2/threshold_sweep.py      (Windows)
    .venv/bin/python3 labs/week2/threshold_sweep.py             (Linux/macOS)

Read-only: it loads the trained bundle; it never retrains or writes files.
"""
from __future__ import annotations

import sys
from pathlib import Path

import numpy as np
import pandas as pd
from sklearn.model_selection import train_test_split

ROOT = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(ROOT / "ml"))

from machine_learning import ClinicalEnsembleEngine  # noqa: E402


def main() -> None:
    engine = ClinicalEnsembleEngine(data_dir=str(ROOT / "data"))
    df = pd.read_csv(ROOT / "data" / "clinical_training_cohort.csv")
    y = df["readmitted_30d"].to_numpy(dtype=int)

    # Must mirror train_and_evaluate() exactly, otherwise "validation" rows leak from training.
    _, val_df, _, y_val = train_test_split(df, y, test_size=0.20, stratify=y, random_state=42)

    bundle = engine._load_bundle()
    X_val = bundle["transformer"].transform(val_df)
    p, _, _, _ = engine._score_matrix(X_val, bundle)

    print(f"validation rows={len(y_val)}  prevalence={y_val.mean():.4f}")
    print(f"{'thr':>5} {'flagged':>8} {'TP':>5} {'FP':>5} {'FN':>5} {'precision':>9} {'recall':>7} {'F1':>6}")
    for thr in np.arange(0.20, 0.71, 0.05):
        pred = p >= thr
        tp = int(((pred) & (y_val == 1)).sum())
        fp = int(((pred) & (y_val == 0)).sum())
        fn = int(((~pred) & (y_val == 1)).sum())
        prec = tp / (tp + fp) if tp + fp else float("nan")
        rec = tp / (tp + fn) if tp + fn else float("nan")
        f1 = 2 * prec * rec / (prec + rec) if prec == prec and rec == rec and prec + rec else float("nan")
        print(f"{thr:5.2f} {int(pred.sum()):8d} {tp:5d} {fp:5d} {fn:5d} {prec:9.3f} {rec:7.3f} {f1:6.3f}")


if __name__ == "__main__":
    main()
