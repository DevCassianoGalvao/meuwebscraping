<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Services\Apify\SpendLedger;
use Closure;
use PDO;
use Throwable;

/** Buscas, runs da Apify e dados brutos coletados. */
final class CollectionRepository implements SpendLedger
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function transaction(Closure $action): mixed
    {
        $this->pdo->beginTransaction();
        try {
            $result = $action();
            $this->pdo->commit();

            return $result;
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    /** @param array<string,mixed> $data colunas da tabela searches */
    public function insertSearch(array $data): int
    {
        $this->pdo->prepare(
            'INSERT INTO searches (campaign_id, tipo, termo, cidade, uf, bairro, params_json, custo_estimado_usd)
             VALUES (:campaign_id, :tipo, :termo, :cidade, :uf, :bairro, :params_json, :custo_estimado_usd)'
        )->execute($data);

        return (int) $this->pdo->lastInsertId();
    }

    /** @return array<string,mixed>|null */
    public function search(int $id): ?array
    {
        return $this->one('SELECT * FROM searches WHERE id = :id', ['id' => $id]);
    }

    /**
     * Muda a situação só se ela ainda for a esperada: é o que impede webhook e polling
     * de dispararem a mesma etapa duas vezes.
     */
    public function moveSearch(int $id, string $from, string $to): bool
    {
        $stmt = $this->pdo->prepare('UPDATE searches SET status = :para WHERE id = :id AND status = :de');
        $stmt->execute(['para' => $to, 'id' => $id, 'de' => $from]);

        return $stmt->rowCount() === 1;
    }

    public function finishSearch(int $id, string $status, int $items, float $costUsd): void
    {
        $this->pdo->prepare('UPDATE searches SET status = :status, itens = :itens, custo_usd = :custo WHERE id = :id')
            ->execute(['status' => $status, 'itens' => $items, 'custo' => $costUsd, 'id' => $id]);
    }

    public function insertRun(int $searchId, string $actorId, string $runId, ?string $datasetId, string $status): int
    {
        $this->pdo->prepare(
            'INSERT INTO apify_runs (search_id, actor_id, run_id, dataset_id, status, iniciado_em)
             VALUES (:search, :actor, :run, :dataset, :status, NOW())'
        )->execute(['search' => $searchId, 'actor' => $actorId, 'run' => $runId, 'dataset' => $datasetId, 'status' => $status]);

        return (int) $this->pdo->lastInsertId();
    }

    /** @return array<string,mixed>|null com idade_segundos calculada pelo banco */
    public function run(int $id): ?array
    {
        return $this->one(
            'SELECT *, TIMESTAMPDIFF(SECOND, iniciado_em, NOW()) AS idade_segundos FROM apify_runs WHERE id = :id',
            ['id' => $id],
        );
    }

    /** @return array<string,mixed>|null */
    public function runByApifyId(string $runId): ?array
    {
        return $this->one('SELECT * FROM apify_runs WHERE run_id = :run', ['run' => $runId]);
    }

    public function searchHasRun(int $searchId): bool
    {
        return $this->one('SELECT id FROM apify_runs WHERE search_id = :id LIMIT 1', ['id' => $searchId]) !== null;
    }

    public function updateRun(int $id, string $status, ?string $datasetId, float $costUsd, bool $finished): void
    {
        // GREATEST: a Apify consolida o custo com atraso e ele nunca deve diminuir aqui.
        $this->pdo->prepare(
            'UPDATE apify_runs SET status = :status, dataset_id = COALESCE(:dataset, dataset_id),
                    custo_usd = GREATEST(custo_usd, :custo),
                    finalizado_em = IF(:terminou = 1, COALESCE(finalizado_em, NOW()), finalizado_em)
             WHERE id = :id'
        )->execute(['status' => $status, 'dataset' => $datasetId, 'custo' => $costUsd, 'terminou' => $finished ? 1 : 0, 'id' => $id]);
    }

    /** Avança o contador de itens só a partir do ponto esperado (importação sem duplicar). */
    public function advanceRunItems(int $id, int $from, int $count): bool
    {
        $row = $this->one('SELECT itens FROM apify_runs WHERE id = :id FOR UPDATE', ['id' => $id]);
        if ($row === null || (int) $row['itens'] !== $from) {
            return false;
        }
        $this->pdo->prepare('UPDATE apify_runs SET itens = :itens WHERE id = :id')
            ->execute(['itens' => $from + $count, 'id' => $id]);

        return true;
    }

    /** @param list<array<string,mixed>> $items */
    public function insertRawPayloads(int $runId, string $source, array $items): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO raw_payloads (apify_run_id, fonte, payload_json) VALUES (:run, :fonte, :payload)'
        );
        foreach ($items as $item) {
            $stmt->execute([
                'run' => $runId,
                'fonte' => $source,
                'payload' => json_encode($item, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR),
            ]);
        }
    }

    /** @return list<array<string,mixed>> */
    public function rawPayloadsOfSearch(int $searchId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT p.payload_json FROM raw_payloads p JOIN apify_runs r ON r.id = p.apify_run_id
             WHERE r.search_id = :id ORDER BY p.id'
        );
        $stmt->execute(['id' => $searchId]);

        return array_map(
            static fn (string $json) => json_decode($json, true, 512, JSON_THROW_ON_ERROR),
            $stmt->fetchAll(PDO::FETCH_COLUMN),
        );
    }

    public function spentThisMonthUsd(): float
    {
        return (float) $this->pdo->query(
            "SELECT COALESCE(SUM(custo_usd), 0) FROM apify_runs WHERE created_at >= DATE_FORMAT(NOW(), '%Y-%m-01')"
        )->fetchColumn();
    }

    public function committedUsd(): float
    {
        return (float) $this->pdo->query(
            "SELECT COALESCE(SUM(custo_estimado_usd), 0) FROM searches WHERE status = 'coletando'"
        )->fetchColumn();
    }

    /**
     * @param array<string,mixed> $params
     * @return array<string,mixed>|null
     */
    private function one(string $sql, array $params): ?array
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }
}
