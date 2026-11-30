<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

/** Erros de preenchimento: campo => mensagem para o usuário. */
final class ValidationException extends RuntimeException
{
    /** @param array<string,string> $errors */
    public function __construct(public readonly array $errors)
    {
        parent::__construct(implode(' ', $errors));
    }
}
