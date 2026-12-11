<?php

declare(strict_types=1);

namespace App\Domain\Enum;

enum RiskTier: string
{
    case LOW      = 'LOW';
    case MODERATE = 'MODERATE';
    case HIGH     = 'HIGH';
    case CRITICAL = 'CRITICAL';

    public static function fromProbability(float $probability): self
    {
        return match (true) {
            $probability >= 0.75 => self::CRITICAL,
            $probability >= 0.50 => self::HIGH,
            $probability >= 0.25 => self::MODERATE,
            default              => self::LOW,
        };
    }

    public function recommendedProtocol(): string
    {
        return match ($this) {
            self::CRITICAL => 'Immediate Transitional Care Management (TCM) consult, 48-hour nurse home visit, and pharmacist medication reconciliation.',
            self::HIGH     => 'Schedule outpatient primary care follow-up within 5 days and enroll in automated telehealth symptom check-in.',
            self::MODERATE => 'Standard discharge education packet with 14-day outpatient clinic follow-up.',
            self::LOW      => 'Routine discharge instructions and standard 30-day wellness check.',
        };
    }

    public function bootstrapVariant(): string
    {
        return match ($this) {
            self::CRITICAL => 'danger',
            self::HIGH     => 'warning',
            self::MODERATE => 'info',
            self::LOW      => 'success',
        };
    }
}
