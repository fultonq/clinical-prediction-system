<?php
// src/Foundation/Application.php
declare(strict_types=1);

namespace App\Foundation;

use App\Contracts\ConfigInterface;
use App\Contracts\ContainerInterface;
use App\Contracts\LoggerInterface;
use App\Database\DatabaseException;
use App\Domain\Exception\ClinicalValidationException;
use App\Domain\Exception\EntityNotFoundException;
use App\Http\HtmlResponse;
use App\Http\JsonResponse;
use App\Http\Middleware\ApiSecurityMiddleware;
use App\Http\Request;
use App\Http\Router;
use App\ML\Exception\MlEngineException;
use JsonException;
use Throwable;

final readonly class Application
{
    public function __construct(
        private ContainerInterface $container,
        private Router $router
    ) {}

    /**
     * @param Request|callable(): Request $request A Request, or a factory (e.g. Request::capture(...))
     *        so that building the request, which can throw on malformed JSON, is itself
     *        covered by the exception boundary below.
     */
    public function handleHttp(Request|callable $request): void
    {
        $requestId = bin2hex(random_bytes(8));
        $current   = $request instanceof Request ? $request : Request::captureMetadata();

        try {
            if (!$request instanceof Request) {
                $request = $current = $request();
            }

            $request = $current = $request->withRequestId($requestId);

            /** @var ApiSecurityMiddleware $security */
            $security = $this->container->get(ApiSecurityMiddleware::class);
            $blockedResponse = $security->handle($request, $requestId);

            if ($blockedResponse !== null) {
                $blockedResponse->send();
                return;
            }

            $response = $this->router->dispatch($request);
            $response->send();
        } catch (Throwable $e) {
            $this->handleException($current, $e, $requestId);
        }
    }

    public function container(): ContainerInterface
    {
        return $this->container;
    }

    private function handleException(Request $request, Throwable $e, string $requestId): void
    {
        /** @var LoggerInterface $logger */
        $logger = $this->container->get(LoggerInterface::class);

        /** @var ConfigInterface $config */
        $config = $this->container->get(ConfigInterface::class);
        $debug  = (bool) $config->get('app.debug', false);

        [$statusCode, $errorCode, $publicMessage, $details] = $this->classifyException($e, $debug);

        $logContext = [
            'request_id' => $requestId,
            'status'     => $statusCode,
            'error_code' => $errorCode,
            'exception'  => $e::class,
            'file'       => $e->getFile(),
            'line'       => $e->getLine(),
            'method'     => $request->method,
            'path'       => $request->path,
        ];

        if ($e instanceof MlEngineException) {
            $logContext['ml_context'] = $e->context();
        }

        if ($statusCode >= 500) {
            $logger->error($e->getMessage(), $logContext);
        } else {
            $logger->warning($e->getMessage(), $logContext);
        }

        if (!$request->isApiRequest()) {
            $safeMsg = htmlspecialchars($publicMessage, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $safeId  = htmlspecialchars($requestId, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $html = <<<HTML
            <!DOCTYPE html>
            <html lang="en">
            <head><meta charset="UTF-8"><title>Error {$statusCode}</title></head>
            <body style="font-family:system-ui,sans-serif;padding:2rem;background:#f8fafc;color:#0f172a;">
                <h2>DHHS Clinical Prediction System &mdash; HTTP {$statusCode}</h2>
                <p>{$safeMsg}</p>
                <p><small>Correlation ID: <code>{$safeId}</code></small></p>
            </body>
            </html>
            HTML;
            (new HtmlResponse($html, $statusCode, ['X-Request-Id' => $requestId]))->send();
            return;
        }

        $payload = [
            'status'     => $errorCode,
            'message'    => $publicMessage,
            'request_id' => $requestId,
        ];

        if ($details !== []) {
            $payload['errors'] = $details;
        }

        if ($debug) {
            $payload['debug'] = [
                'exception' => $e::class,
                'raw'       => $e->getMessage(),
                'file'      => $e->getFile(),
                'line'      => $e->getLine(),
            ];
        }

        (new JsonResponse($payload, $statusCode, ['X-Request-Id' => $requestId]))->send();
    }

    /**
     * Maps domain and infrastructure exceptions to deterministic HTTP status codes.
     *
     * @return array{0: int, 1: string, 2: string, 3: array<string, string>}
     */
    private function classifyException(Throwable $e, bool $debug): array
    {
        return match (true) {
            $e instanceof JsonException => [
                400,
                'malformed_json',
                'Request body contains invalid JSON syntax.',
                [],
            ],
            $e instanceof ClinicalValidationException => [
                422,
                'validation_error',
                $e->getMessage(),
                $e->errors,
            ],
            $e instanceof EntityNotFoundException => [
                404,
                'not_found',
                $e->getMessage(),
                [],
            ],
            $e instanceof MlEngineException => [
                502,
                'ml_engine_unavailable',
                $debug ? $e->getMessage() : 'Clinical ML inference engine failed to process the request.',
                [],
            ],
            $e instanceof DatabaseException => [
                503,
                'database_unavailable',
                $debug ? $e->getMessage() : 'Clinical database service is temporarily unavailable.',
                [],
            ],
            default => [
                500,
                'internal_server_error',
                $debug ? $e->getMessage() : 'An unexpected internal server error occurred.',
                [],
            ],
        };
    }

    private function renderUnhandledException(Request $request, Throwable $e): JsonResponse
    {
        /** @var LoggerInterface $logger */
        $logger = $this->container->get(LoggerInterface::class);
        $logger->error($e->getMessage(), [
            'exception' => $e::class,
            'file'      => $e->getFile(),
            'line'      => $e->getLine(),
            'path'      => $request->path,
        ]);

        /** @var ConfigInterface $config */
        $config = $this->container->get(ConfigInterface::class);
        $debug  = (bool) $config->get('app.debug', false);

        $payload = [
            'status'  => 'error',
            'message' => $debug ? $e->getMessage() : 'An unexpected server error occurred.',
        ];

        if ($debug) {
            $payload['exception'] = $e::class;
            $payload['trace']     = explode("\n", $e->getTraceAsString());
        }

        return new JsonResponse($payload, 500);
    }
}
