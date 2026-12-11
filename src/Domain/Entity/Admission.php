<?php
// src/Domain/Entity/Admission.php
declare(strict_types=1);

namespace App\Domain\Entity;

final readonly class Admission
{
    /**
     * @param list<Diagnosis> $diagnoses
     */
    public function __construct(
        public ?int $admissionId,
        public string $patientId,
        public string $admitDate,
        public string $dischargeDate,
        public int $lengthOfStayDays,
        public string $admissionType,
        public string $dischargeDisposition,
        public int $priorAdmissions12m,
        public int $emergencyVisits6m,
        public float $charlsonComorbidityIndex,
        public array $diagnoses = [],
        public ?string $externalEncounterId = null,
        public ?bool $readmitted30dActual = null
    ) {}

    public function primaryDiagnosisCode(): string
    {
        foreach ($this->diagnoses as $diag) {
            if ($diag->isPrimary) {
                return $diag->icd10Code;
            }
        }
        return $this->diagnoses[0]->icd10Code ?? 'I50.9';
    }
}
