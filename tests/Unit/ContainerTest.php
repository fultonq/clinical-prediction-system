<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Container\Container;
use App\Container\ContainerException;
use RuntimeException;

final class ContainerTest
{
    public function testSingletonReturnsIdenticalInstance(): void
    {
        $container = new Container();
        $container->singleton('clock', static fn (): \stdClass => new \stdClass());

        $first = $container->get('clock');
        $second = $container->get('clock');

        if ($first !== $second) {
            throw new RuntimeException('Expected singleton binding to return the exact same object instance.');
        }
    }

    public function testAutowiresNestedConcreteDependencies(): void
    {
        $container = new Container();
        $resolved = $container->get(DummyOuterService::class);

        if (!$resolved instanceof DummyOuterService || !$resolved->inner instanceof DummyInnerDependency) {
            throw new RuntimeException('Container failed to recursively autowire nested dependencies.');
        }
    }

    public function testDetectsCircularDependencies(): void
    {
        $container = new Container();
        $container->bind('A', static fn (Container $c) => $c->get('B'));
        $container->bind('B', static fn (Container $c) => $c->get('A'));

        try {
            $container->get('A');
            throw new RuntimeException('Expected ContainerException on circular dependency.');
        } catch (ContainerException $e) {
            if (!str_contains($e->getMessage(), 'Circular dependency')) {
                throw new RuntimeException('Unexpected exception message: ' . $e->getMessage());
            }
        }
    }
}

final class DummyInnerDependency {}
final readonly class DummyOuterService
{
    public function __construct(public DummyInnerDependency $inner) {}
}
