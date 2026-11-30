<?php

declare(strict_types=1);

namespace App\Services\Mail;

use RuntimeException;

interface MailTransport
{
    /**
     * @param array{host:string, port:int, user:string, password:string, from:string, fromName:string} $smtp
     * @throws RuntimeException quando o envio falha
     */
    public function send(array $smtp, string $to, string $subject, string $body): void;
}
