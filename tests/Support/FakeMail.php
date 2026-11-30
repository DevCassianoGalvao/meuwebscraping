<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Services\Mail\MailTransport;

final class FakeMail implements MailTransport
{
    /** @var list<array{to:string, subject:string, body:string}> */
    public array $sent = [];

    public function send(array $smtp, string $to, string $subject, string $body): void
    {
        $this->sent[] = ['to' => $to, 'subject' => $subject, 'body' => $body];
    }
}
