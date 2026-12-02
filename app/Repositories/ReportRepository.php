<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;

/** Consultas de leitura: lista de leads, follow-ups, resultados e saúde do sistema. */
final class ReportRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * Filtros: texto, cidade, bairro, nicho, faixa, sinal, etapa, canal (whatsapp|email), dias (criados nos últimos N).
     *
     * @param array<string,mixed> $f
     * @return array{total:int, itens:list<array<string,mixed>>}
     */
    public function leads(array $f, int $page, int $perPage, string $order = 'nota'): array
    {
        $where = ['c.anonimizado_em IS NULL'];
        $params = [];
        $like = static fn (string $v) => '%' . addcslashes($v, '%_\\') . '%';

        if (($f['texto'] ?? '') !== '') {
            $where[] = '(c.nome LIKE :texto OR c.email LIKE :texto2 OR c.telefone LIKE :texto3 OR c.instagram LIKE :texto4)';
            $params += ['texto' => $like($f['texto']), 'texto2' => $like($f['texto']), 'texto3' => $like($f['texto']), 'texto4' => $like($f['texto'])];
        }
        foreach (['cidade' => 'c.cidade', 'bairro' => 'c.bairro', 'nicho' => 'c.segmento'] as $key => $column) {
            if (($f[$key] ?? '') !== '') {
                $where[] = "{$column} LIKE :{$key}";
                $params[$key] = $like($f[$key]);
            }
        }
        if (in_array($f['faixa'] ?? '', ['A', 'B', 'C'], true)) {
            $where[] = 's.faixa = :faixa';
            $params['faixa'] = $f['faixa'];
        }
        if (($f['sinal'] ?? '') !== '') {
            $where[] = 'EXISTS (SELECT 1 FROM signals g WHERE g.company_id = c.id AND g.codigo = :sinal)';
            $params['sinal'] = $f['sinal'];
        }
        if (($f['etapa'] ?? '') !== '') {
            $where[] = "COALESCE(p.etapa, 'novo') = :etapa";
            $params['etapa'] = $f['etapa'];
        }
        if (($f['canal'] ?? '') === 'whatsapp') {
            $where[] = '(c.telefone_celular IS NOT NULL OR c.telefone_normalizado IS NOT NULL)';
        } elseif (($f['canal'] ?? '') === 'email') {
            $where[] = 'c.email IS NOT NULL';
        }
        if (in_array($f['fonte'] ?? '', ['google_maps', 'instagram', 'tiktok', 'cnpj'], true)) {
            $where[] = 'c.fonte = :fonte';
            $params['fonte'] = $f['fonte'];
        }
        if ((int) ($f['campanha'] ?? 0) > 0) {
            $where[] = 'EXISTS (SELECT 1 FROM raw_payloads r JOIN apify_runs a ON a.id = r.apify_run_id JOIN searches b ON b.id = a.search_id
                         WHERE r.company_id = c.id AND b.campaign_id = :campanha)';
            $params['campanha'] = (int) $f['campanha'];
        }
        if ((int) ($f['nota_min'] ?? 0) > 0) {
            $where[] = 's.total >= :nota_min';
            $params['nota_min'] = (int) $f['nota_min'];
        }
        $situations = [
            'sem_mensagem' => 'NOT EXISTS (SELECT 1 FROM strategies t WHERE t.company_id = c.id)',
            'fora_da_fila' => 'NOT EXISTS (SELECT 1 FROM daily_queue q WHERE q.company_id = c.id)',
            'na_fila' => "EXISTS (SELECT 1 FROM daily_queue q WHERE q.company_id = c.id AND q.status = 'pendente')",
            'guardado' => "EXISTS (SELECT 1 FROM daily_queue q WHERE q.company_id = c.id AND q.status = 'guardado')",
            'descartado' => "EXISTS (SELECT 1 FROM daily_queue q WHERE q.company_id = c.id AND q.status = 'descartado')",
            'contatado' => 'EXISTS (SELECT 1 FROM outreach o WHERE o.company_id = c.id)',
            'texto_modelo' => "(SELECT t.provider FROM strategies t WHERE t.company_id = c.id ORDER BY t.versao DESC LIMIT 1) = 'template'",
            'texto_claude' => "(SELECT t.provider FROM strategies t WHERE t.company_id = c.id ORDER BY t.versao DESC LIMIT 1) IN ('mcp', 'api')",
        ];
        if (isset($situations[$f['situacao'] ?? ''])) {
            $where[] = $situations[$f['situacao']];
        }
        if ((int) ($f['dias'] ?? 0) > 0) {
            $where[] = 'c.created_at >= NOW() - INTERVAL ' . (int) $f['dias'] . ' DAY';
        }

        $from = 'FROM companies c LEFT JOIN scores s ON s.company_id = c.id LEFT JOIN pipeline p ON p.company_id = c.id WHERE ' . implode(' AND ', $where);
        $count = $this->pdo->prepare("SELECT COUNT(*) {$from}");
        $count->execute($params);

        // Só ordens conhecidas entram na consulta.
        $orderBy = [
            'nota' => 's.total DESC, c.id DESC',
            'recentes' => 'c.id DESC',
            'nome' => 'c.nome, c.id',
            'avaliacoes' => 'c.avaliacoes DESC, c.id DESC',
        ][$order] ?? 's.total DESC, c.id DESC';
        $offset = (max(1, $page) - 1) * $perPage;

        $stmt = $this->pdo->prepare(
            "SELECT c.id, c.nome, c.segmento, c.bairro, c.cidade, c.uf, c.nota, c.avaliacoes, c.telefone, c.telefone_celular,
                    c.telefone_normalizado, c.email, c.website, c.instagram, c.fonte, c.maps_url, c.created_at, s.total, s.faixa, COALESCE(p.etapa, 'novo') AS etapa,
                    p.proxima_acao_em, (SELECT q.status FROM daily_queue q WHERE q.company_id = c.id) AS fila,
                    (SELECT GROUP_CONCAT(g.codigo ORDER BY g.pontos DESC) FROM signals g WHERE g.company_id = c.id) AS sinais,
                    EXISTS (SELECT 1 FROM strategies t WHERE t.company_id = c.id) AS tem_mensagem,
                    (SELECT t.provider FROM strategies t WHERE t.company_id = c.id ORDER BY t.versao DESC LIMIT 1) AS escrita_por
             {$from} ORDER BY {$orderBy} LIMIT {$perPage} OFFSET {$offset}"
        );
        $stmt->execute($params);

        return ['total' => (int) $count->fetchColumn(), 'itens' => $stmt->fetchAll()];
    }

    /** @return list<string> cidades com leads, para o filtro */
    public function cities(): array
    {
        return $this->pdo->query(
            "SELECT DISTINCT cidade FROM companies WHERE cidade IS NOT NULL AND cidade <> '' AND anonimizado_em IS NULL ORDER BY cidade LIMIT 200"
        )->fetchAll(PDO::FETCH_COLUMN);
    }

    /**
     * Quadro do funil: leads por etapa (sem "novo", que é a base toda).
     *
     * @return array<string, list<array<string,mixed>>>
     */
    public function board(int $perStage = 100): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT c.id, c.nome, c.bairro, c.cidade, c.telefone_celular, c.telefone_normalizado, c.email, c.instagram, s.faixa, s.total,
                    p.etapa, p.proxima_acao_em, p.notas, p.updated_at,
                    (SELECT o.canal FROM outreach o WHERE o.company_id = c.id AND o.status IN ('enviado', 'respondeu') ORDER BY o.id DESC LIMIT 1) AS ultimo_canal,
                    (SELECT COUNT(*) FROM outreach o WHERE o.company_id = c.id AND o.status IN ('enviado', 'respondeu')) AS toques
             FROM pipeline p JOIN companies c ON c.id = p.company_id LEFT JOIN scores s ON s.company_id = c.id
             WHERE p.etapa = :etapa AND c.anonimizado_em IS NULL
             ORDER BY (p.proxima_acao_em IS NULL), p.proxima_acao_em, p.updated_at DESC LIMIT :limite"
        );
        $board = [];
        foreach (['abordado', 'respondeu', 'reuniao', 'proposta', 'ganho', 'perdido'] as $stage) {
            $stmt->bindValue('etapa', $stage);
            $stmt->bindValue('limite', $perStage, PDO::PARAM_INT);
            $stmt->execute();
            $board[$stage] = $stmt->fetchAll();
        }

        return $board;
    }

    /** @return array<string,int> quantos leads em cada etapa */
    public function stageCounts(): array
    {
        $rows = $this->pdo->query(
            'SELECT p.etapa, COUNT(*) AS total FROM pipeline p JOIN companies c ON c.id = p.company_id WHERE c.anonimizado_em IS NULL GROUP BY p.etapa'
        )->fetchAll();

        return array_map('intval', array_column($rows, 'total', 'etapa'));
    }

    /** @return list<array<string,mixed>> quem precisa de retorno até hoje */
    public function followUps(string $today): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT c.id, c.nome, c.telefone_celular, c.telefone_normalizado, c.email, c.instagram, p.etapa, p.proxima_acao_em, p.notas,
                    (SELECT o.canal FROM outreach o WHERE o.company_id = c.id AND o.status = 'enviado' ORDER BY o.id DESC LIMIT 1) AS ultimo_canal,
                    (SELECT MIN(DATE(o.enviado_em)) FROM outreach o WHERE o.company_id = c.id AND o.status = 'enviado') AS primeiro_contato,
                    (SELECT COUNT(*) FROM outreach o WHERE o.company_id = c.id AND o.status = 'enviado') AS toques
             FROM pipeline p JOIN companies c ON c.id = p.company_id
             WHERE p.proxima_acao_em IS NOT NULL AND DATE(p.proxima_acao_em) <= :hoje AND p.etapa NOT IN ('novo', 'ganho', 'perdido')
             ORDER BY p.proxima_acao_em, c.id LIMIT 200"
        );
        $stmt->execute(['hoje' => $today]);

        return $stmt->fetchAll();
    }

    /**
     * Resultado do período por recorte: nicho, playbook, sinal, canal ou cidade.
     *
     * @return list<array{recorte:string, abordados:int, responderam:int, reunioes:int, ganhos:int, taxa_resposta:float}>
     */
    public function metrics(string $by, int $days): array
    {
        [$expression, $join] = match ($by) {
            'playbook' => ["COALESCE(y.nome, 'sem playbook')", 'LEFT JOIN scores s ON s.company_id = c.id LEFT JOIN playbooks y ON y.id = s.playbook_id'],
            'sinal' => ['g.codigo', 'JOIN signals g ON g.company_id = c.id'],
            'canal' => ['o.canal', ''],
            'cidade' => ["COALESCE(c.cidade, 'sem cidade')", ''],
            default => ["COALESCE(c.segmento, 'sem categoria')", ''],
        };
        $stmt = $this->pdo->prepare(
            "SELECT {$expression} AS recorte,
                    COUNT(DISTINCT c.id) AS abordados,
                    COUNT(DISTINCT IF(e.company_id IS NOT NULL, c.id, NULL)) AS responderam,
                    COUNT(DISTINCT IF(p.etapa IN ('reuniao', 'proposta', 'ganho'), c.id, NULL)) AS reunioes,
                    COUNT(DISTINCT IF(p.etapa = 'ganho', c.id, NULL)) AS ganhos
             FROM outreach o
             JOIN companies c ON c.id = o.company_id
             LEFT JOIN pipeline p ON p.company_id = c.id
             LEFT JOIN lead_events e ON e.company_id = c.id AND e.tipo = 'respondeu'
             {$join}
             WHERE o.status IN ('enviado', 'respondeu') AND o.enviado_em >= NOW() - INTERVAL " . max(1, $days) . " DAY
             GROUP BY recorte ORDER BY abordados DESC, recorte LIMIT 50"
        );
        $stmt->execute();

        return array_map(static fn (array $r) => [
            'recorte' => (string) $r['recorte'],
            'abordados' => (int) $r['abordados'],
            'responderam' => (int) $r['responderam'],
            'reunioes' => (int) $r['reunioes'],
            'ganhos' => (int) $r['ganhos'],
            'taxa_resposta' => $r['abordados'] > 0 ? round($r['responderam'] / $r['abordados'] * 100, 1) : 0.0,
        ], $stmt->fetchAll());
    }

    /** @return list<array<string,mixed>> */
    public function failedJobs(int $limit = 100): array
    {
        return $this->pdo->query(
            "SELECT id, tipo, payload_json, tentativas, ultimo_erro, updated_at FROM jobs WHERE status = 'falhou' ORDER BY id DESC LIMIT " . max(1, $limit)
        )->fetchAll();
    }

    public function retryJob(int $id): void
    {
        $this->pdo->prepare(
            "UPDATE jobs SET status = 'pendente', tentativas = 0, ultimo_erro = NULL, executar_em = NOW() WHERE id = ? AND status = 'falhou'"
        )->execute([$id]);
    }

    public function clearFailedJobs(): void
    {
        $this->pdo->exec("DELETE FROM jobs WHERE status = 'falhou'");
    }

    /** @return array<string,mixed> */
    public function health(): array
    {
        $one = fn (string $sql) => $this->pdo->query($sql)->fetchColumn();

        return [
            'jobs_pendentes' => (int) $one("SELECT COUNT(*) FROM jobs WHERE status IN ('pendente', 'executando')"),
            'jobs_com_erro' => (int) $one("SELECT COUNT(*) FROM jobs WHERE status = 'falhou' AND updated_at >= NOW() - INTERVAL 7 DAY"),
            'ultimo_job_concluido' => $one("SELECT MAX(concluido_em) FROM jobs") ?: null,
            'ultimas_buscas' => $this->pdo->query(
                'SELECT tipo, termo, cidade, bairro, status, itens, custo_usd, created_at FROM searches ORDER BY id DESC LIMIT 10'
            )->fetchAll(),
        ];
    }
}
