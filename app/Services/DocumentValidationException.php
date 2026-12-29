<?php

declare(strict_types=1);

namespace QualitySystem\Services;

use RuntimeException;

/** Problems the user can correct. Each entry is [translation key, values]. */
final class DocumentValidationException extends RuntimeException
{
    /** @param list<array{0:string,1?:array}> $problems */
    public function __construct(public readonly array $problems)
    {
        parent::__construct('Validation failed.', 422);
    }
}
