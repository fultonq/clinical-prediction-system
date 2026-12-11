<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Domain\Entity\Admission;
use App\Domain\Entity\Patient;
use App\Domain\Entity\PredictionRecord;

interface ClinicalRepositoryInterface
{
    /**
     * Atomically upserts Patient, ensures ICD-10 catalog codes exist, inserts Admission,
     * and binds normalized AdmissionDiagnoses rows in 3NF.
     */
    public function persistClinicalEncounter(Patient $patient, Admission $admission): Admission;

    /**
     * Counts historical admissions for a patient prior to a given admit date.
     */
    public function countPriorAdmissions(string $patientId, string $beforeAdmitDate): int;

    /**
     * Persists an immutable ensemble inference record in prediction_audit_logs.
     */
    public function savePredictionRecord(PredictionRecord $record): PredictionRecord;

    /**
     * Executes CTE + LEAD() Window Function query over 3NF tables for cohort KPIs.
     *
     * @return list<array<string, mixed>>
     */
    public function getReadmissionRatesByDiagnosis(int $limit = 15): array;

    /**
     * Computes high-level clinical & predictive analytics KPIs.
     *
     * @return array<string, mixed>
     */
    public function getExecutiveKpis(): array;

    /**
     * Retrieves recent deduplicated prediction audit entries with patient & diagnosis context.
     *
     * @return list<array<string, mixed>>
     */
    public function getRecentPredictions(int $limit = 25): array;

    /**
     * Aggregates prediction counts and mean probabilities across LOW/MODERATE/HIGH/CRITICAL tiers.
     *
     * @return list<array<string, mixed>>
     */
    public function getRiskTierDistribution(): array;

    /**
     * Computes monthly discharge volume and 30-day readmission rate trend using LEAD() windowing.
     *
     * @return list<array<string, mixed>>
     */
    public function getMonthlyReadmissionTrend(int $months = 12): array;

    /**
     * Retrieves longitudinal prediction audit history for a single patient.
     *
     * @return list<array<string, mixed>>
     */
    public function getPredictionsByPatient(string $patientId, int $limit = 50): array;

    /**
     * Overall 30-day readmission rate across all discharges (LEAD() windowing).
     *
     * @return array{total_discharges: int, readmitted_30d_count: int, readmission_rate_pct: float}
     */
    public function getOverallReadmissionRate(): array;

    /**
     * 30-day readmission rate by patient segment.
     *
     * @param string $dimension One of SEGMENT_DIMENSIONS (admission_type, age_band, gender, discharge_disposition)
     * @return list<array<string, mixed>>
     */
    public function getReadmissionRatesBySegment(string $dimension): array;

    public const SEGMENT_DIMENSIONS = ['admission_type', 'age_band', 'gender', 'discharge_disposition'];
}
