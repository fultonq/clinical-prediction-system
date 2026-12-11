<?php

declare(strict_types=1);

namespace App\Repository;

use App\Contracts\ClinicalRepositoryInterface;
use App\Contracts\DatabaseConnectionInterface;
use App\Domain\Entity\Admission;
use App\Domain\Entity\Diagnosis;
use App\Domain\Entity\Patient;
use App\Domain\Entity\PredictionRecord;

final readonly class PostgresClinicalRepository implements ClinicalRepositoryInterface
{
    public function __construct(
        private DatabaseConnectionInterface $db
    ) {}

    public function persistClinicalEncounter(Patient $patient, Admission $admission): Admission
    {
        return $this->db->transactional(function (DatabaseConnectionInterface $conn) use ($patient, $admission): Admission {
            // 1. Upsert Patient master record
            $conn->execute(
                <<<'SQL'
                INSERT INTO patients (patient_id, birth_year, gender, zip3_prefix, updated_at)
                VALUES (:patient_id, :birth_year, :gender, :zip3_prefix, NOW())
                ON CONFLICT (patient_id) DO UPDATE SET
                    birth_year  = EXCLUDED.birth_year,
                    gender      = EXCLUDED.gender,
                    zip3_prefix = EXCLUDED.zip3_prefix,
                    updated_at  = NOW()
                SQL,
                [
                    ':patient_id'  => $patient->patientId,
                    ':birth_year'  => $patient->birthYear,
                    ':gender'      => $patient->gender,
                    ':zip3_prefix' => $patient->zip3Prefix,
                ]
            );

            // 2. Insert Admission encounter
            $row = $conn->fetchOne(
                <<<'SQL'
                INSERT INTO admissions (
                    external_encounter_id,
                    patient_id,
                    admit_date,
                    discharge_date,
                    length_of_stay_days,
                    admission_type,
                    discharge_disposition,
                    prior_admissions_12m,
                    emergency_visits_6m,
                    charlson_comorbidity_index,
                    readmitted_30d_actual
                ) VALUES (
                    :external_encounter_id,
                    :patient_id,
                    :admit_date,
                    :discharge_date,
                    :los,
                    :admission_type,
                    :discharge_disposition,
                    :prior_admissions,
                    :ed_visits,
                    :charlson,
                    :readmitted_actual
                )
                RETURNING admission_id
                SQL,
                [
                    ':external_encounter_id' => $admission->externalEncounterId,
                    ':patient_id'            => $patient->patientId,
                    ':admit_date'            => $admission->admitDate,
                    ':discharge_date'        => $admission->dischargeDate,
                    ':los'                   => $admission->lengthOfStayDays,
                    ':admission_type'        => $admission->admissionType,
                    ':discharge_disposition' => $admission->dischargeDisposition,
                    ':prior_admissions'      => $admission->priorAdmissions12m,
                    ':ed_visits'             => $admission->emergencyVisits6m,
                    ':charlson'              => $admission->charlsonComorbidityIndex,
                    ':readmitted_actual'     => $admission->readmitted30dActual,
                ]
            );

            $admissionId = (int) ($row['admission_id'] ?? 0);

            // 3. Ensure ICD-10 catalog entry exists & insert 3NF junction rows
            foreach ($admission->diagnoses as $diag) {
                $categoryCode = explode('.', $diag->icd10Code)[0];

                $conn->execute(
                    <<<'SQL'
                    INSERT INTO icd10_catalog (icd10_code, category_code, category_description, clinical_description)
                    VALUES (:code, :cat_code, :cat_desc, :clin_desc)
                    ON CONFLICT (icd10_code) DO NOTHING
                    SQL,
                    [
                        ':code'      => $diag->icd10Code,
                        ':cat_code'  => $categoryCode,
                        ':cat_desc'  => $diag->categoryDescription !== 'Unspecified Category'
                            ? $diag->categoryDescription
                            : "ICD-10 Group {$categoryCode}",
                        ':clin_desc' => $diag->clinicalDescription,
                    ]
                );

                $conn->execute(
                    <<<'SQL'
                    INSERT INTO admission_diagnoses (admission_id, icd10_code, sequence_num, is_primary)
                    VALUES (:admission_id, :icd10_code, :sequence_num, :is_primary)
                    ON CONFLICT (admission_id, icd10_code) DO UPDATE SET
                        sequence_num = EXCLUDED.sequence_num,
                        is_primary   = EXCLUDED.is_primary
                    SQL,
                    [
                        ':admission_id' => $admissionId,
                        ':icd10_code'   => $diag->icd10Code,
                        ':sequence_num' => $diag->sequenceNum,
                        ':is_primary'   => $diag->isPrimary ? 'true' : 'false',
                    ]
                );
            }

            return new Admission(
                admissionId: $admissionId,
                patientId: $admission->patientId,
                admitDate: $admission->admitDate,
                dischargeDate: $admission->dischargeDate,
                lengthOfStayDays: $admission->lengthOfStayDays,
                admissionType: $admission->admissionType,
                dischargeDisposition: $admission->dischargeDisposition,
                priorAdmissions12m: $admission->priorAdmissions12m,
                emergencyVisits6m: $admission->emergencyVisits6m,
                charlsonComorbidityIndex: $admission->charlsonComorbidityIndex,
                diagnoses: $admission->diagnoses,
                externalEncounterId: $admission->externalEncounterId,
                readmitted30dActual: $admission->readmitted30dActual
            );
        });
    }

    public function countPriorAdmissions(string $patientId, string $beforeAdmitDate): int
    {
        $row = $this->db->fetchOne(
            <<<'SQL'
            SELECT COUNT(*) AS cnt
            FROM admissions
            WHERE patient_id = :patient_id
              AND admit_date < :before_admit_date
            SQL,
            [
                ':patient_id'         => $patientId,
                ':before_admit_date'  => $beforeAdmitDate,
            ]
        );

        return (int) ($row['cnt'] ?? 0);
    }

    public function savePredictionRecord(PredictionRecord $record): PredictionRecord
    {
        $driversJson = json_encode($record->topFeatureDrivers, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);

        $row = $this->db->fetchOne(
            <<<'SQL'
            INSERT INTO prediction_audit_logs (
                admission_id,
                patient_id,
                ensemble_probability,
                risk_tier,
                xgboost_probability,
                lightgbm_probability,
                catboost_probability,
                top_feature_drivers,
                model_version
            ) VALUES (
                :admission_id,
                :patient_id,
                :ensemble_prob,
                :risk_tier,
                :xgb_prob,
                :lgb_prob,
                :cat_prob,
                CAST(:drivers AS jsonb),
                :model_version
            )
            RETURNING prediction_id, scored_at
            SQL,
            [
                ':admission_id'  => $record->admissionId,
                ':patient_id'    => $record->patientId,
                ':ensemble_prob' => $record->ensembleProbability,
                ':risk_tier'     => $record->riskTier->value,
                ':xgb_prob'      => $record->xgboostProbability,
                ':lgb_prob'      => $record->lightgbmProbability,
                ':cat_prob'      => $record->catboostProbability,
                ':drivers'       => $driversJson,
                ':model_version' => $record->modelVersion,
            ]
        );

        return new PredictionRecord(
            predictionId: (int) ($row['prediction_id'] ?? 0),
            admissionId: $record->admissionId,
            patientId: $record->patientId,
            ensembleProbability: $record->ensembleProbability,
            riskTier: $record->riskTier,
            xgboostProbability: $record->xgboostProbability,
            lightgbmProbability: $record->lightgbmProbability,
            catboostProbability: $record->catboostProbability,
            topFeatureDrivers: $record->topFeatureDrivers,
            modelVersion: $record->modelVersion,
            scoredAt: (string) ($row['scored_at'] ?? gmdate('c'))
        );
    }

    public function getReadmissionRatesByDiagnosis(int $limit = 15): array
    {
        return $this->db->fetchAll(
            <<<'SQL'
            WITH OrderedEncounters AS (
                SELECT
                    a.admission_id,
                    a.patient_id,
                    a.admit_date,
                    a.discharge_date,
                    a.length_of_stay_days,
                    ic.category_code,
                    ic.category_description,
                    a.readmitted_30d_actual,
                    LEAD(a.admit_date) OVER (
                        PARTITION BY a.patient_id
                        ORDER BY a.admit_date ASC, a.admission_id ASC
                    ) AS next_admit_date
                FROM admissions a
                INNER JOIN admission_diagnoses ad
                    ON ad.admission_id = a.admission_id AND ad.is_primary = TRUE
                INNER JOIN icd10_catalog ic
                    ON ic.icd10_code = ad.icd10_code
            ),
            CohortAggregation AS (
                SELECT
                    category_code,
                    category_description,
                    COUNT(*) AS total_discharges,
                    ROUND(AVG(length_of_stay_days)::numeric, 2) AS avg_los_days,
                    SUM(
                        CASE WHEN COALESCE(readmitted_30d_actual, next_admit_date IS NOT NULL AND (next_admit_date - discharge_date) BETWEEN 0 AND 30) THEN 1 ELSE 0 END
                    ) AS readmitted_30d_count
                FROM OrderedEncounters
                GROUP BY category_code, category_description
            )
            SELECT
                category_code,
                category_description,
                total_discharges,
                avg_los_days,
                readmitted_30d_count,
                ROUND((readmitted_30d_count::numeric / NULLIF(total_discharges, 0)) * 100, 2) AS readmission_rate_pct,
                DENSE_RANK() OVER (
                    ORDER BY (readmitted_30d_count::numeric / NULLIF(total_discharges, 0)) DESC
                ) AS risk_rank
            FROM CohortAggregation
            ORDER BY readmission_rate_pct DESC, total_discharges DESC
            LIMIT :limit
            SQL,
            [':limit' => max(1, min(100, $limit))]
        );
    }

    public function getExecutiveKpis(): array
    {
        $encounterStats = $this->db->fetchOne(
            <<<'SQL'
            SELECT
                COUNT(DISTINCT patient_id) AS total_patients,
                COUNT(*) AS total_admissions,
                ROUND(AVG(length_of_stay_days)::numeric, 2) AS avg_length_of_stay,
                ROUND(AVG(charlson_comorbidity_index)::numeric, 2) AS avg_charlson_index
            FROM admissions
            SQL
        ) ?? [];

        $predictionStats = $this->db->fetchOne(
            <<<'SQL'
            SELECT
                COUNT(*) AS total_predictions,
                ROUND(AVG(ensemble_probability)::numeric, 4) AS mean_predicted_risk,
                SUM(CASE WHEN risk_tier IN ('HIGH', 'CRITICAL') THEN 1 ELSE 0 END) AS high_risk_count
            FROM prediction_audit_logs
            SQL
        ) ?? [];

        return [
            'total_patients'      => (int) ($encounterStats['total_patients'] ?? 0),
            'total_admissions'    => (int) ($encounterStats['total_admissions'] ?? 0),
            'avg_length_of_stay'  => (float) ($encounterStats['avg_length_of_stay'] ?? 0.0),
            'avg_charlson_index'  => (float) ($encounterStats['avg_charlson_index'] ?? 0.0),
            'total_predictions'   => (int) ($predictionStats['total_predictions'] ?? 0),
            'mean_predicted_risk' => (float) ($predictionStats['mean_predicted_risk'] ?? 0.0),
            'high_risk_count'     => (int) ($predictionStats['high_risk_count'] ?? 0),
        ];
    }

    public function getRecentPredictions(int $limit = 25): array
    {
        $rows = $this->db->fetchAll(
            <<<'SQL'
            SELECT
                pal.prediction_id,
                pal.admission_id,
                pal.patient_id,
                pal.ensemble_probability,
                pal.risk_tier,
                pal.xgboost_probability,
                pal.lightgbm_probability,
                pal.catboost_probability,
                pal.top_feature_drivers,
                pal.model_version,
                pal.scored_at,
                ad.icd10_code AS primary_icd10,
                ic.category_description
            FROM prediction_audit_logs pal
            LEFT JOIN admission_diagnoses ad
                ON ad.admission_id = pal.admission_id AND ad.is_primary = TRUE
            LEFT JOIN icd10_catalog ic
                ON ic.icd10_code = ad.icd10_code
            ORDER BY pal.scored_at DESC, pal.prediction_id DESC
            LIMIT :limit
            SQL,
            [':limit' => max(1, min(200, $limit))]
        );

        foreach ($rows as &$row) {
            if (is_string($row['top_feature_drivers'] ?? null)) {
                $row['top_feature_drivers'] = json_decode($row['top_feature_drivers'], true) ?: [];
            }
        }
        unset($row);

        return $rows;
    }

    public function getRiskTierDistribution(): array
    {
        return $this->db->fetchAll(
            <<<'SQL'
            SELECT
                risk_tier,
                COUNT(*) AS prediction_count,
                ROUND(AVG(ensemble_probability)::numeric, 4) AS avg_probability,
                MIN(ensemble_probability) AS min_probability,
                MAX(ensemble_probability) AS max_probability
            FROM prediction_audit_logs
            GROUP BY risk_tier
            ORDER BY CASE risk_tier
                WHEN 'CRITICAL' THEN 1
                WHEN 'HIGH' THEN 2
                WHEN 'MODERATE' THEN 3
                ELSE 4
            END
            SQL
        );
    }

    public function getMonthlyReadmissionTrend(int $months = 12): array
    {
        return $this->db->fetchAll(
            <<<'SQL'
            WITH EncounterSequence AS (
                SELECT
                    a.admission_id,
                    a.patient_id,
                    a.admit_date,
                    a.discharge_date,
                    DATE_TRUNC('month', a.discharge_date)::date AS discharge_month,
                    a.readmitted_30d_actual,
                    LEAD(a.admit_date) OVER (
                        PARTITION BY a.patient_id
                        ORDER BY a.admit_date ASC, a.admission_id ASC
                    ) AS next_admit_date
                FROM admissions a
            )
            SELECT
                TO_CHAR(discharge_month, 'YYYY-MM') AS month_label,
                COUNT(*) AS total_discharges,
                SUM(
                    CASE WHEN COALESCE(readmitted_30d_actual, next_admit_date IS NOT NULL AND (next_admit_date - discharge_date) BETWEEN 0 AND 30) THEN 1 ELSE 0 END
                ) AS readmitted_30d,
                ROUND(
                    (SUM(
                        CASE WHEN COALESCE(readmitted_30d_actual, next_admit_date IS NOT NULL AND (next_admit_date - discharge_date) BETWEEN 0 AND 30) THEN 1 ELSE 0 END
                    )::numeric / NULLIF(COUNT(*), 0)) * 100,
                    2
                ) AS readmission_rate_pct
            FROM EncounterSequence
            GROUP BY discharge_month
            ORDER BY discharge_month DESC
            LIMIT :months
            SQL,
            [':months' => max(1, min(36, $months))]
        );
    }

    public function getPredictionsByPatient(string $patientId, int $limit = 50): array
    {
        $rows = $this->db->fetchAll(
            <<<'SQL'
            SELECT
                pal.prediction_id,
                pal.admission_id,
                pal.patient_id,
                pal.ensemble_probability,
                pal.risk_tier,
                pal.xgboost_probability,
                pal.lightgbm_probability,
                pal.catboost_probability,
                pal.top_feature_drivers,
                pal.model_version,
                pal.scored_at,
                a.admit_date,
                a.discharge_date,
                a.length_of_stay_days,
                a.discharge_disposition,
                ad.icd10_code AS primary_icd10,
                ic.category_description
            FROM prediction_audit_logs pal
            INNER JOIN admissions a
                ON a.admission_id = pal.admission_id
            LEFT JOIN admission_diagnoses ad
                ON ad.admission_id = pal.admission_id AND ad.is_primary = TRUE
            LEFT JOIN icd10_catalog ic
                ON ic.icd10_code = ad.icd10_code
            WHERE pal.patient_id = :patient_id
            ORDER BY pal.scored_at DESC, pal.prediction_id DESC
            LIMIT :limit
            SQL,
            [
                ':patient_id' => $patientId,
                ':limit'      => max(1, min(200, $limit)),
            ]
        );

        foreach ($rows as &$row) {
            if (is_string($row['top_feature_drivers'] ?? null)) {
                $row['top_feature_drivers'] = json_decode($row['top_feature_drivers'], true) ?: [];
            }
        }
        unset($row);

        return $rows;
    }


    public function getOverallReadmissionRate(): array
    {
        $row = $this->db->fetchOne(
            <<<'SQL'
            WITH Ordered AS (
                SELECT
                    a.discharge_date,
                    a.readmitted_30d_actual,
                    LEAD(a.admit_date) OVER (
                        PARTITION BY a.patient_id
                        ORDER BY a.admit_date ASC, a.admission_id ASC
                    ) AS next_admit_date
                FROM admissions a
            )
            SELECT
                COUNT(*) AS total_discharges,
                COALESCE(SUM(CASE WHEN COALESCE(readmitted_30d_actual, next_admit_date IS NOT NULL AND (next_admit_date - discharge_date) BETWEEN 0 AND 30) THEN 1 ELSE 0 END), 0) AS readmitted_30d_count
            FROM Ordered
            SQL
        ) ?? [];

        $total = (int) ($row['total_discharges'] ?? 0);
        $readmitted = (int) ($row['readmitted_30d_count'] ?? 0);

        return [
            'total_discharges'     => $total,
            'readmitted_30d_count' => $readmitted,
            'readmission_rate_pct' => $total > 0 ? round($readmitted / $total * 100, 2) : 0.0,
        ];
    }

    public function getReadmissionRatesBySegment(string $dimension): array
    {
        // Whitelisted SQL expressions only: the dimension name is never interpolated from user input.
        $expression = match ($dimension) {
            'admission_type'        => 'a.admission_type',
            'gender'                => 'p.gender',
            'discharge_disposition' => 'a.discharge_disposition',
            'age_band'              => "CASE
                    WHEN (EXTRACT(YEAR FROM a.admit_date)::int - p.birth_year) < 18 THEN 'Under 18'
                    WHEN (EXTRACT(YEAR FROM a.admit_date)::int - p.birth_year) < 45 THEN '18-44'
                    WHEN (EXTRACT(YEAR FROM a.admit_date)::int - p.birth_year) < 65 THEN '45-64'
                    WHEN (EXTRACT(YEAR FROM a.admit_date)::int - p.birth_year) < 80 THEN '65-79'
                    ELSE '80+' END",
            default => throw new \InvalidArgumentException("Unsupported segment dimension: {$dimension}"),
        };

        return $this->db->fetchAll(
            <<<SQL
            WITH Ordered AS (
                SELECT
                    {$expression} AS segment,
                    a.discharge_date,
                    a.length_of_stay_days,
                    a.readmitted_30d_actual,
                    LEAD(a.admit_date) OVER (
                        PARTITION BY a.patient_id
                        ORDER BY a.admit_date ASC, a.admission_id ASC
                    ) AS next_admit_date
                FROM admissions a
                INNER JOIN patients p ON p.patient_id = a.patient_id
            )
            SELECT
                segment,
                COUNT(*) AS total_discharges,
                ROUND(AVG(length_of_stay_days)::numeric, 2) AS avg_los_days,
                SUM(CASE WHEN COALESCE(readmitted_30d_actual, next_admit_date IS NOT NULL AND (next_admit_date - discharge_date) BETWEEN 0 AND 30) THEN 1 ELSE 0 END) AS readmitted_30d_count,
                ROUND(
                    SUM(CASE WHEN COALESCE(readmitted_30d_actual, next_admit_date IS NOT NULL AND (next_admit_date - discharge_date) BETWEEN 0 AND 30) THEN 1 ELSE 0 END)::numeric / NULLIF(COUNT(*), 0) * 100, 2
                ) AS readmission_rate_pct
            FROM Ordered
            GROUP BY segment
            ORDER BY segment
            SQL
        );
    }
}
