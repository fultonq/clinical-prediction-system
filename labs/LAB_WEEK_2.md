# Lab Week 2 — "Interrogate the Model": Features, Metrics, Explanations, and the PHP↔Python Seam

**Time:** 5 × 75 min · **Deliverable:** `week2_lab_report.md` (tables + short answers) and the threshold memo in Part 6.
**Needs:** the project virtualenv. Use the interpreter named in your `.env` `ML_PYTHON_BIN`:
`.venv/Scripts/python.exe` (Windows) or `.venv/bin/python3` (Linux/macOS). Examples below use `PY` for it.

> **Safety rules for this lab.** The scripts in `labs/week2/` are read-only. **Never** run `ml:train`, `ml:generate` or `/api/pipeline/retrain` against the shared `data/` folder — they overwrite `clinical_ensemble_bundle.joblib`, `model_evaluation.json` and the CSVs. If you must retrain, first `cp -r data data_scratch` and pass `--data-dir data_scratch` to `ml/cli_bridge.py`.
> Loading a `.joblib` file executes code (pickle). Only load bundles you built yourself.

Baseline check: `PY -m pytest -q tests/test_ml_pipeline.py` → **2 passed**; `PY ml/cli_bridge.py --action health --data-dir data` → `"status":"ok"`.

---

## Part 1 — Reproduce the evaluation by hand (Session 1/3, 30 min)
Open `data/model_evaluation.json`. From the ensemble confusion matrix (**TN 3019, FP 533, FN 1225, TP 1023**) compute, then compare with the file:

| Metric | Formula | You get | File says |
|---|---|---|---|
| Accuracy | (TP+TN)/N | 0.697 | 0.6969 |
| Precision | TP/(TP+FP) | 0.657 | 0.6575 |
| Recall | TP/(TP+FN) | 0.455 | 0.4551 |
| F1 | 2PR/(P+R) | 0.538 | 0.5379 |
| Brier baseline (always predict prevalence) | p(1−p), p=0.3875 | 0.237 | — (model: 0.198) |

Questions: (1) Why is accuracy a poor headline metric here? (2) What does a Brier of 0.198 vs 0.237 tell you, and what *can't* it tell you (hint: calibration vs discrimination)? (3) The 3-fold CV AUCs are 0.7337 / 0.7393 / 0.7243 — what do they rule in, and what do they not rule out (leakage)?

## Part 2 — Dimensionality reduction (Session 2, 75 min)
1. Run `PY labs/week2/variance_explorer.py`. **Reference output:**
   ```
    PCA k  cum.var    SVD k  cum.var
        2   0.6092        2   0.1405
        3   0.7705        4   0.2640
        4   0.8626        6   0.3862      ← shipped configuration
        5   0.9408        8   0.5068
        6   0.9873       10   0.6254
   engineered feature count (shipped config): 40
   ICD-10 vocabulary size (multi-hot columns): 20
   ```
