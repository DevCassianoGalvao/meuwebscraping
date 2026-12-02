<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\AuditLogRepository;
use App\Repositories\CompanyRepository;
use App\Repositories\DailyRepository;
use DateTimeImmutable;

/**
 * Tudo o que se faz com um lead. As telas (e, na Fase 3, as ferramentas MCP) usam estes métodos.
 * Nada aqui envia mensagem: só registra o que você fez.
 */
final class LeadActions
{
    public const STAGES = ['novo', 'abordado', 'respondeu', 'reuniao', 'proposta', 'ganho', 'perdido'];
    private const FIRST_FOLLOW_UP_DAYS = 3;
    private const SECOND_FOLLOW_UP_DAYS = 7;

    public function __construct(
        private readonly DailyRepository $daily,
        private readonly CompanyRepository $companies,
        private readonly Suppression $suppression,
        private readonly AuditLogRepository $audit,
    ) {
    }

    public function saveMessages(int $id, string $whatsapp, ?string $subject = null, ?string $body = null): void
    {
        $strategy = $this->daily->latestStrategy($id) ?? throw new ValidationException(['lead' => 'Este lead não tem mensagem.']);
        $whatsapp = trim($whatsapp);
        if ($whatsapp === '' || mb_strlen($whatsapp) > 2000) {
            throw new ValidationException(['whatsapp' => 'A mensagem não pode ficar vazia nem passar de 2.000 caracteres.']);
        }
        $subject = mb_substr(trim($subject ?? (string) $strategy['email_assunto']), 0, 120);
        $body = mb_substr(trim($body ?? (string) $strategy['email_corpo']), 0, 5000);
        $this->daily->updateMessages((int) $strategy['id'], $whatsapp, $subject, $body);
    }

    public function openedWhatsApp(int $id): void
    {
        $this->require($id);
        $this->assertContactable($id);
        $this->daily->markWhatsAppOpened($id);
        $this->daily->event($id, 'whatsapp_aberto');
    }

    /** Botão "Enviei": registra o contato, move para Abordado e agenda o follow-up do dia 3. */
    public function markSent(int $id): void
    {
        $company = $this->require($id);
        $this->assertContactable($id);
        if (($this->daily->entry($id)['status'] ?? null) === 'abordado') {
            return; // clique repetido
        }
        $strategy = $this->daily->latestStrategy($id);
        $phone = (string) ($company['telefone_celular'] ?: $company['telefone_normalizado']);
        // Sem telefone, o contato foi pela DM do Instagram (enviada por você).
        $channel = $phone === '' && !empty($company['instagram']) ? 'instagram_dm' : 'whatsapp';
        if ($channel === 'whatsapp' && $phone === '') {
            throw new ValidationException(['lead' => 'Este lead não tem telefone nem Instagram.']);
        }
        $this->daily->recordSent(
            $id,
            $strategy === null ? null : (int) $strategy['id'],
            $channel,
            $channel === 'whatsapp' ? $phone : (string) $company['instagram'],
            (string) ($strategy[$channel === 'whatsapp' ? 'whatsapp' : 'dm'] ?? ''),
        );
        $this->afterContact($id, $channel, null);
    }

    /**
     * Depois de qualquer contato (WhatsApp, DM, e-mail pelo Gmail ou pelo SMTP, follow-up): funil,
     * fila do dia, próximo follow-up e histórico. No máximo três toques: primeiro, dia 3 e dia 7.
     */
    public function afterContact(int $id, string $channel, ?int $followUpDay, string $origin = 'painel'): void
    {
        $pipeline = $this->daily->pipeline($id);
        $stage = $pipeline['etapa'] ?? 'novo';
        if (in_array($stage, ['novo', 'abordado'], true)) {
            $next = match ($followUpDay) {
                null => $stage === 'abordado' && !empty($pipeline['proxima_acao_em'])
                    ? $pipeline['proxima_acao_em']
                    : (new DateTimeImmutable('+' . self::FIRST_FOLLOW_UP_DAYS . ' days'))->format('Y-m-d 09:00:00'),
                3 => $this->dayOf($id, self::SECOND_FOLLOW_UP_DAYS),
                default => null,
            };
            $this->daily->setPipeline($id, 'abordado', $next);
        }
        if ($this->daily->entry($id) !== null && in_array($this->daily->entry($id)['status'] ?? '', ['pendente', 'guardado'], true)) {
            $this->daily->setStatus($id, 'abordado');
        }
        $this->daily->event($id, $followUpDay === null ? 'enviei' : 'followup', ['canal' => $channel] + ($followUpDay === null ? [] : ['dia' => $followUpDay]));
        if ($origin !== 'painel') {
            $this->audit->add($origin, 'leads.contato', ['id' => $id, 'canal' => $channel, 'dia' => $followUpDay], 'ok');
        }
    }

