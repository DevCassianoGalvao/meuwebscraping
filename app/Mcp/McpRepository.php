<?php

declare(strict_types=1);

namespace App\Mcp;

use PDO;

/** Credenciais do conector (token fixo e OAuth) e contagem de chamadas. Só hashes são guardados. */
final class McpRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return int|null id do token válido */
    public function validToken(string $token, array $types = ['fixo', 'acesso']): ?int
    {
        $marks = implode(',', array_fill(0, count($types), '?'));
        $stmt = $this->pdo->prepare(
            "SELECT id FROM mcp_tokens WHERE token_hash = ? AND tipo IN ({$marks}) AND revogado_em IS NULL
             AND (expira_em IS NULL OR expira_em > NOW())"
        );
        $stmt->execute([hash('sha256', $token), ...$types]);
        $id = $stmt->fetchColumn();

        return $id === false ? null : (int) $id;
    }

    public function touch(int $id): void
    {
        $this->pdo->prepare('UPDATE mcp_tokens SET ultimo_uso_em = NOW() WHERE id = ?')->execute([$id]);
    }

    public function issue(string $type, string $clientId, int $ttlSeconds): string
    {
        $token = ($type === 'acesso' ? 'mwsa_' : 'mwsr_') . bin2hex(random_bytes(32));
        $stmt = $this->pdo->prepare(
            'INSERT INTO mcp_tokens (nome, token_hash, ultimos4, tipo, client_id, expira_em)
             VALUES (?, ?, ?, ?, ?, NOW() + INTERVAL ? SECOND)'
        );
        $stmt->bindValue(1, 'Claude (login)');
        $stmt->bindValue(2, hash('sha256', $token));
        $stmt->bindValue(3, substr($token, -4));
        $stmt->bindValue(4, $type);
        $stmt->bindValue(5, $clientId);
        $stmt->bindValue(6, $ttlSeconds, PDO::PARAM_INT);
        $stmt->execute();

        return $token;
    }

    /** Consome um refresh token (uso único). @return string|null o client_id dono dele */
    public function consumeRefresh(string $token): ?string
    {
        $id = $this->validToken($token, ['renovar']);
        if ($id === null) {
            return null;
        }
        $stmt = $this->pdo->prepare('UPDATE mcp_tokens SET revogado_em = NOW() WHERE id = ? AND revogado_em IS NULL');
        $stmt->execute([$id]);
        if ($stmt->rowCount() !== 1) {
            return null;
        }
        $client = $this->pdo->prepare('SELECT client_id FROM mcp_tokens WHERE id = ?');
        $client->execute([$id]);

        return (string) $client->fetchColumn();
    }

    public function oauthConnections(): int
    {
        return (int) $this->pdo->query(
            "SELECT COUNT(DISTINCT client_id) FROM mcp_tokens WHERE tipo = 'renovar' AND revogado_em IS NULL AND expira_em > NOW()"
        )->fetchColumn();
    }

    /** @param list<string> $redirectUris */
    public function addClient(string $clientId, string $name, array $redirectUris): void
    {
        // Registro aberto: limpa os que nunca foram usados para a tabela não crescer sem fim.
        $this->pdo->exec(
            'DELETE FROM oauth_clients WHERE created_at < NOW() - INTERVAL 1 DAY
             AND client_id NOT IN (SELECT client_id FROM mcp_tokens WHERE client_id IS NOT NULL)'
        );
        $this->pdo->prepare('INSERT INTO oauth_clients (client_id, nome, redirect_uris) VALUES (?, ?, ?)')
            ->execute([$clientId, $name, json_encode($redirectUris, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)]);
    }

    /** @return array{client_id:string, nome:string, redirect_uris:list<string>}|null */
    public function client(string $clientId): ?array
    {
        $stmt = $this->pdo->prepare('SELECT client_id, nome, redirect_uris FROM oauth_clients WHERE client_id = ?');
        $stmt->execute([$clientId]);
        $row = $stmt->fetch();

        return $row === false ? null : ['redirect_uris' => json_decode($row['redirect_uris'], true)] + $row;
    }

    public function clientCount(): int
    {
        return (int) $this->pdo->query('SELECT COUNT(*) FROM oauth_clients')->fetchColumn();
    }

    public function addCode(string $code, string $clientId, string $redirectUri, string $challenge): void
    {
        $this->pdo->exec('DELETE FROM oauth_codes WHERE expira_em < NOW()');
        $this->pdo->prepare(
            'INSERT INTO oauth_codes (code_hash, client_id, redirect_uri, code_challenge, expira_em)
             VALUES (?, ?, ?, ?, NOW() + INTERVAL 5 MINUTE)'
        )->execute([hash('sha256', $code), $clientId, $redirectUri, $challenge]);
    }

    /** Código de uso único: some na primeira consulta, dando certo ou não. */
    public function takeCode(string $code): ?array
    {
        $hash = hash('sha256', $code);
        $stmt = $this->pdo->prepare('SELECT * FROM oauth_codes WHERE code_hash = ? AND expira_em > NOW()');
        $stmt->execute([$hash]);
        $row = $stmt->fetch();
        $delete = $this->pdo->prepare('DELETE FROM oauth_codes WHERE code_hash = ?');
        $delete->execute([$hash]);

        return $row !== false && $delete->rowCount() === 1 ? $row : null;
    }

    /** @return bool false quando passou de $limit chamadas no último minuto */
    public function countCall(string $tool, int $limit): bool
    {
        $this->pdo->exec('DELETE FROM mcp_calls WHERE created_at < NOW() - INTERVAL 1 DAY');
        if ((int) $this->pdo->query('SELECT COUNT(*) FROM mcp_calls WHERE created_at > NOW() - INTERVAL 1 MINUTE')->fetchColumn() >= $limit) {
            return false;
        }
        $this->pdo->prepare('INSERT INTO mcp_calls (ferramenta) VALUES (?)')->execute([$tool]);

        return true;
    }
}
