<?php

declare(strict_types=1);

namespace App\Services\Jobs;

use PDO;

/** Fila na tabela jobs. A reserva usa um UPDATE atômico, que funciona em MySQL e MariaDB. */
final class PdoJobQueue implements JobQueue
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function push(string $type, array $payload = [], int $delaySeconds = 0, int $priority = 5, int $maxAttempts = 3): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO jobs (tipo, payload_json, prioridade, max_tentativas, executar_em)
             VALUES (:tipo, :payload, :prioridade, :maximo, NOW() + INTERVAL :atraso SECOND)'
        );
        $stmt->bindValue('tipo', $type);
        $stmt->bindValue('payload', json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        $stmt->bindValue('prioridade', $priority, PDO::PARAM_INT);
        $stmt->bindValue('maximo', $maxAttempts, PDO::PARAM_INT);
        $stmt->bindValue('atraso', $delaySeconds, PDO::PARAM_INT);
        $stmt->execute();

        return (int) $this->pdo->lastInsertId();
    }

    public function claim(string $worker): ?Job
    {
        $lock = $worker . ':' . bin2hex(random_bytes(6));
        $stmt = $this->pdo->prepare(
            "UPDATE jobs SET status = 'executando', travado_por = :trava, travado_em = NOW(), tentativas = tentativas + 1
             WHERE status = 'pendente' AND executar_em <= NOW()
             ORDER BY prioridade, executar_em, id LIMIT 1"
        );
        $stmt->execute(['trava' => $lock]);
        if ($stmt->rowCount() === 0) {
            return null;
        }

        $select = $this->pdo->prepare("SELECT * FROM jobs WHERE travado_por = :trava AND status = 'executando'");
        $select->execute(['trava' => $lock]);
        $row = $select->fetch();

        return $row === false ? null : self::job($row);
    }

    public function complete(int $id): void
    {
        $this->pdo->prepare(
            "UPDATE jobs SET status = 'concluido', concluido_em = NOW(), travado_por = NULL, travado_em = NULL WHERE id = :id"
        )->execute(['id' => $id]);
    }

    public function retry(int $id, string $error, int $delaySeconds): void
    {
        $stmt = $this->pdo->prepare(
            "UPDATE jobs SET status = 'pendente', ultimo_erro = :erro, travado_por = NULL, travado_em = NULL,
                    executar_em = NOW() + INTERVAL :atraso SECOND WHERE id = :id"
        );
        $stmt->bindValue('erro', mb_substr($error, 0, 2000));
        $stmt->bindValue('atraso', $delaySeconds, PDO::PARAM_INT);
        $stmt->bindValue('id', $id, PDO::PARAM_INT);
        $stmt->execute();
    }

    public function fail(int $id, string $error): void
    {
        $this->pdo->prepare(
            "UPDATE jobs SET status = 'falhou', ultimo_erro = :erro, travado_por = NULL, travado_em = NULL WHERE id = :id"
        )->execute(['erro' => mb_substr($error, 0, 2000), 'id' => $id]);
    }

    public function releaseStale(int $minutes): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT * FROM jobs WHERE status = 'executando' AND travado_em < NOW() - INTERVAL :minutos MINUTE"
        );
        $stmt->bindValue('minutos', $minutes, PDO::PARAM_INT);
        $stmt->execute();

        $dead = [];
        foreach ($stmt->fetchAll() as $row) {
            $job = self::job($row);
            $error = 'A execução foi interrompida antes de terminar.';
            if ($job->attempt >= $job->maxAttempts) {
                $this->fail($job->id, $error);
                $dead[] = $job;
            } else {
                $this->retry($job->id, $error, 0);
            }
        }

        return $dead;
    }

    /** @param array<string,mixed> $row */
    private static function job(array $row): Job
    {
        return new Job(
            (int) $row['id'],
            $row['tipo'],
            json_decode((string) $row['payload_json'], true) ?: [],
            (int) $row['tentativas'],
            (int) $row['max_tentativas'],
        );
    }
}
