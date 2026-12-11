<?php

declare(strict_types=1);

namespace App\DTO;

final readonly class PatientAdmissionDTO
{
    /**
     * @param list<string> $icd10Codes
     */
    public function __construct(
        public string $patientId,
        public int $age,
        public string $gender,
        public int $lengthOfStayDays,
        public int $priorAdmissionsCount,
        public int $emergencyVisitsCount,
        public float $charlsonComorbidityIndex,
        public array $icd10Codes,
        public string $dischargeDisposition
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            patientId: (string) ($data['patient_id'] ?? 'ANON'),
            age: (int) ($data['age'] ?? 0),
            gender: (string) ($data['gender'] ?? 'U'),
            lengthOfStayDays: (int) ($data['length_of_stay_days'] ?? 1),
            priorAdmissionsCount: (int) ($data['prior_admissions_count'] ?? 0),
            emergencyVisitsCount: (int) ($data['emergency_visits_count'] ?? 0),
            charlsonComorbidityIndex: (float) ($data['charlson_comorbidity_index'] ?? 0.0),
            icd10Codes: array_values(array_map('strval', (array) ($data['icd10_codes'] ?? []))),
            dischargeDisposition: (string) ($data['discharge_disposition'] ?? 'HOME')
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toFeaturePayload(): array
    {
        return [
            'patient_id'                 => $this->patientId,
            'age'                        => $this->age,
            'gender'                     => $this->gender,
            'length_of_stay_days'        => $this->lengthOfStayDays,
            'prior_admissions_count'     => $this->priorAdmissionsCount,
            'emergency_visits_count'     => $this->emergencyVisitsCount,
            'charlson_comorbidity_index' => $this->charlsonComorbidityIndex,
            'icd10_codes'                => $this->icd10Codes,
            'discharge_disposition'      => $this->dischargeDisposition,
        ];
    }
}