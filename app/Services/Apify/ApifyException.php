<?php

declare(strict_types=1);

namespace App\Services\Apify;

use RuntimeException;

final class ApifyException extends RuntimeException
{
    /** @param bool $retryable true quando repetir é seguro e pode dar certo */
    public function __construct(string $message, public readonly bool $retryable, public readonly ?int $status = null)
    {
        parent::__construct($message);
    }
}
