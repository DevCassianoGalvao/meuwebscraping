<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;

/** E-mails na tabela outreach. followup_dia NULL = primeiro contato. */
final class EmailRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return list<array<string,mixed>> */
    public function waiting(string $today): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT c.id, c.nome, c.email, c.bairro, c.cidade, s.faixa, s.total, t.email_assunto, t.email_corpo, t.confianca, t.provider
             FROM daily_queue q
             JOIN companies c ON c.id = q.company_id
             LEFT JOIN scores s ON s.company_id = c.id
             JOIN strategies t ON t.id = (SELECT MAX(id) FROM strategies WHERE company_id = c.id)
             WHERE q.status NOT IN ('descartado', 'guardado') AND q.fila_data <= :hoje AND c.email IS NOT NULL
               AND t.email_assunto <> '' AND t.email_corpo <> ''
               AND NOT EXISTS (SELECT 1 FROM outreach o WHERE o.company_id = c.id AND o.canal = 'email')
               AND NOT EXISTS (SELECT 1 FROM pipeline p WHERE p.company_id = c.id AND p.etapa IN ('respondeu', 'reuniao', 'proposta', 'ganho', 'perdido'))
               AND NOT EXISTS (SELECT 1 FROM suppression x WHERE (x.tipo = 'email' AND x.valor = LOWER(c.email))
                    OR (x.tipo = 'telefone' AND (x.valor = c.telefone_normalizado OR x.valor = c.telefone_celular))
                    OR (x.tipo = 'dominio' AND (x.valor = c.dominio OR x.valor = LOWER(SUBSTRING_INDEX(c.email, '@', -1))))
                    OR (x.tipo = 'instagram' AND x.valor = c.instagram))
             ORDER BY s.total DESC, c.id"
        );
        $stmt->execute(['hoje' => $today]);

        return $stmt->fetchAll();
    }

    public function hasFirstContact(int $companyId): bool
    {
        $stmt = $this->pdo->prepare(
            "SELECT COUNT(*) FROM outreach WHERE company_id = ? AND canal = 'email' AND followup_dia IS NULL
             AND status IN ('fila', 'enviado', 'respondeu', 'bounce')"
        );
        $stmt->execute([$companyId]);

        return (int) $stmt->fetchColumn() > 0;
    }

    public function enqueue(int $companyId, ?int $strategyId, string $to, string $subject, string $body, ?int $followUpDay = null): void
    {
        $this->pdo->prepare(
            "INSERT INTO outreach (company_id, strategy_id, canal, status, destino, assunto, corpo, followup_dia, agendado_para)
             VALUES (?, ?, 'email', 'fila', ?, ?, ?, ?, NOW())"
        )->execute([$companyId, $strategyId, mb_strtolower($to), mb_substr($subject, 0, 120), $body, $followUpDay]);
        if ($strategyId !== null) {
            $this->pdo->prepare("UPDATE strategies SET status = 'aprovada' WHERE id = ?")->execute([$strategyId]);
        }
    }

    /** @return array<string,mixed>|null o primeiro e-mail (não follow-up) mais recente */
    public function firstContact(int $companyId): ?array
    {
        $stmt = $this->pdo->prepare(
            "SELECT status, enviado_em, erro FROM outreach WHERE company_id = ? AND canal = 'email' AND followup_dia IS NULL
             AND status <> 'cancelado' ORDER BY id DESC LIMIT 1"
        );
        $stmt->execute([$companyId]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /** Uma nova aprovação substitui a tentativa que deu erro. */
    public function clearFailed(int $companyId, ?int $followUpDay): void
    {
        $this->pdo->prepare(
            "DELETE FROM outreach WHERE company_id = ? AND canal = 'email' AND status = 'erro' AND followup_dia <=> ?"
        )->execute([$companyId, $followUpDay]);
    }

    /** Enviados pela fila (os do Gmail não têm agendamento). */
    public function sentBySmtpOn(string $date): int
    {
        $stmt = $this->pdo->prepare(
            "SELECT COUNT(*) FROM outreach WHERE canal = 'email' AND status IN ('enviado', 'respondeu') AND agendado_para IS NOT NULL
             AND enviado_em >= ? AND enviado_em < ? + INTERVAL 1 DAY"
        );
        $stmt->execute([$date, $date]);

        return (int) $stmt->fetchColumn();
    }

    /** @return array<string,mixed>|null */
    public function nextQueued(): ?array
    {
        $row = $this->pdo->query(
            "SELECT * FROM outreach WHERE canal = 'email' AND status = 'fila' AND agendado_para <= NOW() ORDER BY agendado_para, id LIMIT 1"
        )->fetch();

        return $row === false ? null : $row;
    }

    public function markSent(int $outreachId): void
    {
        $this->pdo->prepare("UPDATE outreach SET status = 'enviado', enviado_em = NOW(), erro = NULL WHERE id = ?")->execute([$outreachId]);
    }

    public function fail(int $outreachId, string $status, string $error): void
    {
        $this->pdo->prepare('UPDATE outreach SET status = ?, erro = ? WHERE id = ?')->execute([$status, mb_substr($error, 0, 500), $outreachId]);
    }

    /** @return list<array<string,mixed>> fila e últimos envios, para a tela de e-mails */
    public function recent(int $limit = 100): array
    {
        return $this->pdo->query(
            "SELECT o.id, o.company_id, c.nome, o.destino, o.assunto, o.status, o.followup_dia, o.agendado_para, o.enviado_em, o.erro
             FROM outreach o JOIN companies c ON c.id = o.company_id
             WHERE o.canal = 'email' AND (o.status = 'fila' OR o.updated_at >= NOW() - INTERVAL 14 DAY)
             ORDER BY (o.status = 'fila') DESC, o.id DESC LIMIT " . max(1, $limit)
        )->fetchAll();
    }

    public function queued(int $companyId, ?int $followUpDay): bool
    {
        $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM outreach WHERE company_id = ? AND canal = 'email' AND status = 'fila' AND followup_dia <=> ?");
        $stmt->execute([$companyId, $followUpDay]);

        return (int) $stmt->fetchColumn() > 0;
    }

    public function cancel(int $companyId): bool
    {
        $stmt = $this->pdo->prepare("DELETE FROM outreach WHERE company_id = ? AND canal = 'email' AND status = 'fila'");
        $stmt->execute([$companyId]);

        return $stmt->rowCount() > 0;
    }
}
