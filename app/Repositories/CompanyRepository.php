<?php

declare(strict_types=1);

namespace App\Repositories;

use InvalidArgumentException;
use PDO;

/** Empresas e o resultado do diagnóstico. */
final class CompanyRepository
{
    private const COLUMNS = [
        'nome', 'nome_fantasia', 'cnpj', 'place_id', 'segmento', 'cnae', 'endereco', 'bairro', 'cidade', 'uf',
        'telefone', 'telefone_normalizado', 'telefone_celular', 'email', 'email_origem', 'website', 'dominio',
        'instagram', 'tiktok', 'maps_url', 'nota', 'avaliacoes', 'data_abertura', 'porte', 'fonte',
    ];

    /** Ordem da deduplicação definida no PRD. */
    private const MATCH_ORDER = ['place_id', 'cnpj', 'dominio', 'telefone_normalizado', 'instagram', 'tiktok'];

    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return array<string,mixed>|null */
    public function find(int $id): ?array
    {
        return $this->one('SELECT * FROM companies WHERE id = :id', ['id' => $id]);
    }

    /**
     * @param array<string,mixed> $data
     * @return array<string,mixed>|null a empresa já cadastrada que é a mesma desta
     */
    public function findDuplicate(array $data): ?array
    {
        foreach (self::MATCH_ORDER as $column) {
            if (empty($data[$column])) {
                continue;
            }
            // $column vem da constante acima, nunca de fora.
            $row = $this->one("SELECT * FROM companies WHERE {$column} = :valor ORDER BY id LIMIT 1", ['valor' => $data[$column]]);
            if ($row !== null) {
                return $row;
            }
        }

        return null;
    }

    /** @param array<string,mixed> $data */
    public function insert(array $data): int
    {
        $data = array_intersect_key($data, array_flip(self::COLUMNS));
        $columns = array_keys($data);
        $this->pdo->prepare(
            'INSERT INTO companies (' . implode(', ', $columns) . ') VALUES (:' . implode(', :', $columns) . ')'
        )->execute($data);
        $id = (int) $this->pdo->lastInsertId();
        $this->pdo->prepare('INSERT INTO pipeline (company_id) VALUES (:id)')->execute(['id' => $id]);

        return $id;
    }

    /**
     * Merge: preenche só o que está vazio; nunca sobrescreve.
     *
     * @param array<string,mixed> $data
     */
    public function fillEmpty(int $id, array $data): void
    {
        $current = $this->find($id) ?? throw new InvalidArgumentException("Empresa {$id} não existe");
        $changes = [];
        foreach (array_intersect_key($data, array_flip(self::COLUMNS)) as $column => $value) {
            if ($value === null || $value === '' || ($current[$column] !== null && $current[$column] !== '')) {
                continue;
            }
            // Colunas com índice único não podem ser copiadas se já pertencem a outra empresa.
            if (in_array($column, ['place_id', 'cnpj', 'dominio'], true)
                && $this->one("SELECT id FROM companies WHERE {$column} = :valor", ['valor' => $value]) !== null) {
                continue;
            }
            $changes[$column] = $value;
        }
        if ($changes === []) {
            return;
        }
        $set = implode(', ', array_map(static fn (string $c) => "{$c} = :{$c}", array_keys($changes)));
        $this->pdo->prepare("UPDATE companies SET {$set} WHERE id = :id")->execute($changes + ['id' => $id]);
    }

    /** @param list<array{tipo:string, valor:string}> $entries */
    public function isSuppressed(array $entries): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM suppression WHERE tipo = :tipo AND valor = :valor');
        foreach ($entries as $entry) {
            $stmt->execute(['tipo' => $entry['tipo'], 'valor' => $entry['valor']]);
            if ($stmt->fetchColumn() !== false) {
                return true;
            }
        }

