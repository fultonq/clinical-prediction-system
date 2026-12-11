#!/usr/bin/env bash
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
PROJECT_ROOT="$(dirname "$SCRIPT_DIR")"
PYTHON_BIN="${ML_PYTHON_BIN:-$PROJECT_ROOT/.venv/bin/python3}"
ROWS="${1:-29000}"

echo "[1/4] Applying 3NF PostgreSQL Schema..."
php "$PROJECT_ROOT/bin/console.php" db:migrate

echo "[2/4] Synthesizing ${ROWS} DHHS Clinical Records..."
"$PYTHON_BIN" "$SCRIPT_DIR/cli_bridge.py" \
    --action generate \
    --data-dir "$PROJECT_ROOT/data" \
    --rows "$ROWS"

echo "[3/4] Training PCA + TruncatedSVD + XGBoost/LightGBM/CatBoost Ensemble..."
"$PYTHON_BIN" "$SCRIPT_DIR/cli_bridge.py" \
    --action train \
    --data-dir "$PROJECT_ROOT/data"

echo "[4/4] Verifying End-to-End PHP -> Python -> PostgreSQL Inference..."
php "$PROJECT_ROOT/bin/console.php" predict:e2e

echo "Pipeline completed successfully."