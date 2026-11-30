<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\AuditLogRepository;
use App\Repositories\CampaignRepository;
use App\Repositories\DailyRepository;
use App\Services\Mail\MailTransport;
use DateTimeImmutable;
use RuntimeException;

/**
 * Rotina dos dias úteis, chamada pelo cron a cada poucos minutos. Cada etapa roda uma vez por dia:
 *  1. no horário configurado, dispara a coleta das campanhas do dia;
 *  2. a partir das 07:30, com a coleta terminada, monta a fila e escreve as mensagens;
 *  3. a partir das 08:00, envia o aviso "leads prontos" (às 08:30 no máximo, pronto ou não).
 */
final class DailyRoutine
{
    private const BUILD_AT = '07:30';
    private const EMAIL_AT = '08:00';
    private const GIVE_UP_WAITING_AT = '08:30';

    public function __construct(
        private readonly CampaignRepository $campaigns,
        private readonly CampaignRunner $runner,
        private readonly QueueBuilder $builder,
        private readonly DailyRepository $daily,
        private readonly Settings $settings,
        private readonly SettingsCards $cards,
        private readonly MailTransport $mail,
        private readonly AuditLogRepository $audit,
    ) {
    }

    /** @return list<string> o que foi feito, para o log do cron */
    public function run(DateTimeImmutable $now, string $userEmail): array
    {
        $weekday = (int) $now->format('N');
        if ($weekday > 5) {
            return [];
        }
        $today = $now->format('Y-m-d');
        $time = $now->format('H:i');
        $active = array_values(array_filter(
            $this->campaigns->all(),
            static fn (array $c) => $c['status'] === 'ativa' && in_array((string) $weekday, explode(',', $c['dias_semana']), true),
        ));
        if ($active === []) {
            return [];
        }

        $done = [];
        $start = (string) $this->cards->value('coleta', 'horario');
        if ($time >= $start && $this->settings->get('rotina.coleta') !== $today) {
            $this->settings->set('rotina.coleta', $today);
            foreach ($active as $campaign) {
                $done[] = $this->collect($campaign);
            }
        }

        // O aviso e a fila nunca acontecem antes da coleta do dia.
        if ($time < max(self::BUILD_AT, $start) || $this->settings->get('rotina.coleta') !== $today) {
            return $done;
        }
        $waiting = $this->campaigns->running() + $this->campaigns->pendingLeadJobs() > 0;
        if ($waiting && $time < self::GIVE_UP_WAITING_AT) {
            return $done;
        }

        $sent = $this->settings->get('rotina.email') === $today;
        // Coleta que terminou depois do aviso ainda completa a fila.
        foreach ($active as $campaign) {
            $added = $this->builder->build($campaign, $today);
            if ($added > 0) {
                $done[] = "{$campaign['nome']}: {$added} lead(s) na fila";
            }
        }

        if (!$sent && $time >= self::EMAIL_AT) {
            $this->settings->set('rotina.email', $today);
            $done[] = $this->notify($today, $userEmail, $active, $waiting);
        }

        return $done;
    }

    /** @param array<string,mixed> $campaign */
    private function collect(array $campaign): string
    {
        try {
            $searches = $this->runner->run((int) $campaign['id'], 'cron');
            $message = $searches > 0
                ? "{$searches} busca(s) enfileirada(s)"
                : 'todos os bairros já foram varridos';
        } catch (ValidationException $e) {
            $message = $e->getMessage();
        }
        $this->audit->add('cron', 'rotina.coleta', ['campanha' => (int) $campaign['id']], $message);

        return "{$campaign['nome']}: {$message}";
    }

    /**
     * Aviso para você (nunca para um lead).
     *
     * @param list<array<string,mixed>> $campaigns
     */
    private function notify(string $today, string $userEmail, array $campaigns, bool $waiting): string
    {
        $smtp = $this->cards->values('email');
        if ((string) $smtp['host'] === '' || (string) $smtp['senha'] === '') {
            return 'aviso das 8h não enviado: SMTP não configurado';
        }
        $ready = count($this->daily->queue($today));
        $subject = $ready === 1 ? '1 lead pronto para hoje' : "{$ready} leads prontos para hoje";
        $link = (string) $this->cards->value('coleta', 'url_publica');
        $body = "Bom dia!\n\n{$subject}.\nCampanhas de hoje: " . implode(', ', array_column($campaigns, 'nome')) . ".\n"
            . "Mensagens escritas por: modelo do playbook.\n"
            . ($waiting ? "\nAtenção: parte da coleta ainda não terminou; os leads entram na fila quando ficar pronta.\n" : '')
            . ($ready === 0 ? "\nA fila está vazia. Confira os bairros e o gasto em Campanhas.\n" : '')
            . ($link !== '' ? "\nFila do dia: {$link}\n" : '');

        try {
            $this->mail->send(
                [
                    'host' => (string) $smtp['host'], 'port' => (int) $smtp['porta'], 'user' => (string) $smtp['usuario'],
                    'password' => (string) $smtp['senha'], 'from' => (string) $smtp['remetente'],
                    'fromName' => 'Meu Web Scraping',
                ],
                $userEmail,
                $subject,
                $body,
            );
        } catch (RuntimeException $e) {
            $this->audit->add('cron', 'rotina.aviso', [], mb_substr($e->getMessage(), 0, 300));

            return 'aviso das 8h falhou: ' . $e->getMessage();
        }
        $this->audit->add('cron', 'rotina.aviso', ['prontos' => $ready], 'ok');

        return "aviso enviado: {$subject}";
    }
}
