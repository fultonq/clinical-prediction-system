<?php

declare(strict_types=1);

namespace App\Http\Controller;

use App\Http\JsonResponse;
use App\Http\Request;
use App\Service\SystemAlertService;

/** Public, non-sensitive notification feed for the dashboard bell. Admin-only alerts live under /api/admin/alerts. */
final readonly class AlertController
{
    public function __construct(private SystemAlertService $alerts) {}

    public function index(Request $request): JsonResponse
    {
        return new JsonResponse($this->alerts->collect(false), 200, ['Cache-Control' => 'no-store']);
    }
}
