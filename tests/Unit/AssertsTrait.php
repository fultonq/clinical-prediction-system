<?php

declare(strict_types=1);

namespace Tests\Unit;

use RuntimeException;

/** Tiny assertion helpers for the zero-dependency test runner. */
trait AssertsTrait
{
    protected function assertSame(mixed $expected, mixed $actual, string $message = ''): void
    {
        if ($expected !== $actual) {
            throw new RuntimeException(
                ($message !== '' ? $message . ': ' : '')
                . 'expected ' . var_export($expected, true) . ', got ' . var_export($actual, true)
            );
        }
    }

    protected function assertTrue(bool $condition, string $message = 'Expected condition to be true'): void
    {
        if (!$condition) {
            throw new RuntimeException($message);
        }
    }
}
