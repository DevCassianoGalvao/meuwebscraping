<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;

final class CampaignRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function count(): int
    {
        return (int) $this->pdo->query('SELECT COUNT(*) FROM campaigns')->fetchColumn();
    }

    /** @return list<array<string,mixed>> */
    public function all(): array
    {
        return $this->pdo->query(
            'SELECT c.*, p.nome AS playbook_nome FROM campaigns c LEFT JOIN playbooks p ON p.id = c.playbook_id ORDER BY c.id'
        )->fetchAll();
    }

    /** @return array<string,mixed>|null */
    public function find(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM campaigns WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /** @param array<string,mixed> $data colunas já validadas */
    public function insert(array $data): int
    {
        $columns = array_keys($data);
        $this->pdo->prepare(
            'INSERT INTO campaigns (' . implode(', ', $columns) . ') VALUES (:' . implode(', :', $columns) . ')'
        )->execute($data);

        return (int) $this->pdo->lastInsertId();
    }

    /** @param array<string,mixed> $data colunas já validadas (os nomes vêm do serviço, nunca de fora) */
    public function update(int $id, array $data): void
    {
        $set = implode(', ', array_map(static fn (string $c) => "{$c} = :{$c}", array_keys($data)));
        $this->pdo->prepare("UPDATE campaigns SET {$set} WHERE id = :id")->execute($data + ['id' => $id]);
    }

    /**
     * Última busca de cada bairro da campanha ('' = cidade toda).
     *
     * @return array<string,string> bairro => situação
     */
    public function neighborhoodStatuses(int $id): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT COALESCE(bairro, '') AS bairro, status FROM searches WHERE campaign_id = :id AND tipo = 'maps' ORDER BY id"
        );
        $stmt->execute(['id' => $id]);
        $statuses = [];
        foreach ($stmt->fetchAll() as $row) {
            $statuses[$row['bairro']] = $row['status'];
        }

        return $statuses;
    }

    /** @return array{itens:int, novos:int, quando:string}|null resultado da última busca concluída */
    public function lastYield(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            "SELECT DATE(MAX(created_at)) FROM searches WHERE campaign_id = :id AND status = 'pronto' AND tipo IN ('maps', 'instagram', 'tiktok', 'cnpj')"
        );
        $stmt->execute(['id' => $id]);
        $day = $stmt->fetchColumn();
        if (!$day) {
            return null;
        }
        // Novos = empresas criadas a partir de uma busca daquele dia.
        $stmt = $this->pdo->prepare(
            "SELECT COUNT(DISTINCT r.company_id) AS itens,
                    COUNT(DISTINCT IF(c.created_at >= b.created_at, c.id, NULL)) AS novos
             FROM searches b
             JOIN apify_runs a ON a.search_id = b.id
             JOIN raw_payloads r ON r.apify_run_id = a.id
             JOIN companies c ON c.id = r.company_id
             WHERE b.campaign_id = :id AND b.status = 'pronto' AND b.tipo IN ('maps', 'instagram', 'tiktok', 'cnpj') AND DATE(b.created_at) = :dia"
        );
        $stmt->execute(['id' => $id, 'dia' => $day]);
        $row = $stmt->fetch();

        return ['itens' => (int) $row['itens'], 'novos' => (int) $row['novos'], 'quando' => $day];
    }

    /** Há busca desta campanha (ou de qualquer uma) ainda coletando, ou lead dela sem diagnóstico? */
    public function running(?int $id = null): int
    {
        $stmt = $this->pdo->prepare(
            "SELECT COUNT(*) FROM searches WHERE status IN ('pendente', 'coletando', 'importando')
             AND created_at >= DATE_SUB(NOW(), INTERVAL 1 DAY) AND (:todas = 1 OR campaign_id = :id)"
        );
        $stmt->execute(['todas' => $id === null ? 1 : 0, 'id' => $id ?? 0]);

        return (int) $stmt->fetchColumn();
    }

    /** @return array{busca:int, job:int} últimos ids, para separar o que uma rodada criou */
    public function lastIds(): array
    {
        return [
            'busca' => (int) $this->pdo->query('SELECT COALESCE(MAX(id), 0) FROM searches')->fetchColumn(),
            'job' => (int) $this->pdo->query('SELECT COALESCE(MAX(id), 0) FROM jobs')->fetchColumn(),
        ];
    }

    /** @return list<array{tipo:string, bairro:?string, status:string, itens:?int}> */
    public function searchesAfter(int $campaignId, int $searchId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT tipo, bairro, status, itens FROM searches WHERE campaign_id = :c AND id > :s ORDER BY id'
        );
        $stmt->execute(['c' => $campaignId, 's' => $searchId]);

        return $stmt->fetchAll();
    }

    /** @return list<array{tipo:string, status:string, erro:string}> erros de jobs criados depois de $jobId */
    public function jobErrorsAfter(int $jobId): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT tipo, status, ultimo_erro AS erro FROM jobs
             WHERE id > :id AND ultimo_erro IS NOT NULL AND status <> 'concluido' ORDER BY id DESC LIMIT 5"
        );
        $stmt->execute(['id' => $jobId]);

        return $stmt->fetchAll();
    }

    /** @param list<string> $types jobs desses tipos que ainda vão rodar */
    public function openJobs(array $types): int
    {
        $marks = implode(',', array_fill(0, count($types), '?'));
        $stmt = $this->pdo->prepare(
            "SELECT COUNT(*) FROM jobs WHERE status IN ('pendente', 'executando') AND tipo IN ({$marks})"
        );
        $stmt->execute($types);

        return (int) $stmt->fetchColumn();
    }

    /** @return array{empresas:int, com_nota:int} empresas já encontradas pela campanha */
    public function funnel(int $campaignId, int $minimumScore): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT COUNT(*) AS empresas, COALESCE(SUM(s.total >= :nota), 0) AS com_nota
             FROM companies c LEFT JOIN scores s ON s.company_id = c.id
             WHERE EXISTS (SELECT 1 FROM raw_payloads r
                           JOIN apify_runs a ON a.id = r.apify_run_id
                           JOIN searches b ON b.id = a.search_id
                           WHERE r.company_id = c.id AND b.campaign_id = :campanha)'
        );
        $stmt->execute(['nota' => $minimumScore, 'campanha' => $campaignId]);
        $row = $stmt->fetch();

        return ['empresas' => (int) $row['empresas'], 'com_nota' => (int) $row['com_nota']];
    }

    public function pendingMessageJobs(): int
    {
        return (int) $this->pdo->query(
            "SELECT COUNT(*) FROM jobs WHERE tipo = 'ai.strategy' AND status IN ('pendente', 'executando') AND executar_em <= NOW()"
        )->fetchColumn();
    }

    public function hasPendingBatch(int $campaignId): bool
    {
        $stmt = $this->pdo->prepare(
            "SELECT COUNT(*) FROM jobs WHERE tipo = 'instagram.batch' AND status = 'pendente'
             AND CAST(JSON_UNQUOTE(JSON_EXTRACT(payload_json, '$.campaign_id')) AS UNSIGNED) = :id"
        );
        $stmt->bindValue('id', $campaignId, PDO::PARAM_INT);
        $stmt->execute();

        return (int) $stmt->fetchColumn() > 0;
    }

    /** Há quantos dias foi a última busca deste tipo que não falhou (null = nunca). */
    public function daysSinceSearch(int $campaignId, string $type): ?int
    {
        $stmt = $this->pdo->prepare(
            "SELECT DATEDIFF(CURDATE(), DATE(MAX(created_at))) FROM searches
             WHERE campaign_id = :id AND tipo = :tipo AND status NOT IN ('falhou', 'bloqueada')"
        );
        $stmt->execute(['id' => $campaignId, 'tipo' => $type]);
        $days = $stmt->fetchColumn();

        return $days === null || $days === false ? null : (int) $days;
    }

    public function pendingLeadJobs(): int
    {
        return (int) $this->pdo->query(
            "SELECT COUNT(*) FROM jobs WHERE status IN ('pendente', 'executando')
             AND (tipo = 'instagram.batch'
                  OR (tipo IN ('enrich.contacts', 'enrich.instagram', 'enrich.cnpj', 'diagnose') AND executar_em <= NOW()))"
        )->fetchColumn();
    }
}
