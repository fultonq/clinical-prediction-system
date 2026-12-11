<?php
// src/Domain/Entity/Patient.php
declare(strict_types=1);

namespace App\Domain\Entity;

final readonly class Patient
{
    public function __construct(
        public string $patientId,
        public int $birthYear,
        public string $gender,
        public string $zip3Prefix = '000'
    ) {}

    public function ageAtYear(?int $referenceYear = null): int
    {
        $year = $referenceYear ?? (int) date('Y');
        return max(0, $year - $this->birthYear);
    }
}
