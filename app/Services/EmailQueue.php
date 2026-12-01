<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\AuditLogRepository;
use App\Repositories\CompanyRepository;
use App\Repositories\DailyRepository;
use App\Repositories\EmailRepository;

/**
 * E-mail para leads. Dois modos, escolhidos em Configurações:
 *  - gmail (padrão): abre um rascunho no seu Gmail; você envia e marca "Enviei";
 *  - smtp: você aprova e o cron envia pelo SMTP do domínio, dentro da janela e do limite diário.
 * Nada sai sem a sua ação, e a lista de supressão é conferida antes.
 */
final class EmailQueue
{
    public const MODES = ['gmail', 'smtp'];

    public function __construct(
        private readonly EmailRepository $emails,
        private readonly DailyRepository $daily,
        private readonly CompanyRepository $companies,
        private readonly AuditLogRepository $audit,
        private readonly SettingsCards $cards,
        private readonly LeadActions $actions,
    ) {
    }

    public function mode(): string
    {
        $mode = (string) $this->cards->value('email', 'modo');

        return in_array($mode, self::MODES, true) ? $mode : 'gmail';
    }

    /** @return array{modo:string, situacao:string, quando:?string, erro:?string} o que a ficha mostra */
    public function status(int $id): array
    {
        $company = $this->companies->find($id);
        $last = $this->emails->firstContact($id);
        $situation = match (true) {
            !filter_var((string) ($company['email'] ?? ''), FILTER_VALIDATE_EMAIL) => 'sem_email',
            $this->daily->isSuppressed($id) => 'suprimido',
            $last === null => 'pronto',
            in_array($last['status'], ['enviado', 'respondeu'], true) => 'enviado',
            $last['status'] === 'fila' => 'fila',
            default => 'erro',
        };

        return ['modo' => $this->mode(), 'situacao' => $situation, 'quando' => $last['enviado_em'] ?? null, 'erro' => $last['erro'] ?? null];
    }

    /** @return list<array<string,mixed>> leads da fila com e-mail e texto, ainda sem aprovação nem envio */
    public function waiting(): array
    {
        return $this->emails->waiting(date('Y-m-d'));
    }

    /**
     * Endereço do rascunho no Gmail, já com destinatário, assunto e texto.
     *
     * @param int|null $followUpDay 7 para o follow-up por e-mail
     * @throws ValidationException
     */
    public function gmailUrl(int $id, ?int $followUpDay = null): string
    {
        [$to, $subject, $body] = $this->message($id, $followUpDay);
        $account = trim((string) $this->cards->value('email', 'gmail_conta'));
        $query = http_build_query(array_filter([
            'authuser' => $account !== '' ? $account : null,
            'view' => 'cm',
            'fs' => '1',
            'to' => $to,
            'su' => $subject,
            'body' => $body,
        ], static fn ($v) => $v !== null), '', '&', PHP_QUERY_RFC3986);
        $this->daily->event($id, 'email_aberto', $followUpDay === null ? [] : ['dia' => $followUpDay]);

        return 'https://mail.google.com/mail/?' . $query;
    }

    /** "Enviei o e-mail" do modo Gmail. */
    public function markSent(int $id, ?int $followUpDay = null): void
    {
        [$to, $subject, $body] = $this->message($id, $followUpDay);
        $strategy = $this->daily->latestStrategy($id);
        $this->daily->recordContact([
            'company_id' => $id, 'strategy_id' => $strategy === null ? null : (int) $strategy['id'], 'canal' => 'email',
            'destino' => $to, 'assunto' => mb_substr($subject, 0, 120), 'corpo' => $body, 'followup_dia' => $followUpDay,
        ]);
        $this->actions->afterContact($id, 'email', $followUpDay);
    }

    /**
     * Modo SMTP: aprova e põe na fila de envio.
     *
     * @param list<int> $ids empresas
     * @return array{aprovados:list<int>, recusados:array<int,string>}
     */
    public function approve(array $ids, string $origin = 'painel', ?int $followUpDay = null): array
    {
        $approved = [];
        $refused = [];
        foreach (array_unique(array_map('intval', $ids)) as $id) {
            try {
                [$to, $subject, $body] = $this->message($id, $followUpDay);
            } catch (ValidationException $e) {
                $refused[$id] = $e->getMessage();
                continue;
            }
            $strategy = $this->daily->latestStrategy($id);
            $this->emails->clearFailed($id, $followUpDay);
            $this->emails->enqueue($id, $strategy === null ? null : (int) $strategy['id'], $to, $subject, $body, $followUpDay);
            $this->daily->event($id, 'email_aprovado', $followUpDay === null ? [] : ['dia' => $followUpDay]);
            $approved[] = $id;
        }
        if ($approved !== []) {
            $this->audit->add($origin, 'email.aprovar', ['ids' => $approved, 'dia' => $followUpDay], 'ok');
        }

        return ['aprovados' => $approved, 'recusados' => $refused];
    }

    public function queuedFollowUp(int $id, int $day): bool
    {
        return $this->emails->queued($id, $day);
    }

    /** Tira da fila um e-mail aprovado que ainda não saiu. */
    public function cancel(int $id): bool
    {
        $removed = $this->emails->cancel($id);
        if ($removed) {
            $this->daily->event($id, 'email_cancelado');
        }

        return $removed;
    }

    /** @return string|null por que este lead não pode receber o primeiro e-mail */
    public function problem(int $id): ?string
    {
        try {
            $this->message($id, null);
        } catch (ValidationException $e) {
            return $e->getMessage();
        }

        return null;
    }

    /**
     * Destinatário, assunto e corpo, conferindo as regras.
     *
     * @return array{0:string, 1:string, 2:string}
     * @throws ValidationException
     */
    private function message(int $id, ?int $followUpDay): array
    {
        $fail = static fn (string $reason) => throw new ValidationException(['lead' => $reason]);
        $company = $this->companies->find($id) ?? $fail('Lead não encontrado.');
        $email = (string) $company['email'];
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $fail('Sem e-mail válido.');
        }
        if ($this->daily->isSuppressed($id)) {
            $fail('Está na lista de supressão.');
        }
        $strategy = $this->daily->latestStrategy($id) ?? $fail('Este lead ainda não tem mensagem.');
        $subject = trim((string) $strategy['email_assunto']);
        $body = trim((string) $strategy['email_corpo']);

        if ($followUpDay === null) {
            if ($subject === '' || $body === '') {
                $fail('Sem assunto ou texto de e-mail.');
            }
            if ($this->emails->hasFirstContact($id)) {
                $fail('Já tem e-mail na fila ou enviado.');
            }
        } else {
            if (in_array($this->daily->pipeline($id)['etapa'] ?? '', ['respondeu', 'reuniao', 'proposta', 'ganho', 'perdido'], true)) {
                $fail('Este lead já respondeu ou saiu do funil: a sequência acabou.');
            }
            $followUps = json_decode((string) $strategy['json_ia'], true)['followups'] ?? [];
            $text = array_values(array_filter($followUps, static fn ($f) => ($f['dia'] ?? 0) === $followUpDay))[0]['texto'] ?? '';
            $body = trim((string) $text) ?: $fail('Não há texto para este follow-up.');
            $subject = 'Re: ' . ($subject !== '' ? $subject : 'meu contato');
            if (!str_contains($body, \App\Ai\PromptBuilder::OPT_OUT)) {
                $body .= "\n\n" . \App\Ai\PromptBuilder::OPT_OUT;
            }
        }

        return [mb_strtolower($email), mb_substr($subject, 0, 120), $body];
    }
}
