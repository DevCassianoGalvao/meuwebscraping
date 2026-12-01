<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\CompanyRepository;
use App\Repositories\DailyRepository;
use App\Repositories\ReportRepository;

/**
 * Sequência depois do primeiro contato: dia 3 no mesmo canal, dia 7 por e-mail (ou no mesmo canal,
 * sem e-mail). No máximo três toques; qualquer resposta encerra. Retornos marcados à mão nas outras
 * etapas aparecem como lembrete.
 */
final class FollowUps
{
    public function __construct(
        private readonly ReportRepository $reports,
        private readonly DailyRepository $daily,
        private readonly CompanyRepository $companies,
        private readonly LeadActions $actions,
        private readonly EmailQueue $email,
    ) {
    }

    /** @return list<array<string,mixed>> */
    public function due(string $today): array
    {
        $items = [];
        foreach ($this->reports->followUps($today) as $row) {
            $id = (int) $row['id'];
            if ($this->daily->isSuppressed($id)) {
                continue;
            }
            $touches = (int) $row['toques'];
            $phone = WhatsAppLink::number($row['telefone_celular'], $row['telefone_normalizado']);
            if ($row['etapa'] !== 'abordado') {
                $items[] = ['id' => $id, 'nome' => $row['nome'], 'tipo' => 'retorno', 'etapa' => $row['etapa'], 'dia' => 0,
                    'canal' => $phone !== null ? 'whatsapp' : 'nota', 'numero' => $phone, 'texto' => '', 'notas' => (string) $row['notas'],
                    'quando' => $row['proxima_acao_em']];
                continue;
            }
            if ($touches >= 3 || $touches === 0) {
                continue;
            }
            $day = $touches === 1 ? 3 : 7;
            $last = (string) $row['ultimo_canal'];
            $channel = $day === 7 && filter_var((string) $row['email'], FILTER_VALIDATE_EMAIL) ? 'email' : ($last ?: 'whatsapp');
            if ($channel === 'email' && $this->email->status($id)['situacao'] === 'suprimido') {
                continue;
            }
            $items[] = ['id' => $id, 'nome' => $row['nome'], 'tipo' => 'followup', 'etapa' => 'abordado', 'dia' => $day,
                'canal' => $channel, 'numero' => $phone, 'instagram' => $row['instagram'] ?? null,
                'texto' => $this->text($id, $day, $channel), 'notas' => (string) $row['notas'], 'quando' => $row['proxima_acao_em'],
                'na_fila_email' => $channel === 'email' && $this->email->queuedFollowUp($id, $day)];
        }

        return $items;
    }

    /** WhatsApp ou DM do follow-up, enviados por você. */
    public function markDone(int $id, int $day, string $channel): void
    {
        $company = $this->companies->find($id) ?? throw new ValidationException(['lead' => 'Lead não encontrado.']);
        if (!in_array($day, [3, 7], true)) {
            throw new ValidationException(['dia' => 'Follow-up inválido.']);
        }
        if ($this->daily->isSuppressed($id)) {
            throw new ValidationException(['lead' => 'Este lead está na lista de supressão.']);
        }
        if ($channel === 'email') {
            $this->email->markSent($id, $day);

            return;
        }
        $channel = $channel === 'instagram_dm' ? 'instagram_dm' : 'whatsapp';
        $strategy = $this->daily->latestStrategy($id);
        $this->daily->recordContact([
            'company_id' => $id, 'strategy_id' => $strategy === null ? null : (int) $strategy['id'], 'canal' => $channel,
            'destino' => $channel === 'whatsapp' ? (string) ($company['telefone_celular'] ?: $company['telefone_normalizado']) : (string) $company['instagram'],
            'corpo' => $this->text($id, $day, $channel), 'followup_dia' => $day,
        ]);
        $this->actions->afterContact($id, $channel, $day);
    }

    private function text(int $id, int $day, string $channel): string
    {
        $strategy = $this->daily->latestStrategy($id);
        $followUps = $strategy === null ? [] : (json_decode((string) $strategy['json_ia'], true)['followups'] ?? []);
        foreach ($followUps as $f) {
            if (($f['dia'] ?? 0) === $day && ($channel === 'email') === (($f['canal'] ?? '') === 'email')) {
                return (string) $f['texto'];
            }
        }

        return 'Olá, tudo bem? Passando só para saber se você viu minha mensagem. Se tiver interesse, te apresento meu portfólio.';
    }
}
