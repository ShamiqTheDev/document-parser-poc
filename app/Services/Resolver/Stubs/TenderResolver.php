<?php

declare(strict_types=1);

namespace App\Services\Resolver\Stubs;

use App\Services\Resolver\ResolveContext;

final class TenderResolver extends StubResolver
{
    public function source(): string
    {
        return 'tender';
    }

    protected function customMethods(): array
    {
        return [
            'getLatestHistory' => function (array $args, ResolveContext $ctx): string {
                $type = (string) ($args['history_type'] ?? 'Enquiry');
                $record = $this->fixtures->get($this->source());
                $key = 'latest_history_' . strtolower($type);
                return (string) ($record[$key] ?? '');
            },
        ];
    }
}
