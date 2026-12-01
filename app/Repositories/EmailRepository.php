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
             WHERE q.status <> 'descartado' AND q.fila_data <= :hoje AND c.email IS NOT NULL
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
        $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM outreach WHERE company_id = ? AND canal = 'email' AND followup_dia IS NULL");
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

    public function cancel(int $companyId): bool
    {
        $stmt = $this->pdo->prepare("DELETE FROM outreach WHERE company_id = ? AND canal = 'email' AND status = 'fila'");
        $stmt->execute([$companyId]);

        return $stmt->rowCount() > 0;
    }
}