        return false;
    }

    /** @param array<string,mixed> $payload */
    public function addPayload(int $companyId, string $source, array $payload): void
    {
        $this->pdo->prepare('INSERT INTO raw_payloads (company_id, fonte, payload_json) VALUES (:id, :fonte, :payload)')
            ->execute([
                'id' => $companyId,
                'fonte' => $source,
                'payload' => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR),
            ]);
    }

    /** @return array<string,mixed>|null o dado bruto mais recente daquela fonte */
    public function latestPayload(int $companyId, string $source): ?array
    {
        $row = $this->one(
            'SELECT payload_json FROM raw_payloads WHERE company_id = :id AND fonte = :fonte ORDER BY id DESC LIMIT 1',
            ['id' => $companyId, 'fonte' => $source],
        );

        return $row === null ? null : json_decode($row['payload_json'], true);
    }

    /** Quantos lugares diferentes do Maps foram unidos nesta empresa. */
    public function mapsUnits(int $companyId): int
    {
        $row = $this->one(
            "SELECT COUNT(DISTINCT JSON_UNQUOTE(JSON_EXTRACT(payload_json, '$.placeId'))) AS total
             FROM raw_payloads WHERE company_id = :id AND fonte = 'google_maps'",
            ['id' => $companyId],
        );

        return (int) ($row['total'] ?? 0);
    }

    /** @return array<string, array<string,mixed>> perfis por rede */
    public function socialProfiles(int $companyId): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM social_profiles WHERE company_id = :id');
        $stmt->execute(['id' => $companyId]);

        return array_column($stmt->fetchAll(), null, 'rede');
    }

    /**
     * Grava ou atualiza o perfil. O @ é único: se já pertence a outra empresa, ela continua dona.
     *
     * @param array<string,mixed> $data handle, seguidores, posts, ultimo_post_em, bio, bio_link, categoria, fonte
     */
    public function saveSocialProfile(int $companyId, string $network, array $data): void
    {
        $this->pdo->prepare(
            'INSERT INTO social_profiles (company_id, rede, handle, seguidores, posts, ultimo_post_em, bio, bio_link, categoria, fonte, coletado_em)
             VALUES (:company_id, :rede, :handle, :seguidores, :posts, :ultimo_post_em, :bio, :bio_link, :categoria, :fonte, NOW())
             ON DUPLICATE KEY UPDATE seguidores = VALUES(seguidores), posts = VALUES(posts),
                ultimo_post_em = VALUES(ultimo_post_em), bio = VALUES(bio), bio_link = VALUES(bio_link),
                categoria = COALESCE(VALUES(categoria), categoria), fonte = VALUES(fonte), coletado_em = NOW()'
        )->execute(['company_id' => $companyId, 'rede' => $network] + $data);
    }

    /** Registra a tentativa sem resultado, sem apagar um perfil já lido. */
    public function markProfileMissing(int $companyId, string $handle, string $origin): void
    {
        $this->pdo->prepare(
            "INSERT INTO social_profiles (company_id, rede, handle, fonte, coletado_em)
             VALUES (:id, 'instagram', :handle, :fonte, NOW())
             ON DUPLICATE KEY UPDATE fonte = IF(fonte = 'meta_falhou', VALUES(fonte), fonte)"
        )->execute(['id' => $companyId, 'handle' => $handle, 'fonte' => $origin]);
    }

    /** @return list<int> */
    public function idsByInstagram(string $handle): array
    {
        $stmt = $this->pdo->prepare('SELECT id FROM companies WHERE instagram = :handle ORDER BY id');
        $stmt->execute(['handle' => $handle]);

        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    /** @return list<array{id:int, instagram:string}> leads da campanha com @ nunca lido */
    public function withoutProfile(int $campaignId, int $limit): array
    {
        return $this->instagramPending($campaignId, $limit, 'NOT EXISTS (SELECT 1 FROM social_profiles s
            WHERE s.rede = \'instagram\' AND s.handle = c.instagram)');
    }

    /** @return list<array{id:int, instagram:string}> os que a Meta não entregou */
    public function refusedByMeta(int $campaignId, int $limit): array
    {
        return $this->instagramPending($campaignId, $limit, 'EXISTS (SELECT 1 FROM social_profiles s
            WHERE s.rede = \'instagram\' AND s.handle = c.instagram AND s.fonte = \'meta_falhou\')');
    }

    public function profilesReadToday(): int
    {
        return (int) $this->pdo->query(
            "SELECT COUNT(*) FROM social_profiles WHERE rede = 'instagram' AND coletado_em >= CURDATE() AND fonte <> 'meta_falhou'"
        )->fetchColumn();
    }

    /** @return list<array{id:int, instagram:string}> */
    private function instagramPending(int $campaignId, int $limit, string $condition): array
    {
        // $condition vem dos métodos acima, nunca de fora.
        $stmt = $this->pdo->prepare(
            "SELECT MIN(c.id) AS id, c.instagram FROM companies c
             WHERE c.instagram IS NOT NULL AND c.instagram <> '' AND c.anonimizado_em IS NULL AND {$condition}
               AND EXISTS (SELECT 1 FROM raw_payloads r
                           JOIN apify_runs a ON a.id = r.apify_run_id
                           JOIN searches b ON b.id = a.search_id
                           WHERE r.company_id = c.id AND b.campaign_id = :campanha)
             GROUP BY c.instagram ORDER BY MIN(c.id) LIMIT :limite"
        );
        $stmt->bindValue('campanha', $campaignId, PDO::PARAM_INT);
        $stmt->bindValue('limite', max(1, $limit), PDO::PARAM_INT);
        $stmt->execute();

        return array_map(static fn (array $r) => ['id' => (int) $r['id'], 'instagram' => $r['instagram']], $stmt->fetchAll());
    }

    /** @return list<string>|null fontes da campanha que encontrou a empresa (null = sem campanha) */
    public function campaignSources(int $companyId): ?array
    {
        $row = $this->one(
            'SELECT c.fontes_json FROM raw_payloads r
             JOIN apify_runs a ON a.id = r.apify_run_id
             JOIN searches b ON b.id = a.search_id
             JOIN campaigns c ON c.id = b.campaign_id
             WHERE r.company_id = :id ORDER BY r.id DESC LIMIT 1',
            ['id' => $companyId],
        );

        return $row === null ? null : \App\Services\CampaignRunner::sources($row);
    }

    public function markSeller(int $companyId): void
    {
        $this->pdo->prepare("UPDATE social_profiles SET is_seller = 1 WHERE company_id = ? AND rede = 'tiktok'")->execute([$companyId]);
    }

    /**
     * Leads da campanha cujo nome (ou @) bate com a página anunciante.
     *
     * @return list<int>
     */
    public function matchAdvertiser(int $campaignId, string $pageName, string $slug): array
    {
        $fold = static fn (string $t) => (string) preg_replace('/[^a-z0-9]/', '', strtr(mb_strtolower($t), [
            'á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'é' => 'e', 'ê' => 'e', 'í' => 'i', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ú' => 'u', 'ç' => 'c',
        ]));
        $page = $fold($pageName);
        if (mb_strlen($page) < 5) {
            return [];
        }
        $stmt = $this->pdo->prepare(
            'SELECT DISTINCT c.id, c.nome, c.instagram FROM companies c
             JOIN raw_payloads r ON r.company_id = c.id JOIN apify_runs a ON a.id = r.apify_run_id JOIN searches b ON b.id = a.search_id
             WHERE b.campaign_id = :campanha AND c.anonimizado_em IS NULL'
        );
        $stmt->execute(['campanha' => $campaignId]);
        $ids = [];
        foreach ($stmt->fetchAll() as $row) {
            $name = $fold((string) preg_split('/\s+[-–|•]\s+/u', (string) $row['nome'])[0]);
            $sameHandle = $slug !== '' && $row['instagram'] !== null && $fold((string) $row['instagram']) === $fold($slug);
            if ($sameHandle || ($name !== '' && mb_strlen($name) >= 5 && ($name === $page || str_contains($page, $name) || str_contains($name, $page)))) {
                $ids[] = (int) $row['id'];
            }
        }

        return $ids;
    }

    /** O mesmo e-mail em vários CNPJs costuma ser do contador que abriu as empresas. */
    public function flagAccountantEmail(string $email): void
    {
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM companies WHERE email = ? AND cnpj IS NOT NULL');
        $stmt->execute([$email]);
        if ((int) $stmt->fetchColumn() >= 2) {
            $this->pdo->prepare('UPDATE companies SET email_provavel_contador = 1 WHERE email = ?')->execute([$email]);
        }
    }

    /** Playbook preferido da campanha que encontrou a empresa. */
    public function campaignPlaybook(int $companyId): ?int
    {
        $row = $this->one(
            'SELECT c.playbook_id FROM raw_payloads r
             JOIN apify_runs a ON a.id = r.apify_run_id
             JOIN searches b ON b.id = a.search_id
             JOIN campaigns c ON c.id = b.campaign_id
             WHERE r.company_id = :id AND c.playbook_id IS NOT NULL ORDER BY r.id DESC LIMIT 1',
            ['id' => $companyId],
        );

        return $row === null ? null : (int) $row['playbook_id'];
    }

    /** @return list<array<string,mixed>> */
    public function activePlaybooks(): array
    {
        return $this->pdo->query('SELECT * FROM playbooks WHERE ativo = 1 ORDER BY prioridade DESC, id')->fetchAll();
    }

    /**
     * @param list<array{codigo:string, pontos:int, evidencia:string}> $signals
     * @param array{necessidade:int, capacidade:int, encaixe:int, contato:int, total:int, faixa:string} $score
     */
    public function saveDiagnosis(int $companyId, array $signals, array $score, ?int $playbookId): void
    {
        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare('DELETE FROM signals WHERE company_id = :id')->execute(['id' => $companyId]);
            $insert = $this->pdo->prepare(
                'INSERT INTO signals (company_id, codigo, pontos, evidencia) VALUES (:company_id, :codigo, :pontos, :evidencia)'
            );
            foreach ($signals as $signal) {
                $insert->execute(['company_id' => $companyId] + $signal);
            }
            $this->pdo->prepare(
                'INSERT INTO scores (company_id, playbook_id, necessidade, capacidade, encaixe, contato, total, faixa)
                 VALUES (:company_id, :playbook_id, :necessidade, :capacidade, :encaixe, :contato, :total, :faixa)
                 ON DUPLICATE KEY UPDATE playbook_id = VALUES(playbook_id), necessidade = VALUES(necessidade),
                    capacidade = VALUES(capacidade), encaixe = VALUES(encaixe), contato = VALUES(contato),
                    total = VALUES(total), faixa = VALUES(faixa)'
            )->execute(['company_id' => $companyId, 'playbook_id' => $playbookId] + $score);
            $this->pdo->commit();
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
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
