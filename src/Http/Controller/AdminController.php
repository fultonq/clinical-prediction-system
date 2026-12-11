<?php

declare(strict_types=1);

namespace App\Http\Controller;

use App\Contracts\ConfigInterface;
use App\Contracts\LoggerInterface;
use App\Contracts\PipelineOrchestratorInterface;
use App\Contracts\ResponseInterface;
use App\Http\HtmlResponse;
use App\Http\JsonResponse;
use App\Http\Middleware\AdminAccessGuard;
use App\Http\Request;
use App\ML\Exception\MlEngineException;
use App\Service\AdminOverviewService;
use App\Service\SystemAlertService;
use App\View\ViewRenderer;

/**
 * Admin console. Every action passes AdminAccessGuard first, GET included, and every state-changing
 * action is written to the application log together with the request ID.
 */
final readonly class AdminController
{
    public function __construct(
        private AdminAccessGuard $guard,
        private AdminOverviewService $overview,
        private SystemAlertService $alerts,
        private PipelineOrchestratorInterface $orchestrator,
        private ViewRenderer $view,
        private ConfigInterface $config,
        private LoggerInterface $logger
    ) {}

    // ---- HTML ---------------------------------------------------------------------------------

    public function page(Request $request): ResponseInterface
    {
        $denied = $this->denyHtml($request);
        if ($denied !== null) {
            return $denied;
        }

        return new HtmlResponse($this->view->render('admin', [
            'appName' => (string) $this->config->get('app.name', 'DHHS Clinical Prediction System'),
            'appEnv'  => (string) $this->config->get('app.env', 'production'),
            'usesKey' => $this->guard->usesKey(),
        ]), 200, ['Cache-Control' => 'no-store']);
    }

    public function login(Request $request): ResponseInterface
    {
        if (!$this->guard->usesKey()) {
            return $this->denyHtml($request) ?? new HtmlResponse('', 303, ['Location' => '/admin']);
        }

        $candidate = trim((string) ($request->body['admin_key'] ?? ''));
        if (!$this->guard->verifyKey($candidate)) {
            $this->logger->warning('Admin login rejected.', [
                'request_id' => $request->requestId,
                'remote'     => $request->remoteAddr,
            ]);

            return new HtmlResponse($this->loginPage(true), 401, ['Cache-Control' => 'no-store']);
        }

        $this->logger->info('Admin login succeeded.', ['request_id' => $request->requestId, 'remote' => $request->remoteAddr]);
        $secure = ($request->headers['x-forwarded-proto'] ?? '') === 'https';

        return new HtmlResponse('', 303, [
            'Location'   => '/admin',
            'Set-Cookie' => $this->guard->sessionCookie($secure),
        ]);
    }

    public function logout(Request $request): ResponseInterface
    {
        $this->logger->info('Admin logout.', ['request_id' => $request->requestId]);

        return new HtmlResponse('', 303, ['Location' => '/admin', 'Set-Cookie' => $this->guard->expiredCookie()]);
    }

    // ---- JSON ---------------------------------------------------------------------------------

    public function overview(Request $request): ResponseInterface
    {
        return $this->denyJson($request) ?? $this->json($this->overview->overview());
    }

    public function alerts(Request $request): ResponseInterface
    {
        return $this->denyJson($request) ?? $this->json($this->alerts->collect(true));
    }

    public function logs(Request $request): ResponseInterface
    {
        $denied = $this->denyJson($request);
        if ($denied !== null) {
            return $denied;
        }

        $level = strtoupper((string) ($request->query['level'] ?? ''));
        if (!in_array($level, ['', 'ERROR', 'WARNING', 'INFO'], true)) {
            $level = '';
        }

        return $this->json($this->overview->logs($level, (int) ($request->query['limit'] ?? 100)));
    }

    public function retrain(Request $request): ResponseInterface
    {
        $denied = $this->denyJson($request);
        if ($denied !== null) {
            return $denied;
        }

        if (($request->body['confirm'] ?? '') !== 'RETRAIN') {
            return new JsonResponse([
                'status'     => 'confirmation_required',
                'message'    => 'Retraining overwrites the deployed model and training data. Send {"confirm":"RETRAIN"} to proceed.',
                'request_id' => $request->requestId,
            ], 422);
        }

        $rows = max(500, min(100000, (int) ($request->body['rows'] ?? 29000)));
        $this->logger->warning('admin.retrain started', ['request_id' => $request->requestId, 'rows' => $rows, 'remote' => $request->remoteAddr]);

        try {
            $generation = $this->orchestrator->generateSyntheticData($rows);
            $training   = $this->orchestrator->trainEnsembleModels();
        } catch (MlEngineException $e) {
            $this->logger->error('admin.retrain failed', ['request_id' => $request->requestId, 'error' => $e->getMessage()]);

            return new JsonResponse(['status' => 'ml_engine_error', 'message' => 'Retraining failed. See the system log.', 'request_id' => $request->requestId], 502);
        }

        $this->logger->warning('admin.retrain completed', ['request_id' => $request->requestId, 'rows' => $rows]);

        return new JsonResponse(['status' => 'success', 'generation' => $generation, 'training' => $training, 'request_id' => $request->requestId]);
    }

    // ---- helpers ------------------------------------------------------------------------------

    /** @param array<string, mixed> $payload */
    private function json(array $payload): JsonResponse
    {
        return new JsonResponse($payload, 200, ['Cache-Control' => 'no-store']);
    }

    private function denyJson(Request $request): ?JsonResponse
    {
        return match ($this->guard->decide($request)) {
            AdminAccessGuard::ALLOWED => null,
            AdminAccessGuard::UNAUTHENTICATED => new JsonResponse([
                'status' => 'unauthorized', 'message' => 'Admin authentication required.', 'request_id' => $request->requestId,
            ], 401),
            default => new JsonResponse([
                'status' => 'admin_disabled',
                'message' => 'The admin console is disabled. Set API_AUTH_KEY, or use APP_ENV=local from this machine.',
                'request_id' => $request->requestId,
            ], 403),
        };
    }

    private function denyHtml(Request $request): ?HtmlResponse
    {
        return match ($this->guard->decide($request)) {
            AdminAccessGuard::ALLOWED => null,
            AdminAccessGuard::UNAUTHENTICATED => new HtmlResponse($this->loginPage(false), 401, ['Cache-Control' => 'no-store']),
            default => new HtmlResponse($this->view->render('admin_denied', [
                'appName' => (string) $this->config->get('app.name', ''),
            ]), 403, ['Cache-Control' => 'no-store']),
        };
    }

    private function loginPage(bool $failed): string
    {
        return $this->view->render('admin_login', [
            'appName' => (string) $this->config->get('app.name', ''),
            'failed'  => $failed,
        ]);
    }
}
