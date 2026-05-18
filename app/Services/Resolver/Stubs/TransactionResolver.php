<?php

declare(strict_types=1);

namespace App\Services\Resolver\Stubs;

final class TransactionResolver extends StubResolver
{
    public function source(): string
    {
        return 'transaction';
    }
}
