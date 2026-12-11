<?php
// src/Domain/Entity/Diagnosis.php
declare(strict_types=1);

namespace App\Domain\Entity;

final readonly class Diagnosis
{
    public function __construct(
        public string $icd10Code,
        public int $sequenceNum,
        public bool $isPrimary,
        public string $categoryCode = 'UNK',
        public string $categoryDescription = 'Unspecified Category',
        public string $clinicalDescription = 'Unspecified Diagnosis'
    ) {}
}
