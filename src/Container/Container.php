<?php

declare(strict_types=1);

namespace App\Container;

use App\Contracts\ContainerInterface;
use ReflectionClass;
use ReflectionNamedType;
use ReflectionParameter;

final class Container implements ContainerInterface
{
    /** @var array<string, array{concrete: callable|string, shared: bool}> */
    private array $bindings = [];

    /** @var array<string, mixed> */
    private array $instances = [];

    /** @var array<string, bool> */
    private array $resolving = [];

    public function bind(string $abstract, callable|string $concrete): void
    {
        unset($this->instances[$abstract]);
        $this->bindings[$abstract] = [
            'concrete' => $concrete,
            'shared'   => false,
        ];
    }

    public function singleton(string $abstract, callable|string $concrete): void
    {
        unset($this->instances[$abstract]);
        $this->bindings[$abstract] = [
            'concrete' => $concrete,
            'shared'   => true,
        ];
    }

    public function instance(string $abstract, mixed $instance): void
    {
        $this->instances[$abstract] = $instance;
    }

    public function has(string $id): bool
    {
        return isset($this->instances[$id])
            || isset($this->bindings[$id])
            || class_exists($id);
    }

    public function get(string $id): mixed
    {
        if (array_key_exists($id, $this->instances)) {
            return $this->instances[$id];
        }

        if (isset($this->resolving[$id])) {
            throw new ContainerException("Circular dependency detected while resolving [{$id}].");
        }

        $this->resolving[$id] = true;

        try {
            $binding  = $this->bindings[$id] ?? null;
            $concrete = $binding['concrete'] ?? $id;
            $shared   = $binding['shared'] ?? false;

            $object = is_callable($concrete)
                ? $concrete($this)
                : $this->autowire($concrete);

            if ($shared) {
                $this->instances[$id] = $object;
            }

            return $object;
        } finally {
            unset($this->resolving[$id]);
        }
    }

    private function autowire(string $className): object
    {
        if (!class_exists($className)) {
            throw new ContainerException("Target class [{$className}] does not exist and has no binding.");
        }

        $reflector = new ReflectionClass($className);

        if (!$reflector->isInstantiable()) {
            throw new ContainerException("Target [{$className}] is not instantiable (interface or abstract class).");
        }

        $constructor = $reflector->getConstructor();

        if ($constructor === null) {
            return new $className();
        }

        $dependencies = array_map(
            fn (ReflectionParameter $param): mixed => $this->resolveParameter($className, $param),
            $constructor->getParameters()
        );

        return $reflector->newInstanceArgs($dependencies);
    }

    private function resolveParameter(string $className, ReflectionParameter $param): mixed
    {
        $type = $param->getType();

        if (!$type instanceof ReflectionNamedType || $type->isBuiltin()) {
            if ($param->isDefaultValueAvailable()) {
                return $param->getDefaultValue();
            }
            throw new ContainerException(
                "Cannot autowire scalar or untyped parameter [\${$param->getName()}] in [{$className}]."
            );
        }

        /** @var class-string $dependencyClass */
        $dependencyClass = $type->getName();

        if ($this->has($dependencyClass)) {
            return $this->get($dependencyClass);
        }

        if ($param->isDefaultValueAvailable()) {
            return $param->getDefaultValue();
        }

        if ($type->allowsNull()) {
            return null;
        }

        throw new ContainerException(
            "Unresolvable dependency [{$dependencyClass}] for parameter [\${$param->getName()}] in [{$className}]."
        );
    }
}
