<?php

declare(strict_types=1);

namespace App\Services\Resolver;

/**
 * Loads the POC's stub resolver-data fixture from tests/Fixtures/resolver-data.json.
 *
 * Loaded once per request and shared across the stub resolvers via the container.
 * Production swaps this out (or just replaces the stub resolvers entirely with
 * Eloquent-backed ones).
 */
final class StubFixtureSource
{
    /** @var array<string, array<string, mixed>>|null */
    private ?array $cache = null;

    public function __construct(private readonly string $path) {}

    /** @return array<string, mixed> */
    public function get(string $source): array
    {
        $this->load();
        return $this->cache[$source] ?? [];
    }

    private function load(): void
    {
        if ($this->cache !== null) {
            return;
        }
        if (! is_readable($this->path)) {
            $this->cache = [];
            return;
        }
        /** @var array<string, mixed> $data */
        $data = json_decode((string) file_get_contents($this->path), true, 512, JSON_THROW_ON_ERROR);
        unset($data['_comment']);
        /** @var array<string, array<string, mixed>> $cleaned */
        $cleaned = $data;
        $this->cache = $cleaned;
    }
}
