<?php

declare(strict_types=1);

namespace App\Contracts;

interface ContainerInterface
{
    /**
     * @template T of object
     * @param class-string<T>|string $id
     * @return ($id is class-string<T> ? T : mixed)
     */
    public function get(string $id): mixed;

    public function has(string $id): bool;

    /**
     * @param callable(ContainerInterface): mixed|class-string $concrete
     */
    public function bind(string $abstract, callable|string $concrete): void;

    /**
     * @param callable(ContainerInterface): mixed|class-string $concrete
     */
    public function singleton(string $abstract, callable|string $concrete): void;

    public function instance(string $abstract, mixed $instance): void;
}
