<?php

declare(strict_types=1);

namespace App\Contracts;

interface ResponseInterface
{
    public function statusCode(): int;

    public function send(): void;
}