    /** Follow-up pulado: o próximo (dia 7) continua de pé; depois do dia 7, a sequência acaba. */
    public function skipFollowUp(int $id, int $day): void
    {
        $this->require($id);
        $pipeline = $this->daily->pipeline($id);
        if (($pipeline['etapa'] ?? '') !== 'abordado') {
            return;
        }
        $this->daily->setPipeline($id, 'abordado', $day === 3 ? $this->dayOf($id, self::SECOND_FOLLOW_UP_DAYS) : null);
        $this->daily->event($id, 'followup_pulado', ['dia' => $day]);
    }

    /** Data do follow-up contada a partir do primeiro contato, nunca antes de amanhã. */
    private function dayOf(int $id, int $days): string
    {
        $first = $this->daily->firstContact($id) ?? date('Y-m-d');
        $date = (new DateTimeImmutable($first))->modify("+{$days} days");
        $tomorrow = new DateTimeImmutable('tomorrow');

        return max($date, $tomorrow)->format('Y-m-d 09:00:00');
    }

    /** Botão "Abrir DM": só registra; o envio é seu, no Instagram. */
    public function openedDirectMessage(int $id): void
    {
        $this->require($id);
        $this->assertContactable($id);
        $this->daily->event($id, 'dm_aberta');
    }

    public function discard(int $id): void
    {
        $this->require($id);
        if ($this->daily->entry($id) === null) {
            $this->daily->enqueue($id, null, date('Y-m-d'));
        }
        $this->daily->setStatus($id, 'descartado');
        $this->daily->event($id, 'descartado');
    }

    /** "Desfazer" de Enviei ou Descartar: o lead volta para a fila. */
    public function undo(int $id): void
    {
        $this->require($id);
        $status = $this->daily->entry($id)['status'] ?? null;
        if ($status === 'abordado') {
            $this->daily->removeSentToday($id, 'whatsapp');
            $this->daily->removeSentToday($id, 'instagram_dm');
            if (($this->daily->pipeline($id)['etapa'] ?? null) === 'abordado') {
                $this->daily->setPipeline($id, 'novo', null);
            }
        } elseif ($status !== 'descartado') {
            return;
        }
        $this->daily->setStatus($id, 'pendente');
        $this->daily->event($id, 'desfeito');
    }

    /** Tela Leads: coloca na fila de hoje quem ainda não passou por fila nenhuma. */
    public function queueToday(int $id): bool
    {
        $this->require($id);
        $status = $this->daily->entry($id)['status'] ?? null;
        if (in_array($status, ['pendente', 'abordado'], true) || $this->daily->isSuppressed($id) || $this->daily->firstContact($id) !== null) {
            return false;
        }
        // Guardado ou descartado volta; quem nunca passou pela fila entra.
        if ($status === null) {
            $this->daily->enqueue($id, null, date('Y-m-d'));
        } else {
            $this->daily->restoreOne($id, date('Y-m-d'));
        }
        $this->daily->event($id, 'fila');

        return true;
    }

    /** Tira da fila sem descartar: o lead fica guardado até você trazer de volta. */
    public function park(int $id): bool
    {
        $this->require($id);
        if (($this->daily->entry($id)['status'] ?? null) !== 'pendente') {
            return false;
        }
        $this->daily->setStatus($id, 'guardado');
        $this->daily->event($id, 'guardado');

        return true;
    }

