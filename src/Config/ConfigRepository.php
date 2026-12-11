<?php

declare(strict_types=1);

namespace App\Config;

use App\Contracts\ConfigInterface;

final readonly class ConfigRepository implements ConfigInterface
{
    /**
     * @param array<string, mixed> $items
     */
    public function __construct(
        private array $items
    ) {}

    public function get(string $key, mixed $default = null): mixed
    {
        $segments = explode('.', $key);
        $current  = $this->items;

        foreach ($segments as $segment) {
            if (!is_array($current) || !array_key_exists($segment, $current)) {
                return $default;
            }
            $current = $current[$segment];
        }

        return $current;
    }

    public function has(string $key): bool
    {
        $sentinel = new \stdClass();
        return $this->get($key, $sentinel) !== $sentinel;
    }

    public function all(): array
    {
        return $this->items;
    }
}
