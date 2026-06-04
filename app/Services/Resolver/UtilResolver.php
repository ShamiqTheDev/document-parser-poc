<?php

declare(strict_types=1);

namespace App\Services\Resolver;

use DateTimeImmutable;
use RuntimeException;

/**
 * Real (not stub) implementations of `util.*` datarefs from Nexus.
 *
 * These are pure functions with no model dependency, so they work
 * identically in POC and production.
 */
final class UtilResolver implements Resolver
{
    public function source(): string
    {
        return 'util';
    }

    public function resolve(string $method, array $args, ResolveContext $context): mixed
    {
        return match ($method) {
            'getDateByFormat' => $this->getDateByFormat($args),
            default => throw new RuntimeException("UtilResolver: unknown method '{$method}'"),
        };
    }

    /** @param array<string,mixed> $args */
    private function getDateByFormat(array $args): string
    {
        $format = (string) ($args['format'] ?? 'l d F Y');
        return (new DateTimeImmutable())->format($format);
    }
}
