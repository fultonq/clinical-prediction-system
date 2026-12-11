<?php

declare(strict_types=1);

namespace App\Service;

use App\Contracts\DatabaseConnectionInterface;

/**
 * Longitudinal readmission windows (30/60/90 days) derived from each patient's admission timeline.
 *
 * Method (documented so reviewers can reproduce it):
 *  - A discharge is "readmitted within N days" when the same patient's NEXT admission starts 0..N days
 *    after discharge (LEAD over patient_id ordered by admit_date, admission_id).
 *  - Discharges whose N-day follow-up window extends past the data cut-off (latest discharge date in the
 *    data) are EXCLUDED from that window's denominator: their outcome is still unknown (right-censoring).
 *  - This is independent of the stored `readmitted_30d_actual` flag; see dataQualityGap().
 */
final readonly class ReadmissionWindowService
{
    public const WINDOWS = [30, 60, 90];

    public function __construct(private DatabaseConnectionInterface $db) {}

    /**
     * @return array<string, mixed>
     */
    public function summary(): array
    {
        $rows = $this->db->fetchAll(
            <<<'SQL'
            WITH ordered AS (
                SELECT a.discharge_date,
                       LEAD(a.admit_date) OVER (PARTITION BY a.patient_id ORDER BY a.admit_date, a.admission_id) AS next_admit
                FROM admissions a
            ), cutoff AS (SELECT MAX(discharge_date) AS d FROM admissions)
            SELECT w.days,
                   COUNT(*) FILTER (WHERE o.discharge_date <= c.d - w.days) AS eligible,
                   COUNT(*) FILTER (WHERE o.discharge_date <= c.d - w.days
                                      AND o.next_admit - o.discharge_date BETWEEN 0 AND w.days) AS readmitted,
                   COUNT(*) FILTER (WHERE o.discharge_date > c.d - w.days) AS censored,
                   MAX(c.d) AS cutoff_date
            FROM ordered o CROSS JOIN cutoff c
            CROSS JOIN (VALUES (30), (60), (90)) AS w(days)
            GROUP BY w.days
            ORDER BY w.days
            SQL
        );

        $windows = [];
        $cutoff = null;
        foreach ($rows as $row) {
            $eligible = (int) $row['eligible'];
            $readmitted = (int) $row['readmitted'];
            $cutoff = $row['cutoff_date'] ?? $cutoff;
            $windows[] = [
                'days'               => (int) $row['days'],
                'eligible'           => $eligible,
                'readmitted'         => $readmitted,
                'censored_excluded'  => (int) $row['censored'],
                'rate_pct'           => $eligible > 0 ? round($readmitted / $eligible * 100, 2) : 0.0,
            ];
        }

        return [
            'windows'     => $windows,
            'cutoff_date' => $cutoff,
            'method'      => 'Next admission 0..N days after discharge (LEAD over patient timeline); '
                . 'discharges with an open follow-up window are excluded from the denominator.',
        ];
    }

    /**
     * Compares the stored 30-day outcome flag with the timeline-derived 30-day outcome for admissions
     * where both are known. A large gap means the recorded outcomes do not agree with the admission history.
     *
     * @return array{recorded_rate_pct: float, timeline_rate_pct: float, gap_pct_points: float, compared: int}
     */
    public function dataQualityGap(): array
    {
        $row = $this->db->fetchOne(
            <<<'SQL'
            WITH ordered AS (
                SELECT a.readmitted_30d_actual AS recorded, a.discharge_date,
                       LEAD(a.admit_date) OVER (PARTITION BY a.patient_id ORDER BY a.admit_date, a.admission_id) AS next_admit
                FROM admissions a
            ), cutoff AS (SELECT MAX(discharge_date) AS d FROM admissions)
            SELECT COUNT(*) AS compared,
                   AVG(recorded::int)::float * 100 AS recorded_rate,
                   AVG((COALESCE(next_admit - discharge_date BETWEEN 0 AND 30, FALSE))::int)::float * 100 AS timeline_rate
            FROM ordered o CROSS JOIN cutoff c
            WHERE o.recorded IS NOT NULL AND o.discharge_date <= c.d - 30
            SQL
        ) ?? [];

        $recorded = round((float) ($row['recorded_rate'] ?? 0), 2);
        $timeline = round((float) ($row['timeline_rate'] ?? 0), 2);

        return [
            'compared'           => (int) ($row['compared'] ?? 0),
            'recorded_rate_pct'  => $recorded,
            'timeline_rate_pct'  => $timeline,
            'gap_pct_points'     => round(abs($recorded - $timeline), 2),
        ];
    }
}
