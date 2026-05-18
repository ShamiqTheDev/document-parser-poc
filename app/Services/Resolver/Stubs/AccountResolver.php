<?php

declare(strict_types=1);

namespace App\Services\Resolver\Stubs;

final class AccountResolver extends StubResolver
{
    public function source(): string
    {
        return 'account';
    }
}
