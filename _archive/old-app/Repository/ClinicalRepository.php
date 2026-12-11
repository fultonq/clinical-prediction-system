<?php

declare(strict_types=1);

namespace App\Repository;

use PDO;

final class ClinicalRepository
{
    public function __construct(private readonly PDO $pdo) {}

    /**
     * Executes CTE + Window Function query over 3NF Patients, Admissions, and Diagnoses tables
     * to compute rolling 30-day hospital readmission rates.
     *
     * @return list<array<string, mixed>>
     */
    public function fetchReadmissionCohortMetrics(): array
    {
        $sql = <<<'SQL'
            WITH OrderedAdmissions AS (
                SELECT
                    a.admission_id,
                    a.patient_id,
                    p.age_group,
                    d.primary_icd10_category,
                    a.admit_date,
                    a.discharge_date,
                    LEAD(a.admit_date) OVER (
                        PARTITION BY a.patient_id
                        ORDER BY a.admit_date ASC
                    ) AS next_admit_date
                FROM admissions a
                INNER JOIN patients p ON p.patient_id = a.patient_id
                LEFT JOIN diagnoses d ON d.admission_id = a.admission_id AND d.is_primary = TRUE
            ),
            ReadmissionFlags AS (
                SELECT
                    primary_icd10_category,
                    COUNT(*) AS total_discharges,
                    SUM(
                        CASE
                            WHEN next_admit_date IS NOT NULL
                             AND (next_admit_date::date - discharge_date::date) <= 30
                            THEN 1 ELSE 0
                        END
                    ) AS readmitted_30d
                FROM OrderedAdmissions
                GROUP BY primary_icd10_category
            )
            SELECT
                COALESCE(primary_icd10_category, 'UNSPECIFIED') AS diagnosis_category,
                total_discharges,
                readmitted_30d,
                ROUND((readmitted_30d::numeric / NULLIF(total_discharges, 0)) * 100, 2) AS readmission_rate_pct
            FROM ReadmissionFlags
            ORDER BY readmission_rate_pct DESC
            LIMIT 12;
        SQL;

        $stmt = $this->pdo->query($sql);
        return $stmt ? $stmt->fetchAll() : [];
    }

    /**
     * Persists an inference audit log entry linked to the 3NF admission record.
     */
    public function logPredictionScore(
        string $patientId,
        float $ensembleProbability,
        string $riskTier,
        array $breakdown
    ): void {
        $sql = <<<'SQL'
            INSERT INTO prediction_audit_log
                (patient_id, ensemble_probability, risk_tier, model_breakdown_json, scored_at)
            VALUES
                (:patient_id, :prob, :tier, :breakdown, CURRENT_TIMESTAMP)
        SQL;

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            ':patient_id' => $patientId,
            ':prob'       => $ensembleProbability,
            ':tier'       => $riskTier,
            ':breakdown'  => json_encode($breakdown, JSON_THROW_ON_ERROR),
        ]);
    }
}