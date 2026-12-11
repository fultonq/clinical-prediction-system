<?php
/** @var list<array<string, mixed>> $metrics */
$encodedMetrics = json_encode($metrics, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>DHHS Clinical Prediction System</title>
    <script src="https://cdn.plot.ly/plotly-2.35.2.min.js"></script>
    <style>
        body { font-family: system-ui, -apple-system, sans-serif; margin: 0; background: #0f172a; color: #e2e8f0; }
        header { background: #1e293b; padding: 1rem 2rem; border-bottom: 1px solid #334155; display: flex; justify-content: space-between; align-items: center; }
        .grid { display: grid; grid-template-columns: 1.4fr 1fr; gap: 1.5rem; padding: 1.5rem 2rem; }
        .card { background: #1e293b; border: 1px solid #334155; border-radius: 8px; padding: 1.25rem; }
        label { display: block; font-size: 0.85rem; margin-top: 0.75rem; color: #94a3b8; }
        input, select { width: 100%; padding: 0.5rem; margin-top: 0.25rem; background: #0f172a; border: 1px solid #475569; color: #f8fafc; border-radius: 4px; box-sizing: border-box; }
        button { margin-top: 1rem; padding: 0.6rem 1.2rem; background: #2563eb; color: #fff; border: none; border-radius: 4px; cursor: pointer; font-weight: 600; }
        button.secondary { background: #334155; margin-top: 0; }
        pre { background: #0f172a; padding: 0.75rem; border-radius: 4px; overflow-x: auto; font-size: 0.85rem; }
    </style>
</head>
<body>
<header>
    <div>
        <strong>DHHS Clinical Prediction System</strong> &mdash; 30-Day Readmission Risk Engine
    </div>
    <button class="secondary" id="retrainBtn">Run Full ML Pipeline (SVD/PCA + Boosting)</button>
</header>

<main class="grid">
    <section class="card">
        <h3>30-Day Readmission Rate by Primary ICD-10 Category (3NF CTE Analytics)</h3>
        <div id="cohortChart" style="height: 420px;"></div>
    </section>

    <section class="card">
        <h3>Real-Time Patient Readmission Inference</h3>
        <form id="predictForm">
            <label>Patient ID <input type="text" name="patient_id" value="PAT-90421" required></label>
            <label>Age <input type="number" name="age" value="68" required></label>
            <label>Length of Stay (Days) <input type="number" name="length_of_stay_days" value="6" required></label>
            <label>Prior Admissions (12m) <input type="number" name="prior_admissions_count" value="2" required></label>
            <label>Emergency Visits (6m) <input type="number" name="emergency_visits_count" value="1" required></label>
            <label>Charlson Comorbidity Index <input type="number" step="0.1" name="charlson_comorbidity_index" value="4.5" required></label>
            <label>ICD-10 Codes (comma-separated) <input type="text" name="icd10_codes" value="I50.9,E11.9,N18.3"></label>
            <button type="submit">Score via Python Ensemble</button>
        </form>
        <h4>Model Output (XGBoost / LightGBM / CatBoost)</h4>
        <pre id="predictionOutput">Awaiting inference request...</pre>
    </section>
</main>

<script>
    const cohortData = <?= $encodedMetrics ?>;

    Plotly.newPlot('cohortChart', [{
        x: cohortData.map(r => r.diagnosis_category),
        y: cohortData.map(r => parseFloat(r.readmission_rate_pct)),
        type: 'bar',
        marker: { color: '#38bdf8' }
    }], {
        paper_bgcolor: '#1e293b',
        plot_bgcolor: '#1e293b',
        font: { color: '#e2e8f0' },
        yaxis: { title: '30-Day Readmission (%)' },
        margin: { t: 20, b: 80 }
    });

    document.getElementById('predictForm').addEventListener('submit', async (e) => {
        e.preventDefault();
        const out = document.getElementById('predictionOutput');
        out.textContent = 'Executing Python ML wrapper...';

        const fd = new FormData(e.target);
        const payload = Object.fromEntries(fd.entries());
        payload.icd10_codes = payload.icd10_codes.split(',').map(s => s.trim()).filter(Boolean);

        const res = await fetch('/api/predict', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(payload)
        });
        out.textContent = JSON.stringify(await res.json(), null, 2);
    });

    document.getElementById('retrainBtn').addEventListener('click', async () => {
        const out = document.getElementById('predictionOutput');
        out.textContent = 'Triggering generate_data.py & machine_learning.py...';
        const res = await fetch('/api/pipeline/run', { method: 'POST' });
        out.textContent = JSON.stringify(await res.json(), null, 2);
    });
</script>
</body>
</html>