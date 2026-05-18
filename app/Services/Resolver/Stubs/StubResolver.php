<?php

declare(strict_types=1);

namespace App\Services\Resolver\Stubs;

use App\Services\Resolver\Resolver;
use App\Services\Resolver\ResolveContext;
use App\Services\Resolver\StubFixtureSource;
use Illuminate\Support\Str;

/**
 * Shared logic for fixture-backed Resolver stubs.
 *
 * Looks up a method on the source's fixture record by trying:
 *  1. exact method name (e.g. `name`, `address`)
 *  2. snake_case form of the method (e.g. `getOrderNo` → `order_no`)
 *  3. method-name without `get` prefix, then snake_case (same as #2 — fallthrough)
 *
 * Subclasses can override `customMethods()` to handle anything that isn't
 * a straight property lookup (e.g. `tender.getLatestHistory` taking args).
 */
abstract class StubResolver implements Resolver
{
    public function __construct(protected readonly StubFixtureSource $fixtures) {}

    abstract public function source(): string;

    public function resolve(string $method, array $args, ResolveContext $context): mixed
    {
        $custom = $this->customMethods();
        if (isset($custom[$method])) {
            return $custom[$method]($args, $context);
        }

        $record = $this->fixtures->get($this->source());

        foreach ($this->candidateKeys($method) as $key) {
            if (array_key_exists($key, $record)) {
                return $record[$key];
            }
        }

        return null;
    }

    /**
     * @return array<string, callable(array<string,mixed> $args, ResolveContext $ctx): mixed>
     */
    protected function customMethods(): array
    {
        return [];
    }

    /** @return list<string> */
    private function candidateKeys(string $method): array
    {
        $stripped = preg_replace('/^get/', '', $method) ?? $method;
        return array_values(array_unique([
            $method,
            Str::snake($method),
            Str::snake($stripped),
        ]));
    }
}
