<?php

declare(strict_types=1);

namespace App\Ai;

use RuntimeException;

final class AiException extends RuntimeException
{
    /** @param bool $retryable true quando tentar de novo pode dar certo */
    public function __construct(string $message, public readonly bool $retryable = false)
    {
        parent::__construct($message);
    }
}
