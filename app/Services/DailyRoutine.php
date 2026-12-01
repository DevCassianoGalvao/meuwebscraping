<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\AuditLogRepository;
use App\Repositories\CampaignRepository;
use App\Repositories\DailyRepository;
use App\Services\Jobs\JobQueue;
use App\Services\Mail\MailTransport;
use DateTimeImmutable;
use RuntimeException;

/**
 * Rotina dos dias úteis, chamada pelo cron a cada poucos minutos. Cada etapa roda uma vez por dia:
 *  1. no horário configurado, dispara a coleta das campanhas do dia;
 *  2. a partir das 07:30, com a coleta terminada, monta a fila e pede as mensagens;
 *  2b. plano B: a partir das 07:55, lead ainda sem mensagem recebe o modelo do playbook;
 *  3. a partir das 08:00, envia o aviso "leads prontos" (às 08:30 no máximo, pronto ou não).
 */
final class DailyRoutine
{
    private const BUILD_AT = '07:30';
    private const FALLBACK_AT = '07:55';
    private const EMAIL_AT = '08:00';
    /** No plano B, a API tem alguns minutos para responder antes de o modelo assumir. */
    private const FALLBACK_AGE_MINUTES = 5;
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
        private readonly StrategyWriter $writer,
        private readonly JobQueue $jobs,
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

        $late = $time >= self::GIVE_UP_WAITING_AT;
        if ($time >= self::FALLBACK_AT) {
            $done = [...$done, ...$this->fallback($today, $late)];
        }
        // O aviso espera as mensagens, mas não passa das 08:30.
        $unwritten = $this->daily->withoutMessage($today, 0) !== [];

        if (!$sent && $time >= self::EMAIL_AT && ($late || !$unwritten)) {
            $this->settings->set('rotina.email', $today);
            $done[] = $this->notify($today, $userEmail, $active, $waiting);
        }

        return $done;
    }

    /**
     * Plano B para quem ficou sem mensagem. No modo assinatura, tenta a API antes do modelo
     * (se houver chave); às 08:30, o modelo do playbook cobre o que faltar.
     *
     * @return list<string>
     */
    private function fallback(string $today, bool $late): array
    {
        $missing = $this->daily->withoutMessage($today, $late ? 0 : self::FALLBACK_AGE_MINUTES);
        if ($missing === []) {
            return [];
        }
        $viaApi = !$late && $this->cards->value('ia', 'gerador') === 'mcp' && $this->writer->apiAvailable();
        $queued = 0;
        $template = 0;
        foreach ($missing as $companyId) {
            if (!$viaApi) {
                $this->writer->writeTemplate($companyId);
                $template++;
            } elseif (!$this->campaigns->hasMessageJob($companyId)) {
                $this->jobs->push('ai.strategy', ['company_id' => $companyId], 0, 2);
                $queued++;
            }
        }

        return array_values(array_filter([
            $queued > 0 ? "plano B: {$queued} lead(s) enviados para a API" : null,
            $template > 0 ? "plano B: {$template} mensagem(ns) pelo modelo do playbook" : null,
        ]));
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
        $queue = $this->daily->queue($today);
        $ready = count($queue);
        $by = array_count_values(array_filter(array_column($queue, 'provider')));
        $writers = array_filter([
            isset($by['mcp']) ? "{$by['mcp']} pelo Claude da sua assinatura" : null,
            isset($by['api']) ? "{$by['api']} pela API do Claude" : null,
            isset($by['template']) ? "{$by['template']} pelo modelo do playbook" : null,
        ]);
        $subject = $ready === 1 ? '1 lead pronto para hoje' : "{$ready} leads prontos para hoje";
        $link = (string) $this->cards->value('coleta', 'url_publica');
        $body = "Bom dia!\n\n{$subject}.\nCampanhas de hoje: " . implode(', ', array_column($campaigns, 'nome')) . ".\n"
            . ($writers === [] ? '' : 'Mensagens: ' . implode(' e ', $writers) . ".\n")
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
