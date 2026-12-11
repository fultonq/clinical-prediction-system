<?php

declare(strict_types=1);

namespace App\Http;

use App\Contracts\ContainerInterface;
use App\Contracts\ResponseInterface;

final class Router
{
    /** @var list<array{method: string, pattern: string, regex: string, handler: array{0: class-string, 1: string}|callable}> */
    private array $routes = [];

    public function __construct(
        private readonly ContainerInterface $container
    ) {}

    /** @param array{0: class-string, 1: string}|callable $handler */
    public function get(string $pattern, array|callable $handler): void
    {
        $this->addRoute('GET', $pattern, $handler);
    }

    /** @param array{0: class-string, 1: string}|callable $handler */
    public function post(string $pattern, array|callable $handler): void
    {
        $this->addRoute('POST', $pattern, $handler);
    }

    /** @param array{0: class-string, 1: string}|callable $handler */
    public function addRoute(string $method, string $pattern, array|callable $handler): void
    {
        $normalized = $pattern !== '/' ? rtrim($pattern, '/') : '/';
        $regex = preg_replace('/\{([a-zA-Z_][a-zA-Z0-9_]*)\}/', '(?P<$1>[^/]+)', $normalized);
        $regex = '#^' . $regex . '$#';

        $this->routes[] = [
            'method'  => strtoupper($method),
            'pattern' => $normalized,
            'regex'   => $regex,
            'handler' => $handler,
        ];
    }

    public function dispatch(Request $request): ResponseInterface
    {
        foreach ($this->routes as $route) {
            if ($route['method'] !== $request->method) {
                continue;
            }

            if (preg_match($route['regex'], $request->path, $matches) !== 1) {
                continue;
            }

            $params = array_filter(
                $matches,
                static fn (int|string $key): bool => is_string($key),
                ARRAY_FILTER_USE_KEY
            );

            $enrichedRequest = $request->withRouteParams($params);
            return $this->invokeHandler($route['handler'], $enrichedRequest);
        }

        return new JsonResponse([
            'status'  => 'error',
            'message' => "No route matched [{$request->method} {$request->path}].",
        ], 404);
    }

    /**
     * @param array{0: class-string, 1: string}|callable $handler
     */
    private function invokeHandler(array|callable $handler, Request $request): ResponseInterface
    {
        if (is_array($handler)) {
            [$controllerClass, $method] = $handler;
            $controller = $this->container->get($controllerClass);
            /** @var ResponseInterface $response */
            $response = $controller->{$method}($request);
            return $response;
        }

        /** @var ResponseInterface $response */
        $response = $handler($request);
        return $response;
    }
}
