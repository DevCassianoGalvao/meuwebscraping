<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Services\Mail\MailTransport;
use RuntimeException;

final class FakeMail implements MailTransport
{
    /** @var list<array{to:string, subject:string, body:string}> */
    public array $sent = [];

    /** Mensagem de erro do próximo envio (null = envia). */
    public ?string $failNext = null;

    public function send(array $smtp, string $to, string $subject, string $body): void
    {
        if ($this->failNext !== null) {
            $error = $this->failNext;
            $this->failNext = null;
            throw new RuntimeException($error);
        }
        $this->sent[] = ['to' => $to, 'subject' => $subject, 'body' => $body];
    }
}
