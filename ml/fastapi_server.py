#!/usr/bin/env python3
"""
Phase VIII Optional Persistent FastAPI Inference Sidecar.
Keeps the PCA/SVD + XGBoost/LightGBM/CatBoost bundle warm in memory.
"""
from __future__ import annotations

import os
from pathlib import Path
from typing import Any

from fastapi import FastAPI, HTTPException
from pydantic import BaseModel

from machine_learning import ClinicalEnsembleEngine

DATA_DIR = os.getenv("ML_DATA_DIR", str(Path(__file__).resolve().parent.parent / "data"))
app = FastAPI(title="DHHS Clinical Ensemble Inference Service", version="1.0.0")
engine = ClinicalEnsembleEngine(data_dir=DATA_DIR)


class SinglePredictRequest(BaseModel):
    record: dict[str, Any]


class BatchPredictRequest(BaseModel):
    records: list[dict[str, Any]]


@app.get("/health")
def health() -> dict[str, Any]:
    bundle_exists = engine.bundle_path.is_file()
    return {
        "status": "ok" if bundle_exists else "degraded",
        "bundle_loaded": bundle_exists,
        "bundle_path": str(engine.bundle_path),
    }


@app.post("/predict")
def predict(req: SinglePredictRequest) -> dict[str, Any]:
    try:
        return {"status": "ok", "prediction": engine.predict(req.record)}
    except FileNotFoundError as exc:
        raise HTTPException(status_code=503, detail=str(exc)) from exc
    except Exception as exc:
        raise HTTPException(status_code=500, detail=str(exc)) from exc


@app.post("/predict/batch")
def predict_batch(req: BatchPredictRequest) -> dict[str, Any]:
    try:
        preds = engine.predict_batch(req.records)
        return {"status": "ok", "count": len(preds), "predictions": preds}
    except FileNotFoundError as exc:
        raise HTTPException(status_code=503, detail=str(exc)) from exc
    except Exception as exc:
        raise HTTPException(status_code=500, detail=str(exc)) from exc