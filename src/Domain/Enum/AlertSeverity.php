<?php

declare(strict_types=1);

namespace App\Domain\Enum;

/** Severity of a system/data notification. Higher rank() = more urgent. */
enum AlertSeverity: string
{
    case CRITICAL = 'critical';
    case WARNING  = 'warning';
    case INFO     = 'info';
    case SUCCESS  = 'success';

    public function rank(): int
    {
        return match ($this) {
            self::CRITICAL => 3,
            self::WARNING  => 2,
            self::INFO     => 1,
            self::SUCCESS  => 0,
        };
    }

    public function bootstrapVariant(): string
    {
        return match ($this) {
            self::CRITICAL => 'danger',
            self::WARNING  => 'warning',
            self::INFO     => 'info',
            self::SUCCESS  => 'success',
        };
    }
}
