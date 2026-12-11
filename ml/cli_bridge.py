#!/usr/bin/env python3
"""
DHHS Clinical Prediction System — Python CLI IPC Bridge.

Protocol:
  - Reads optional JSON payload from STDIN.
  - Routes all diagnostics, library logs, and stray print() calls to STDERR.
  - Emits exactly one JSON object to STDOUT before exiting.
"""
from __future__ import annotations

import argparse
import contextlib
import importlib
import json
import os
import sys
import time
import traceback
from pathlib import Path
from typing import Any

os.environ["PYTHONWARNINGS"] = "ignore"

ML_DIR = Path(__file__).resolve().parent
if str(ML_DIR) not in sys.path:
    sys.path.insert(0, str(ML_DIR))


def emit_json(payload: dict[str, Any], exit_code: int = 0) -> int:
    sys.stdout.write(json.dumps(payload, separators=(",", ":"), default=str) + "\n")
    sys.stdout.flush()
    return exit_code


def check_health(data_dir: Path) -> dict[str, Any]:
    required_modules = [
        "numpy",
        "pandas",
        "scipy",
        "sklearn",
        "xgboost",
        "lightgbm",
        "catboost",
    ]
    versions: dict[str, str] = {}
    missing: list[str] = []

    for mod_name in required_modules:
        try:
            mod = importlib.import_module(mod_name)
            versions[mod_name] = getattr(mod, "__version__", "installed")
        except ImportError:
            missing.append(mod_name)

    model_artifacts = sorted(p.name for p in data_dir.glob("*.pkl")) + sorted(
        p.name for p in data_dir.glob("*.joblib")
    )

    return {
        "status": "ok" if not missing else "degraded",
        "python_version": sys.version.split()[0],
        "packages": versions,
        "missing_packages": missing,
        "data_dir": str(data_dir),
        "model_artifacts": model_artifacts,
    }


def run_generate(data_dir: Path, rows: int) -> dict[str, Any]:
    # Redirect any print() output from generate_data.py to STDERR
    with contextlib.redirect_stdout(sys.stderr):
        import generate_data

        if hasattr(generate_data, "generate_clinical_data"):
            result = generate_data.generate_clinical_data(output_dir=str(data_dir), n_records=rows)
        elif hasattr(generate_data, "main"):
            result = generate_data.main()
        else:
            raise AttributeError(
                "ml/generate_data.py must expose generate_clinical_data(output_dir, n_records) or main()."
            )

    return {
        "status": "ok",
        "action": "generate",
        "rows_requested": rows,
        "details": result if isinstance(result, dict) else {"completed": True},
    }


def run_train(data_dir: Path) -> dict[str, Any]:
    with contextlib.redirect_stdout(sys.stderr):
        import machine_learning

        if hasattr(machine_learning, "ClinicalEnsembleEngine"):
            engine = machine_learning.ClinicalEnsembleEngine(data_dir=str(data_dir))
            metrics = engine.train_and_evaluate()
        elif hasattr(machine_learning, "train_pipeline"):
            metrics = machine_learning.train_pipeline(data_dir=str(data_dir))
        elif hasattr(machine_learning, "main"):
            metrics = machine_learning.main()
        else:
            raise AttributeError(
                "ml/machine_learning.py must expose ClinicalEnsembleEngine, train_pipeline(), or main()."
            )

    return {
        "status": "ok",
        "action": "train",
        "metrics": metrics if isinstance(metrics, dict) else {"completed": True},
    }


def run_predict(data_dir: Path, payload: dict[str, Any], is_batch: bool) -> dict[str, Any]:
    with contextlib.redirect_stdout(sys.stderr):
        import machine_learning

        if not hasattr(machine_learning, "ClinicalEnsembleEngine"):
            raise AttributeError(
                "ml/machine_learning.py must expose ClinicalEnsembleEngine with predict() / predict_batch()."
            )

        engine = machine_learning.ClinicalEnsembleEngine(data_dir=str(data_dir))

        if is_batch:
            records = payload.get("records", [])
            if not isinstance(records, list):
                raise ValueError("'records' must be a JSON list for predict_batch.")
            predictions = engine.predict_batch(records)
            return {
                "status": "ok",
                "action": "predict_batch",
                "count": len(predictions),
                "predictions": predictions,
            }

        record = payload.get("record")
        if not isinstance(record, dict):
            raise ValueError("'record' must be a JSON object for predict.")
        prediction = engine.predict(record)
        return {
            "status": "ok",
            "action": "predict",
            "prediction": prediction,
        }


def main() -> int:
    parser = argparse.ArgumentParser(description="DHHS Clinical ML IPC Bridge")
    parser.add_argument(
        "--action",
        required=True,
        choices=["health", "generate", "train", "predict", "predict_batch"],
    )
    parser.add_argument("--data-dir", required=True, help="Path to data/ artifact directory")
    parser.add_argument("--rows", type=int, default=29000, help="Synthetic row count for generate")
    args = parser.parse_args()

    started = time.perf_counter()
    data_dir = Path(args.data_dir).resolve()
    data_dir.mkdir(parents=True, exist_ok=True)

    try:
        stdin_raw = sys.stdin.read().strip() if not sys.stdin.isatty() else ""
        payload: dict[str, Any] = json.loads(stdin_raw) if stdin_raw else {}

        if args.action == "health":
            out = check_health(data_dir)
        elif args.action == "generate":
            out = run_generate(data_dir, args.rows)
        elif args.action == "train":
            out = run_train(data_dir)
        elif args.action == "predict":
            out = run_predict(data_dir, payload, is_batch=False)
        elif args.action == "predict_batch":
            out = run_predict(data_dir, payload, is_batch=True)
        else:
            raise ValueError(f"Unsupported action: {args.action}")

        out["python_elapsed_ms"] = round((time.perf_counter() - started) * 1000, 2)
        return emit_json(out, 0)

    except Exception as exc:
        sys.stderr.write(traceback.format_exc() + "\n")
        sys.stderr.flush()
        return emit_json(
            {
                "status": "error",
                "action": args.action,
                "error_type": type(exc).__name__,
                "message": str(exc),
                "python_elapsed_ms": round((time.perf_counter() - started) * 1000, 2),
            },
            1,
        )


if __name__ == "__main__":
    sys.exit(main())