2. Answer from the numbers and `ClinicalFeatureTransformer.fit_transform` in `ml/machine_learning.py`:
   - The ICD-10 matrix has only **20** columns; SVD compresses it to 6 and keeps 38.6% of the variance. Is that a defect? What *should* be used to judge whether SVD helps? (Downstream validation AUC, not variance alone.)
   - **Design review.** The final matrix is `np.hstack([num_raw, pca_features, svd_features, cat_features])`: the raw numeric columns **and** their PCA projections are both fed to the boosters. So is this really "dimensionality reduction"? What does it add for tree models (which don't need decorrelated inputs)? Propose an ablation (drop PCA; drop SVD; drop both) and what result would justify keeping each.
   - Where is the scaler/PCA/SVD *fit*, and where is it only *applied*? Show the lines. Why must inference reuse the fitted objects from the bundle?
3. **Optional (use a scratch copy!).** Retrain with `pca_components=3` and compare the validation AUC with 0.733. Record time taken.

## Part 3 — Threshold sweep and capacity (Session 3, 75 min)
1. Run `PY labs/week2/threshold_sweep.py` (reproduces the *same* validation split; at 0.50 it must match the report: TP 1023, FP 533, FN 1225). **Reference output:**

   | thr | flagged | TP | FP | FN | precision | recall | F1 |
   |---|---|---|---|---|---|---|---|
   | 0.20 | 4548 | 2047 | 2501 | 201 | 0.450 | 0.911 | 0.602 |
   | 0.30 | 3339 | 1724 | 1615 | 524 | 0.516 | 0.767 | 0.617 |
   | 0.35 | 2785 | 1546 | 1239 | 702 | 0.555 | 0.688 | 0.614 |
   | 0.40 | 2291 | 1356 | 935 | 892 | 0.592 | 0.603 | 0.597 |
   | 0.50 | 1556 | 1023 | 533 | 1225 | 0.657 | 0.455 | 0.538 |
   | 0.60 | 975 | 712 | 263 | 1536 | 0.730 | 0.317 | 0.442 |
   | 0.70 | 580 | 457 | 123 | 1791 | 0.788 | 0.203 | 0.323 |

2. **Capacity exercise.** The hospital's transitional-care team can enrol **at most 20 % of discharges** (5,800 × 0.20 = 1,160 patients). Which threshold (interpolate between 0.50 and 0.55) matches that capacity? What recall do you get? Now suppose capacity doubles to 40 %: which threshold, and what is the marginal precision of the *extra* patients flagged?
3. **Policy vs. statistics.** `RiskTier::fromProbability` uses 0.25 / 0.50 / 0.75. Use the sweep to estimate: what share of true readmissions fall in each tier? Is "HIGH ≥ 0.50" a sensible care-pathway trigger given the recall? Write the trade-off in two sentences.
4. Why does F1 peak near 0.30 here while accuracy peaks near 0.5? When is F1 the wrong objective?

## Part 4 — Local explanations (Session 4, 75 min)
Run two patients through the real engine. Save as `labs/week2/pA.json` and `pB.json` (your scratch files):
```json
{"record":{"patient_id":"A","age":70,"gender":"M","length_of_stay_days":5,"admission_type":"EMERGENCY",
 "discharge_disposition":"HOME_HEALTH","prior_admissions_count":2,"emergency_visits_count":1,
 "charlson_comorbidity_index":4,"primary_icd10":"I50.9","icd10_codes":["I50.9"]}}
```
(B: young, `ELECTIVE`, `HOME`, 0 prior admissions, 0 ED visits, Charlson 0.5, `E11.9`.)
```bash
PY ml/cli_bridge.py --action predict --data-dir data < labs/week2/pA.json 2>/dev/null
```
`php bin/console.php ml:predict-sample` gives a reference: ensemble 0.5775, top drivers *Prior Admissions (2)* +0.295, *Primary ICD-10 (I50.9)* +0.206, *Charlson (4)* +0.154, *Discharge (HOME_HEALTH)* +0.146, *ED Visits (1)* +0.144.

Questions (read `_explain_single_record`):
1. Each driver = base probability − probability with **one** field set to a baseline value (prior admissions → 0, ED visits → 0, admission type → ELECTIVE, discharge → HOME, ICD-10 → E11.9, Age/LOS/Charlson → cohort median). Does the sum of the listed contributions equal `p − p_baseline`? Why not? (One-at-a-time perturbation ignores interactions.)
2. A field already equal to its baseline is *skipped*. Build patient B so that most fields equal baseline and show how few drivers return. What would a clinician infer from an empty list?
3. The baseline is a *policy choice* ("ELECTIVE, HOME, 0 prior, E11.9"). Change one baseline in a scratch copy of `ml/` and show how the ranking of drivers moves. What does that say about reading drivers as "causes"?
4. Draft the exact wording for the UI tooltip that prevents misuse ("contributes to this model's score…", never "causes readmission").

## Part 5 — The PHP↔Python seam (Session 5, 75 min)
**5a. The protocol.** `cli_bridge.py` must print *exactly one* JSON line on STDOUT. The inference calls are wrapped in `contextlib.redirect_stdout(sys.stderr)`. Work on a **scratch copy** of `ml/*.py` (so nothing in the repo is edited) and call the bridge directly:
```bash
T=$(mktemp -d); cp ml/*.py "$T"/
# Experiment A — stray print INSIDE the model code (runs under the redirect)
sed -i 's|        bundle = self._load_bundle()|        print("STRAY-A"); bundle = self._load_bundle()|' "$T/machine_learning.py"
PY "$T/cli_bridge.py" --action predict --data-dir data < labs/week2/pA.json 2>/dev/null | wc -l      # → 1 line, valid JSON
# Experiment B — stray print OUTSIDE the redirect (in emit_json)
sed -i 's|^def emit_json(payload: dict\[str, Any\], exit_code: int = 0) -> int:|&\n    print("STRAY-B")|' "$T/cli_bridge.py"
PY "$T/cli_bridge.py" --action predict --data-dir data < labs/week2/pA.json 2>/dev/null | head -c 80 # → "STRAY-B" then JSON
```
**Expected:** A is harmless (defense in depth); B corrupts the stream, so `json_decode(trim(stdout))` in `PythonCliInferenceEngine` throws `JsonException`, which is wrapped as `MlEngineException` → **HTTP 502** (`ml_engine_unavailable`). Explain why both protections exist (redirect *and* a strict reader).

**5b. Timeouts.** `ML_TIMEOUT_SECONDS=1 php bin/console.php ml:predict-sample` →
`MlEngineException: Subprocess exceeded timeout of 1 seconds.` (thrown from `ProcOpenProcessRunner::run`). Over HTTP the same exception is mapped to 502. Questions: what happens to the child process when the timeout fires? (Read the runner — is it terminated?) Why is cold model load (~1 s here) the reason `ML_DRIVER=fastapi` exists?

**5c. Deadlock reasoning.** Read `ProcOpenProcessRunner`. Draw the three pipes (stdin/stdout/stderr). Explain precisely why "write all stdin → read all stdout → read all stderr" can deadlock for large batch payloads (250 records) and how `stream_select()` avoids it.

**5d. Driver swap.** Read `bootstrap/app.php` (`InferenceEngineInterface` binding keyed on `ML_DRIVER`) and `ml/fastapi_server.py`. List what must be identical between the two drivers for the PHP side to be unaware of the swap (response shape, `model_version`, error mapping). Write a contract test that any `InferenceEngineInterface` implementation must pass (use the fake in `tests/Unit/ClinicalPredictionServiceTest.php` as the pattern).

**5e. Optional — run the sidecar.** `bin/console.php ml:predict-sample` always builds the CLI engine directly, so compare drivers over HTTP instead: start `PY -m uvicorn ml.fastapi_server:app --port 8001`, then run the PHP dev server twice (`ML_DRIVER=cli` and `ML_DRIVER=fastapi`, with the database running) and time 5 `POST /api/predictions` calls each with `curl -w '%{time_total}\n'`. Report median latency and explain the difference.

## Part 6 — Threshold & governance memo (Session 5 wrap-up, 20 min)
Write a **one-page memo** to a hospital quality committee answering: "Can we use these scores to assign care?" It must contain:
1. What the model is and its honest performance (AUC ≈ 0.73, recall 45 % at 0.50).
2. **Synthetic-data warning** — and the specific evidence: in Week 1 Lab 7 you found the stored 30-day labels barely agree with the admission timeline (≈5.9 % timeline-derived 30-day readmissions vs 38.75 % label prevalence). Explain why that alone blocks clinical use.
3. A recommended threshold *procedure* (capacity-based cut-off from Part 3, re-calibrated periodically) — not a number.
4. Required validation before any real use: local calibration curve, subgroup performance (age, sex, ZIP3), drift monitoring, intended-use statement, human oversight, PHI/HIPAA controls.

---

## Rubric (100 pts)
| Part | Pts |
|---|---|
| 1 Hand-computed metrics + correct reading of Brier/CV | 15 |
| 2 Variance table reproduced; design review of raw+PCA features with a defensible ablation plan | 20 |
| 3 Capacity-based threshold with correct numbers; tier analysis | 20 |
| 4 Explanation limits (non-additivity, baseline dependence) demonstrated | 15 |
| 5 Seam experiments A/B + timeout + deadlock explanation + contract test | 20 |
| 6 Memo: accurate, honest, actionable | 10 |

## Instructor key (short)
- **Part 1:** accuracy 0.6969; precision 0.6575; recall 0.4551; F1 0.5379. Brier baseline 0.2373. CV stability does not exclude leakage (leakage inflates all folds equally).
- **Part 2:** variance numbers are in the reference table. With 20 ICD columns the SVD compression is mild; value must be shown by ablation. Raw + PCA duplication is real (40 engineered features = raw numerics + PCA(4) + SVD(6) + one-hot).
- **Part 3:** 20 % capacity ⇒ ≈ 1,160 flagged ⇒ threshold ≈ 0.57 (between the 0.55 row, 1,253 flagged, and 0.60 row, 975), recall ≈ 0.35. 40 % ⇒ 2,320 flagged ⇒ threshold ≈ 0.40 (2,291 flagged), precision 0.592, recall 0.603. At 20 % the interpolated TP ≈ 822, so marginal precision of the extra ≈ 1,131 patients ≈ (1356−822)/(2291−1160) ≈ 0.47 (accept 0.42–0.52). F1 peaks at 0.30–0.35 (0.617/0.614); accuracy peaks near 0.5 because the classes are 61/39.
- **Part 5a:** experiment A → one JSON line; B → `STRAY-B` precedes the JSON. 5b: check the runner for process termination; the cold start ≈ 1 s. 
- **Part 6:** the label/timeline inconsistency is the key point: the *generator*, not the model, limits validity.

## Cleanup
Delete `labs/week2/pA.json`, `pB.json`, any `data_scratch/`, and scratch ML copies. Confirm the timestamp of `data/clinical_ensemble_bundle.joblib` and `data/model_evaluation.json` is unchanged and `PY -m pytest -q tests/test_ml_pipeline.py` still passes.
