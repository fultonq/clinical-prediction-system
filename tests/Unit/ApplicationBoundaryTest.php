<?php

declare(strict_types=1);

namespace Tests\Unit;

require_once __DIR__ . '/AssertsTrait.php';

use App\Config\ConfigRepository;
use App\Container\Container;
use App\Contracts\ConfigInterface;
use App\Contracts\ContainerInterface;
use App\Contracts\LoggerInterface;
use App\Foundation\Application;
use App\Http\JsonResponse;
use App\Http\Request;
use App\Http\Router;
use JsonException;

final class ApplicationBoundaryTest
{
    use AssertsTrait;

    /** Regression: request construction (malformed JSON) must be inside the exception boundary. */
    public function testRequestFactoryJsonExceptionMapsTo400(): void
    {
        $payload = $this->run(static function (): Request {
            // Same failure Request::capture() produces for a body such as "{bad json"
            json_decode('{bad json', true, 512, JSON_THROW_ON_ERROR);
            throw new \LogicException('unreachable');
        });

        $this->assertSame('malformed_json', $payload['status'] ?? null);
        $this->assertTrue(!empty($payload['request_id']), 'Expected X-Request-Id correlation id in body.');
    }

    public function testRequestFactoryNonJsonFailureMapsTo500(): void
    {
        $payload = $this->run(static fn (): Request => throw new \RuntimeException('boom'));
        $this->assertSame('internal_server_error', $payload['status'] ?? null);
    }

    public function testPlainRequestStillDispatches(): void
    {
        $payload = $this->run(new Request('GET', '/api/ping'), static fn (Router $r) =>
            $r->get('/api/ping', static fn (): JsonResponse => new JsonResponse(['status' => 'ok'])));
        $this->assertSame('ok', $payload['status'] ?? null);
    }

    /** @return array<string, mixed> */
    private function run(Request|callable $request, ?callable $routes = null): array
    {
        $container = new Container();
        $container->instance(ContainerInterface::class, $container);
        $container->instance(ConfigInterface::class, new ConfigRepository(['app' => ['debug' => false, 'api_key' => '']]));
        $container->instance(LoggerInterface::class, new class implements LoggerInterface {
            public function info(string $message, array $context = []): void {}
            public function warning(string $message, array $context = []): void {}
            public function error(string $message, array $context = []): void {}
        });

        $router = new Router($container);
        if ($routes !== null) {
            $routes($router);
        }

        $saved = $_SERVER;
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_SERVER['REQUEST_URI']    = '/api/predictions';
        try {
            ob_start();
            (new Application($container, $router))->handleHttp($request);
            $out = (string) ob_get_clean();
        } finally {
            $_SERVER = $saved;
        }

        return json_decode($out, true, 512, JSON_THROW_ON_ERROR);
    }
}
