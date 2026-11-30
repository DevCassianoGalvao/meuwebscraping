<?php

declare(strict_types=1);

namespace App\Services\Connection;

use App\Services\Mail\MailTransport;
use App\Services\SettingsCards;
use RuntimeException;

/** Envia um e-mail de teste somente para o próprio usuário logado. */
final class SmtpConnectionTest implements ConnectionTest
{
    public function __construct(
        private readonly MailTransport $mail,
        private readonly SettingsCards $cards,
    ) {
    }

    public function test(string $userEmail): TestResult
    {
        $v = $this->cards->values('email');
        foreach (['host', 'usuario', 'senha', 'remetente'] as $required) {
            if ((string) $v[$required] === '') {
                return TestResult::fail('Preencha servidor, usuário, senha e remetente antes de testar.');
            }
        }

        try {
            $this->mail->send(
                [
                    'host' => $v['host'],
                    'port' => (int) $v['porta'],
                    'user' => $v['usuario'],
                    'password' => $v['senha'],
                    'from' => $v['remetente'],
                    'fromName' => (string) $this->cards->value('perfil', 'nome'),
                ],
                $userEmail,
                'Teste de e-mail · Meu Web Scraping',
                "Se você recebeu esta mensagem, o SMTP está configurado.\n",
            );
        } catch (RuntimeException $e) {
            return TestResult::fail('O envio falhou: ' . mb_substr(trim(strip_tags($e->getMessage())), 0, 300));
        }

        return TestResult::ok("E-mail de teste enviado para {$userEmail}. Confira também a caixa de spam.");
    }
}
