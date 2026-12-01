<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\AuditLogRepository;
use App\Repositories\CompanyRepository;
use App\Repositories\DailyRepository;
use App\Repositories\EmailRepository;

/** E-mails esperando a sua aprovação e a fila do que foi aprovado. Nada sai sem aprovação. */
final class EmailQueue
{
    public function __construct(
        private readonly EmailRepository $emails,
        private readonly DailyRepository $daily,
        private readonly CompanyRepository $companies,
        private readonly AuditLogRepository $audit,
    ) {
    }

    /** @return list<array<string,mixed>> leads da fila com e-mail e texto, ainda sem aprovação nem envio */
    public function waiting(): array
    {
        return $this->emails->waiting(date('Y-m-d'));
    }

    /**
     * @param list<int> $ids empresas
     * @return array{aprovados:list<int>, recusados:array<int,string>}
     */
    public function approve(array $ids, string $origin = 'painel'): array
    {
        $approved = [];
        $refused = [];
        foreach (array_unique(array_map('intval', $ids)) as $id) {
            $reason = $this->problem($id);
            if ($reason !== null) {
                $refused[$id] = $reason;
                continue;
            }
            $company = $this->companies->find($id);
            $strategy = $this->daily->latestStrategy($id);
            $this->emails->enqueue($id, (int) $strategy['id'], $company['email'], $strategy['email_assunto'], $strategy['email_corpo']);
            $this->daily->event($id, 'email_aprovado');
            $approved[] = $id;
        }
        if ($approved !== []) {
            $this->audit->add($origin, 'email.aprovar', ['ids' => $approved], 'ok');
        }

        return ['aprovados' => $approved, 'recusados' => $refused];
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

    /** @return string|null por que este lead não pode receber e-mail */
    public function problem(int $id): ?string
    {
        $company = $this->companies->find($id);
        if ($company === null) {
            return 'Lead não encontrado.';
        }
        if (!filter_var((string) $company['email'], FILTER_VALIDATE_EMAIL)) {
            return 'Sem e-mail válido.';
        }
        if ($this->daily->isSuppressed($id)) {
            return 'Está na lista de supressão.';
        }
        $strategy = $this->daily->latestStrategy($id);
        if ($strategy === null || trim((string) $strategy['email_assunto']) === '' || trim((string) $strategy['email_corpo']) === '') {
            return 'Sem assunto ou texto de e-mail.';
        }
        if ($this->emails->hasFirstContact($id)) {
            return 'Já tem e-mail na fila ou enviado.';
        }

        return null;
    }
}