    /** @return int quantos voltaram para a fila de hoje */
    public function restoreCampaign(int $campaignId): int
    {
        $count = $this->daily->restoreParked($campaignId, date('Y-m-d'));
        if ($count > 0) {
            $this->audit->add('painel', 'fila.trazer', ['campanha' => $campaignId, 'leads' => $count], 'ok');
        }

        return $count;
    }

    /** Encerra o contato: etapa Perdido, sem próximo retorno. Anotações ficam. */
    public function close(int $id): void
    {
        $this->changeStage($id, 'perdido', null, null);
    }

    public function changeStage(int $id, string $stage, ?string $nextDate, ?string $notes): void
    {
        $this->require($id);
        $errors = [];
        if (!in_array($stage, self::STAGES, true)) {
            $errors['etapa'] = 'Etapa inválida.';
        }
        $nextDate = trim((string) $nextDate) ?: null;
        if ($nextDate !== null) {
            $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $nextDate);
            if ($parsed === false || $parsed->format('Y-m-d') !== $nextDate) {
                $errors['proxima_acao'] = 'Data inválida.';
            }
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }
        $previous = $this->daily->pipeline($id)['etapa'] ?? 'novo';
        $this->daily->setPipeline($id, $stage, $nextDate === null ? null : "{$nextDate} 09:00:00", $notes === null ? null : mb_substr($notes, 0, 5000));
        if ($previous !== $stage) {
            // Qualquer resposta encerra a sequência e conta nos indicadores.
            $this->daily->event($id, $stage === 'respondeu' ? 'respondeu' : 'etapa_alterada', ['de' => $previous, 'para' => $stage]);
            if ($stage !== 'novo' && ($this->daily->entry($id)['status'] ?? null) === 'pendente') {
                $this->daily->setStatus($id, 'abordado');
            }
        }
    }

    /** Acrescenta uma anotação datada, sem apagar as anteriores. */
    public function addNote(int $id, string $text): void
    {
        $this->require($id);
        $text = trim($text);
        if ($text === '' || mb_strlen($text) > 2000) {
            throw new ValidationException(['texto' => 'A anotação precisa ter de 1 a 2.000 caracteres.']);
        }
        $current = $this->daily->pipeline($id);
        $notes = trim(($current['notas'] ?? '') . "\n" . date('d/m H:i') . ' · ' . $text);
        $this->daily->setPipeline($id, $current['etapa'] ?? 'novo', $current['proxima_acao_em'] ?? null, mb_substr($notes, -5000));
        $this->daily->event($id, 'nota');
    }

    /** "Não contatar": e-mail, telefones e domínio entram na supressão para sempre. */
    public function doNotContact(int $id): void
    {
        $company = $this->require($id);
        $values = array_unique(array_filter([
            $company['email'], $company['telefone_celular'], $company['telefone_normalizado'], $company['dominio'],
            empty($company['instagram']) ? null : '@' . $company['instagram'],
        ]));
        foreach ($values as $value) {
            if (Suppression::normalize((string) $value) !== null) {
                $this->suppression->add((string) $value, 'pediu para não ser contatado');
            }
        }
        if ($this->daily->entry($id) !== null) {
            $this->daily->setStatus($id, 'descartado');
        }
        $this->daily->setPipeline($id, 'perdido', null);
        $this->daily->event($id, 'nao_contatar');
        $this->audit->add('painel', 'leads.nao_contatar', ['id' => $id], 'ok');
    }

    private function assertContactable(int $id): void
    {
        if ($this->daily->isSuppressed($id)) {
            throw new ValidationException(['lead' => 'Este lead está na lista de supressão.']);
        }
    }

    /** @return array<string,mixed> */
    private function require(int $id): array
    {
        return $this->companies->find($id) ?? throw new ValidationException(['lead' => 'Lead não encontrado.']);
    }
}
