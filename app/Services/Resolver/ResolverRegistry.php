<?php

declare(strict_types=1);

namespace App\Services\Resolver;

use InvalidArgumentException;

/**
 * Index of Resolvers keyed by source. Injected into ShortcodeResolverService.
 *
 * Bound as a singleton in the service container; individual resolvers are
 * registered in App\Providers\AppServiceProvider.
 */
final class ResolverRegistry
{
    /** @var array<string, Resolver> */
    private array $resolvers = [];

    public function register(Resolver $resolver): void
    {
        $this->resolvers[$resolver->source()] = $resolver;
    }

    public function for(string $source): Resolver
    {
        if (! isset($this->resolvers[$source])) {
            throw new InvalidArgumentException("No resolver registered for source: {$source}");
        }
        return $this->resolvers[$source];
    }

    public function has(string $source): bool
    {
        return isset($this->resolvers[$source]);
    }

    /** @return list<string> */
    public function sources(): array
    {
        return array_keys($this->resolvers);
    }
}
