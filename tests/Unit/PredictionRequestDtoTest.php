<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Domain\DTO\PredictionRequestDTO;
use App\Domain\Exception\ClinicalValidationException;
use RuntimeException;

final class PredictionRequestDtoTest
{
    public function testNormalizesValidClinicalPayload(): void
    {
        $dto = PredictionRequestDTO::fromArray([
            'patient_id'                 => 'PAT-9901',
            'age'                        => '68',
            'gender'                     => 'f',
            'length_of_stay_days'        => 5,
            'admission_type'             => 'emergency',
            'discharge_disposition'      => 'home_health',
            'prior_admissions_count'     => 2,
            'emergency_visits_count'     => 1,
            'charlson_comorbidity_index' => 4.25,
            'icd10_codes'                => 'i50.9, E11.9, i50.9',
        ]);

        if ($dto->gender !== 'F' || $dto->icd10Codes !== ['I50.9', 'E11.9']) {
            throw new RuntimeException('DTO failed to normalize gender or deduplicate uppercase ICD-10 codes.');
        }

        $features = $dto->toModelFeatureArray(4);
        if ($features['prior_admissions_count'] !== 4) {
            throw new RuntimeException('Expected historical admission count (4) to override lower request count (2).');
        }
    }

    public function testRejectsInvalidAgeIcd10AndDateOrder(): void
    {
        try {
            PredictionRequestDTO::fromArray([
                'patient_id'     => 'X',
                'age'            => 145,
                'admit_date'     => '2026-10-15',
                'discharge_date' => '2026-10-10',
                'icd10_codes'    => ['INVALID_CODE'],
            ]);
            throw new RuntimeException('Expected ClinicalValidationException for invalid inputs.');
        } catch (ClinicalValidationException $e) {
            $requiredKeys = ['patient_id', 'age', 'discharge_date', 'icd10_codes'];
            foreach ($requiredKeys as $key) {
                if (!array_key_exists($key, $e->errors)) {
                    throw new RuntimeException("Expected validation error key [{$key}] to be reported.");
                }
            }
        }
    }
}
