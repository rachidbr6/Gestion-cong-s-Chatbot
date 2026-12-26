<?php

declare(strict_types=1);

namespace Conges\Errors;

use RuntimeException;

/** Règle métier non respectée : les messages sont destinés à l'utilisateur. */
final class ValidationFailed extends RuntimeException
{
    /** @param list<string> $errors */
    public function __construct(public readonly array $errors)
    {
        parent::__construct(implode(' ', $errors));
    }
}
