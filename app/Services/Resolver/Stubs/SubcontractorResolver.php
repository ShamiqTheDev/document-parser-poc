<?php

declare(strict_types=1);

namespace App\Services\Resolver\Stubs;

use App\Services\Resolver\ResolveContext;

final class SubcontractorResolver extends StubResolver
{
    public function source(): string
    {
        return 'subcontractor';
    }

    protected function customMethods(): array
    {
        return [
            'getAddress' => function (array $args, ResolveContext $ctx): string {
                $separator = (string) ($args['separator'] ?? '<br/>');
                $raw = (string) ($this->fixtures->get($this->source())['address'] ?? '');
                return str_replace(', ', $separator, $raw);
            },
        ];
    }
}
