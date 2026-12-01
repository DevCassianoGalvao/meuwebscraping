<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\AuditLogRepository;
use App\Repositories\DailyRepository;
use App\Repositories\EmailRepository;
use App\Services\Mail\MailTransport;
use DateTimeImmutable;
use RuntimeException;

/**
 * Envio pelo SMTP do que você aprovou. Chamado pelo cron a cada poucos minutos: no máximo um
 * e-mail por vez, dentro da janela de horário dos dias úteis, com 2 a 5 minutos entre envios e
 * respeitando o limite diário. A supressão é conferida de novo na hora do envio.
 */
final class EmailDispatcher
{
    private const NEXT_KEY = 'email.proximo_envio';
    private const SPACING = [120, 300];

    public function __construct(
        private readonly EmailRepository $emails,
        private readonly DailyRepository $daily,
        private readonly SettingsCards $cards,
        private readonly Settings $settings,
        private readonly MailTransport $mail,
        private readonly LeadActions $actions,
        private readonly Suppression $suppression,
        private readonly AuditLogRepository $audit,
    ) {
    }

    /** @return string|null o que aconteceu, para o log do cron */
    public function tick(DateTimeImmutable $now): ?string
    {
        if ($this->cards->value('email', 'modo') !== 'smtp' || (int) $now->format('N') > 5) {
            return null;
        }
        $time = $now->format('H:i');
        if ($time < (string) $this->cards->value('email', 'janela_inicio') || $time >= (string) $this->cards->value('email', 'janela_fim')) {
            return null;
        }
        if ($now->getTimestamp() < (int) $this->settings->get(self::NEXT_KEY, '0')) {
            return null;
        }
        $limit = (int) $this->cards->value('email', 'limite_diario');
        if ($this->emails->sentBySmtpOn($now->format('Y-m-d')) >= $limit) {
            return null;
        }
        $smtp = $this->cards->values('email');
        if ((string) $smtp['host'] === '' || (string) $smtp['senha'] === '') {
            return 'e-mails aprovados esperando: configure o SMTP em Configurações';
        }

        $item = $this->emails->nextQueued();
        if ($item === null) {
            return null;
        }
        $id = (int) $item['company_id'];
        $outreach = (int) $item['id'];
        if ($this->daily->isSuppressed($id)) {
            $this->emails->fail($outreach, 'cancelado', 'Entrou na lista de supressão antes do envio.');

            return "e-mail para o lead {$id} cancelado: está na supressão";
        }
        $stage = $this->daily->pipeline($id)['etapa'] ?? 'novo';
        if ($item['followup_dia'] !== null && in_array($stage, ['respondeu', 'reuniao', 'proposta', 'ganho', 'perdido'], true)) {
            $this->emails->fail($outreach, 'cancelado', 'O lead respondeu antes do follow-up.');

            return "follow-up do lead {$id} cancelado: já respondeu";
        }

        $this->settings->set(self::NEXT_KEY, (string) ($now->getTimestamp() + random_int(...self::SPACING)));
        try {
            $this->mail->send([
                'host' => (string) $smtp['host'], 'port' => (int) $smtp['porta'], 'user' => (string) $smtp['usuario'],
                'password' => (string) $smtp['senha'], 'from' => (string) $smtp['remetente'],
                'fromName' => trim((string) $this->cards->value('perfil', 'nome')) ?: 'Cassiano Galvão',
            ], (string) $item['destino'], (string) $item['assunto'], (string) $item['corpo']);
        } catch (RuntimeException $e) {
            $error = mb_substr($e->getMessage(), 0, 400);
            // Endereço que não existe: não tenta de novo e entra na supressão.
            if (preg_match('/\b55[0-4]\b|user unknown|does not exist|no such user|mailbox unavailable|invalid recipient|recipient address rejected/i', $error)) {
                $this->emails->fail($outreach, 'bounce', $error);
                $this->suppression->add((string) $item['destino'], 'e-mail voltou (bounce)');
            } else {
                $this->emails->fail($outreach, 'erro', $error);
            }
            $this->daily->event($id, 'email_erro', ['erro' => $error]);
            $this->audit->add('cron', 'email.enviar', ['id' => $id], $error);

            return "e-mail para o lead {$id} não saiu: {$error}";
        }

        $this->emails->markSent($outreach);
        $this->actions->afterContact($id, 'email', $item['followup_dia'] === null ? null : (int) $item['followup_dia'], 'cron');

        return "e-mail enviado para o lead {$id}";
    }
}
