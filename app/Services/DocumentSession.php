<?php

declare(strict_types=1);

namespace App\Services;

use App\Services\AI\Candidate;
use Illuminate\Support\Facades\Cache;

/**
 * Lightweight per-document state store, keyed by upload UUID.
 *
 * Holds the extraction output, the latest candidate list (Phase C), and
 * the user's confirmed variables (Phase D). Backed by Laravel Cache —
 * sufficient for POC scope; production would use a `documents` table.
 *
 * 24-hour TTL; documents under active review survive a server restart
 * for the configured cache driver (database is the default in .env.example).
 */
final class DocumentSession
{
    private const TTL_SECONDS = 86_400;

    public function __construct(public readonly string $id) {}

    /**
     * @param list<array{id:string,index:int,text:string,word_style:?string}> $paragraphs
     * @param array{headings:list<string>,doc_type_hint:?string} $outline
     */
    public function storeExtraction(string $path, array $paragraphs, array $outline, string $htmlScaffold): void
    {
        $this->put('upload', [
            'path' => $path,
            'paragraphs' => $paragraphs,
            'outline' => $outline,
            'html_scaffold' => $htmlScaffold,
        ]);
    }

    /**
     * @return array{
     *   path:string,
     *   paragraphs:list<array{id:string,index:int,text:string,word_style:?string}>,
     *   outline:array{headings:list<string>,doc_type_hint:?string},
     *   html_scaffold:string
     * }|null
     */
    public function getExtraction(): ?array
    {
        return $this->get('upload');
    }

    /** @param list<Candidate> $candidates */
    public function storeCandidates(array $candidates): void
    {
        $this->put('candidates', array_map(fn (Candidate $c) => $c->toArray(), $candidates));
    }

    /** @return list<Candidate> */
    public function getCandidates(): array
    {
        $rows = $this->get('candidates') ?? [];
        return array_map(fn (array $r) => Candidate::fromArray($r), $rows);
    }

    /** @param list<array<string,mixed>> $confirmed */
    public function storeConfirmed(array $confirmed): void
    {
        $this->put('confirmed', $confirmed);
    }

    /** @return list<array<string,mixed>> */
    public function getConfirmed(): array
    {
        return $this->get('confirmed') ?? [];
    }

    public function exists(): bool
    {
        return Cache::has($this->key('upload'));
    }

    private function key(string $segment): string
    {
        return "doc:{$this->id}:{$segment}";
    }

    private function put(string $segment, mixed $value): void
    {
        Cache::put($this->key($segment), $value, self::TTL_SECONDS);
    }

    private function get(string $segment): mixed
    {
        return Cache::get($this->key($segment));
    }
}
