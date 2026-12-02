<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;

/** Fila do dia, mensagens, contatos feitos e histórico de cada lead. */
final class DailyRepository
{
    /** Exclui quem está na lista de supressão, por e-mail, telefone ou domínio. */
    private const NOT_SUPPRESSED = "NOT EXISTS (
        SELECT 1 FROM suppression x WHERE
            (x.tipo = 'email' AND x.valor = LOWER(c.email))
            OR (x.tipo = 'telefone' AND (x.valor = c.telefone_normalizado OR x.valor = c.telefone_celular))
            OR (x.tipo = 'dominio' AND x.valor = c.dominio)
            OR (x.tipo = 'instagram' AND x.valor = c.instagram)
    )";

    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * Leads encontrados por uma campanha que ainda não entraram em fila nenhuma.
     *
     * @return list<array<string,mixed>> melhores primeiro, com "sinais" (códigos separados por vírgula)
     */
    public function candidates(int $campaignId, int $minimumScore): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT c.*, s.total, (SELECT GROUP_CONCAT(g.codigo) FROM signals g WHERE g.company_id = c.id) AS sinais
             FROM companies c
             JOIN scores s ON s.company_id = c.id
             JOIN pipeline p ON p.company_id = c.id
             WHERE p.etapa = :etapa AND s.total >= :nota AND c.anonimizado_em IS NULL
               AND EXISTS (SELECT 1 FROM raw_payloads r
                           JOIN apify_runs a ON a.id = r.apify_run_id
                           JOIN searches b ON b.id = a.search_id
                           WHERE r.company_id = c.id AND b.campaign_id = :campanha)
               AND NOT EXISTS (SELECT 1 FROM daily_queue q WHERE q.company_id = c.id)
               AND NOT EXISTS (SELECT 1 FROM outreach o WHERE o.company_id = c.id)
               AND ' . self::NOT_SUPPRESSED . '
             ORDER BY s.total DESC, c.avaliacoes DESC, c.id'
        );
        $stmt->execute(['etapa' => 'novo', 'nota' => $minimumScore, 'campanha' => $campaignId]);

        return $stmt->fetchAll();
    }

    public function addedOn(int $campaignId, string $date): int
    {
        return (int) $this->value(
            'SELECT COUNT(*) FROM daily_queue WHERE campaign_id = :c AND fila_data = :d',
            ['c' => $campaignId, 'd' => $date],
        );
    }

    public function enqueue(int $companyId, ?int $campaignId, string $date): void
    {
        $this->execute(
            'INSERT IGNORE INTO daily_queue (company_id, campaign_id, fila_data) VALUES (:e, :c, :d)',
            ['e' => $companyId, 'c' => $campaignId, 'd' => $date],
        );
    }

    /** @return list<array<string,mixed>> pendentes de dias anteriores no topo, depois por nota */
    public function queue(string $today): array
    {
        return $this->all(
            'SELECT c.id, c.nome, c.segmento, c.bairro, c.cidade, c.uf, c.nota, c.avaliacoes, c.telefone, c.telefone_celular,
                    c.telefone_normalizado, c.email, c.instagram, c.website,
                    q.fila_data, q.whatsapp_aberto_em, q.campaign_id, c.id AS company_id, s.total, s.faixa, y.oferta_principal AS oferta,
                    t.id AS strategy_id, t.whatsapp, t.dm, t.confianca, t.provider, t.oferta_principal AS oferta_estrategia
             FROM daily_queue q
             JOIN companies c ON c.id = q.company_id
             LEFT JOIN scores s ON s.company_id = c.id
             LEFT JOIN playbooks y ON y.id = s.playbook_id
             LEFT JOIN strategies t ON t.id = (SELECT MAX(id) FROM strategies WHERE company_id = c.id)
             WHERE q.status = :status AND q.fila_data <= :hoje AND ' . self::NOT_SUPPRESSED . '
             ORDER BY (q.fila_data < :hoje2) DESC, s.total DESC, c.id',
            ['status' => 'pendente', 'hoje' => $today, 'hoje2' => $today],
        );
    }

    /**
     * Tirados da fila para depois, por campanha.
     *
     * @return list<array{campanha:int, total:int}> campanha 0 = colocados à mão
     */
    public function parked(): array
    {
        return array_map(
            static fn (array $r) => ['campanha' => (int) $r['campanha'], 'total' => (int) $r['total']],
            $this->all("SELECT COALESCE(campaign_id, 0) AS campanha, COUNT(*) AS total FROM daily_queue WHERE status = 'guardado' GROUP BY COALESCE(campaign_id, 0)", []),
        );
    }

    /** Traz de volta os guardados de uma campanha, como fila de hoje. */
    public function restoreParked(int $campaignId, string $today): int
    {
        $stmt = $this->pdo->prepare(
            "UPDATE daily_queue SET status = 'pendente', fila_data = :d, resolvido_em = NULL WHERE status = 'guardado' AND COALESCE(campaign_id, 0) = :c"
        );
        $stmt->execute(['d' => $today, 'c' => $campaignId]);

        return $stmt->rowCount();
    }

    public function restoreOne(int $companyId, string $today): void
    {
        $this->execute(
            "UPDATE daily_queue SET status = 'pendente', fila_data = :d, resolvido_em = NULL, whatsapp_aberto_em = NULL WHERE company_id = :e",
            ['d' => $today, 'e' => $companyId],
        );
    }

    /**
     * @param list<int> $ids
     * @return array<int, list<array<string,mixed>>> sinais por empresa
     */
    public function signalsFor(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $marks = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $this->pdo->prepare("SELECT company_id, codigo, pontos, evidencia FROM signals WHERE company_id IN ({$marks}) ORDER BY pontos DESC, id");
        $stmt->execute($ids);
        $grouped = [];
        foreach ($stmt->fetchAll() as $row) {
            $grouped[(int) $row['company_id']][] = $row;
        }

        return $grouped;
    }

    /** @return array<string,mixed>|null */
    public function entry(int $companyId): ?array
    {
        return $this->one('SELECT * FROM daily_queue WHERE company_id = :e', ['e' => $companyId]);
    }

    public function isSuppressed(int $companyId): bool
    {
        return $this->value('SELECT COUNT(*) FROM companies c WHERE c.id = :e AND ' . self::NOT_SUPPRESSED, ['e' => $companyId]) == 0;
    }

    public function setStatus(int $companyId, string $status): void
    {
        $this->execute(
            "UPDATE daily_queue SET status = :s, resolvido_em = IF(:s2 = 'pendente', NULL, NOW()) WHERE company_id = :e",
            ['s' => $status, 's2' => $status, 'e' => $companyId],
        );
    }

    public function markWhatsAppOpened(int $companyId): void
    {
        $this->execute('UPDATE daily_queue SET whatsapp_aberto_em = NOW() WHERE company_id = :e', ['e' => $companyId]);
    }

    /* Mensagens */

    /** @return array<string,mixed>|null a versão mais recente */
    public function latestStrategy(int $companyId): ?array
    {
        return $this->one('SELECT * FROM strategies WHERE company_id = :e ORDER BY versao DESC LIMIT 1', ['e' => $companyId]);
    }

    /** @param array<string,mixed> $data */
    public function insertStrategy(array $data): void
    {
        $this->execute(
            'INSERT INTO strategies (company_id, playbook_id, versao, json_ia, oferta_principal, whatsapp, email_assunto, email_corpo, confianca, provider, modelo)
             VALUES (:company_id, :playbook_id, :versao, :json_ia, :oferta_principal, :whatsapp, :email_assunto, :email_corpo, :confianca, :provider, :modelo)',
            $data,
        );
    }

    public function updateMessages(int $strategyId, string $whatsapp, string $subject, string $body): void
    {
        $this->execute(
            'UPDATE strategies SET whatsapp = :w, email_assunto = :a, email_corpo = :c WHERE id = :id',
            ['w' => $whatsapp, 'a' => $subject, 'c' => $body, 'id' => $strategyId],
        );
    }

    public function setDirectMessage(int $strategyId, string $text): void
    {
        $this->execute('UPDATE strategies SET dm = :dm WHERE id = :id', ['dm' => $text, 'id' => $strategyId]);
    }

    /** @return list<array<string,mixed>> versões da mais nova para a mais antiga */
    public function versions(int $companyId): array
    {
        return $this->all(
            'SELECT versao, provider, created_at FROM strategies WHERE company_id = :e ORDER BY versao DESC',
            ['e' => $companyId],
        );
    }

    public function copyStrategy(int $companyId, int $version): bool
    {
        $next = 1 + (int) $this->value('SELECT COALESCE(MAX(versao), 0) FROM strategies WHERE company_id = :e', ['e' => $companyId]);
        $stmt = $this->pdo->prepare(
            'INSERT INTO strategies (company_id, playbook_id, versao, json_ia, oferta_principal, whatsapp, email_assunto, email_corpo, dm, confianca, provider, modelo)
             SELECT company_id, playbook_id, :nova, json_ia, oferta_principal, whatsapp, email_assunto, email_corpo, dm, confianca, provider, modelo
             FROM strategies WHERE company_id = :e AND versao = :v'
        );
        $stmt->execute(['nova' => $next, 'e' => $companyId, 'v' => $version]);

        return $stmt->rowCount() === 1;
    }

    /** @return list<array{canal:string, assunto:?string, texto:string}> os exemplos mais recentes do playbook */
    public function examples(int $playbookId): array
    {
        return $this->all(
            'SELECT canal, assunto, texto FROM playbook_examples WHERE playbook_id = :p AND ativo = 1 ORDER BY id DESC LIMIT 3',
            ['p' => $playbookId],
        );
    }

    public function addExample(int $playbookId, string $text): void
    {
        $exists = $this->value(
            'SELECT COUNT(*) FROM playbook_examples WHERE playbook_id = :p AND texto = :t',
            ['p' => $playbookId, 't' => $text],
        );
        if ((int) $exists === 0) {
            $this->execute(
                "INSERT INTO playbook_examples (playbook_id, canal, texto) VALUES (:p, 'whatsapp', :t)",
                ['p' => $playbookId, 't' => $text],
            );
        }
    }

    /**
     * Leads da fila ainda sem mensagem, colocados há pelo menos N minutos, que o plano B pode
     * atender (ficam de fora os que esperam o Claude).
     *
     * @return list<int>
     */
    public function withoutMessage(string $today, int $minimumAgeMinutes): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT q.company_id FROM daily_queue q
             WHERE q.status = 'pendente' AND q.fila_data <= :hoje AND q.sem_reserva = 0
               AND q.created_at <= NOW() - INTERVAL :minutos MINUTE
               AND NOT EXISTS (SELECT 1 FROM strategies t WHERE t.company_id = q.company_id)"
        );
        $stmt->bindValue('hoje', $today);
        $stmt->bindValue('minutos', $minimumAgeMinutes, PDO::PARAM_INT);
        $stmt->execute();

        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    /** @return list<int> leads da campanha na fila de hoje ainda sem mensagem */
    public function withoutMessageIn(int $campaignId, string $today): array
    {
        return array_map('intval', array_column($this->all(
            "SELECT q.company_id FROM daily_queue q
             WHERE q.campaign_id = :c AND q.status = 'pendente' AND q.fila_data <= :hoje
               AND NOT EXISTS (SELECT 1 FROM strategies t WHERE t.company_id = q.company_id)
             ORDER BY q.id",
            ['c' => $campaignId, 'hoje' => $today],
        ), 'company_id'));
    }

    public function waitForClaude(int $campaignId, string $today): void
    {
        $this->execute(
            "UPDATE daily_queue SET sem_reserva = 1 WHERE campaign_id = :c AND status = 'pendente' AND fila_data <= :hoje",
            ['c' => $campaignId, 'hoje' => $today],
        );
    }

    public function hasMessageJob(int $companyId): bool
    {
        $stmt = $this->pdo->prepare(
            "SELECT COUNT(*) FROM jobs WHERE tipo = 'ai.strategy' AND status IN ('pendente', 'executando')
             AND CAST(JSON_UNQUOTE(JSON_EXTRACT(payload_json, '$.company_id')) AS UNSIGNED) = :id"
        );
        $stmt->bindValue('id', $companyId, PDO::PARAM_INT);
        $stmt->execute();

        return (int) $stmt->fetchColumn() > 0;
    }

    /**
     * Última recusa do sistema a um texto do Claude (salvar_mensagens pelo conector), por lead.
     *
     * @param list<int> $ids
     * @return array<int,string> lead => motivo
     */
    public function claudeRefusals(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $marks = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $this->pdo->prepare(
            "SELECT CAST(JSON_UNQUOTE(JSON_EXTRACT(parametros_json, '$.id')) AS UNSIGNED) AS empresa, resultado
             FROM audit_log WHERE origem = 'mcp' AND ferramenta = 'salvar_mensagens' AND resultado LIKE 'erro:%'
               AND created_at >= NOW() - INTERVAL 7 DAY
               AND CAST(JSON_UNQUOTE(JSON_EXTRACT(parametros_json, '$.id')) AS UNSIGNED) IN ({$marks})
             ORDER BY id"
        );
        $stmt->execute($ids);
        $reasons = [];
        foreach ($stmt->fetchAll() as $row) {
            $reasons[(int) $row['empresa']] = trim(substr((string) $row['resultado'], 5));
        }

        return $reasons;
    }

    public function directMessagesOpenedToday(string $today): int
    {
        return (int) $this->value(
            "SELECT COUNT(*) FROM lead_events WHERE tipo = 'dm_aberta' AND created_at >= :d",
            ['d' => $today],
        );
    }

    /* Contatos, funil e histórico */

    public function recordSent(int $companyId, ?int $strategyId, string $channel, string $destination, string $text): void
    {
        $this->execute(
            "INSERT INTO outreach (company_id, strategy_id, canal, status, destino, corpo, enviado_em)
             VALUES (:e, :s, :canal, 'enviado', :destino, :corpo, NOW())",
            ['e' => $companyId, 's' => $strategyId, 'canal' => $channel, 'destino' => $destination, 'corpo' => $text],
        );
    }

    /** @return string|null data (Y-m-d) do primeiro contato feito */
    public function firstContact(int $companyId): ?string
    {
        $value = $this->value(
            "SELECT DATE(MIN(enviado_em)) FROM outreach WHERE company_id = :e AND status IN ('enviado', 'respondeu')",
            ['e' => $companyId],
        );

        return $value ? (string) $value : null;
    }

    /** @param array<string,mixed> $data campos de outreach */
    public function recordContact(array $data): void
    {
        $this->execute(
            "INSERT INTO outreach (company_id, strategy_id, canal, status, destino, assunto, corpo, followup_dia, enviado_em)
             VALUES (:company_id, :strategy_id, :canal, 'enviado', :destino, :assunto, :corpo, :followup_dia, NOW())",
            $data + ['strategy_id' => null, 'assunto' => null, 'followup_dia' => null],
        );
    }

    /** Desfaz só o último contato marcado hoje. */
    public function removeSentToday(int $companyId, string $channel): void
    {
        $this->execute(
            "DELETE FROM outreach WHERE company_id = :e AND canal = :canal AND status = 'enviado' AND enviado_em >= CURDATE()
             ORDER BY id DESC LIMIT 1",
            ['e' => $companyId, 'canal' => $channel],
        );
    }

    /** @return array<string,mixed>|null */
    public function pipeline(int $companyId): ?array
    {
        return $this->one('SELECT * FROM pipeline WHERE company_id = :e', ['e' => $companyId]);
    }

    public function setPipeline(int $companyId, string $stage, ?string $nextAction, ?string $notes = null): void
    {
        $this->execute(
            'INSERT INTO pipeline (company_id, etapa, proxima_acao_em, notas) VALUES (:e, :etapa, :proxima, :notas)
             ON DUPLICATE KEY UPDATE etapa = VALUES(etapa), proxima_acao_em = VALUES(proxima_acao_em),
                notas = COALESCE(VALUES(notas), notas)',
            ['e' => $companyId, 'etapa' => $stage, 'proxima' => $nextAction, 'notas' => $notes],
        );
    }

    /** @param array<string,mixed> $data */
    public function event(int $companyId, string $type, array $data = []): void
    {
        $this->execute(
            'INSERT INTO lead_events (company_id, tipo, dados_json) VALUES (:e, :t, :d)',
            ['e' => $companyId, 't' => $type, 'd' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)],
        );
    }

    /** @return list<array<string,mixed>> */
    public function events(int $companyId): array
    {
        return $this->all(
            'SELECT tipo, dados_json, created_at FROM lead_events WHERE company_id = :e ORDER BY id DESC LIMIT 50',
            ['e' => $companyId],
        );
    }

    /** @return array<string,mixed>|null */
    public function score(int $companyId): ?array
    {
        return $this->one(
            'SELECT s.*, y.nome AS playbook, y.oferta_principal FROM scores s LEFT JOIN playbooks y ON y.id = s.playbook_id WHERE s.company_id = :e',
            ['e' => $companyId],
        );
    }

    /* Indicadores */

    /** @return array{abordados:int, respostas:int, na_fila:int, faixa_a:int} */
    public function stats(string $today): array
    {
        $day = $this->one(
            "SELECT COUNT(*) AS na_fila, COALESCE(SUM(s.faixa = 'A'), 0) AS faixa_a
             FROM daily_queue q LEFT JOIN scores s ON s.company_id = q.company_id
             WHERE q.status <> 'guardado' AND ((q.status = 'pendente' AND q.fila_data <= :a) OR q.fila_data = :b OR q.resolvido_em >= :c)",
            ['a' => $today, 'b' => $today, 'c' => $today],
        );

        return [
            'abordados' => (int) $this->value(
                "SELECT COUNT(DISTINCT company_id) FROM outreach WHERE status IN ('enviado', 'respondeu') AND enviado_em >= :d",
                ['d' => $today],
            ),
            'respostas' => (int) $this->value(
                "SELECT COUNT(DISTINCT company_id) FROM lead_events
                 WHERE tipo = 'respondeu' AND created_at >= DATE_SUB(:d, INTERVAL 6 DAY)",
                ['d' => $today],
            ),
            'na_fila' => (int) $day['na_fila'],
            'faixa_a' => (int) $day['faixa_a'],
        ];
    }

    /** @param array<string,mixed> $params */
    private function execute(string $sql, array $params): void
    {
        $this->pdo->prepare($sql)->execute($params);
    }

    /** @param array<string,mixed> $params */
    private function all(string $sql, array $params): array
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll();
    }

    /** @param array<string,mixed> $params */
    private function one(string $sql, array $params): ?array
    {
        return $this->all($sql, $params)[0] ?? null;
    }

    /** @param array<string,mixed> $params */
    private function value(string $sql, array $params): mixed
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchColumn();
    }
}
