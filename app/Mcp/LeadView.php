<?php

declare(strict_types=1);

namespace App\Mcp;

use App\Ai\Facts;
use App\Ai\PromptBuilder;
use App\Repositories\CampaignRepository;
use App\Repositories\CompanyRepository;
use App\Repositories\DailyRepository;
use App\Repositories\ReportRepository;
use App\Services\CampaignRunner;
use App\Services\SettingsCards;

/** Formata leads e campanhas do jeito que as ferramentas devolvem. */
final class LeadView
{
    public function __construct(
        private readonly DailyRepository $daily,
        private readonly CompanyRepository $companies,
        private readonly CampaignRepository $campaignRepository,
        private readonly CampaignRunner $runner,
        private readonly ReportRepository $reports,
        private readonly SettingsCards $cards,
    ) {
    }

    /** @return list<array<string,mixed>> */
    public function today(): array
    {
        $rows = $this->daily->queue(date('Y-m-d'));
        $signals = $this->daily->signalsFor(array_map(static fn (array $r) => (int) $r['id'], $rows));

        return array_map(static fn (array $r) => [
            'id' => (int) $r['id'], 'nome' => $r['nome'], 'bairro' => $r['bairro'], 'cidade' => $r['cidade'],
            'faixa' => $r['faixa'], 'nota_score' => (int) $r['total'],
            'google' => $r['nota'] === null ? null : "{$r['nota']} ({$r['avaliacoes']} avaliações)",
            'sinais' => array_column($signals[(int) $r['id']] ?? [], 'codigo'),
            'tem_whatsapp' => $r['telefone_celular'] !== null || $r['telefone_normalizado'] !== null,
            'tem_email' => $r['email'] !== null,
            'situacao' => $r['strategy_id'] === null ? 'sem mensagem' : 'pronto',
            'escrita_por' => $r['provider'],
            'pendente_de_ontem' => $r['fila_data'] < date('Y-m-d'),
        ], $rows);
    }

    /**
     * @param array<string,mixed> $r linha de ReportRepository::leads
     * @return array<string,mixed>
     */
    public static function summary(array $r): array
    {
        return [
            'id' => (int) $r['id'], 'nome' => $r['nome'], 'nicho' => $r['segmento'], 'bairro' => $r['bairro'], 'cidade' => $r['cidade'],
            'faixa' => $r['faixa'], 'nota_score' => $r['total'] === null ? null : (int) $r['total'], 'etapa' => $r['etapa'],
            'sinais' => $r['sinais'] === null ? [] : explode(',', $r['sinais']),
            'telefone' => $r['telefone'], 'email' => $r['email'], 'instagram' => $r['instagram'], 'site' => $r['website'],
        ];
    }

    /** @return array<string,mixed>|null */
    public function full(int $id): ?array
    {
        $company = $this->companies->find($id);
        if ($company === null) {
            return null;
        }
        $strategy = $this->daily->latestStrategy($id);
        $score = $this->daily->score($id);
        $pipeline = $this->daily->pipeline($id);

        return [
            'id' => $id,
            'nome' => $company['nome'],
            'dados' => array_intersect_key($company, array_flip([
                'segmento', 'endereco', 'bairro', 'cidade', 'uf', 'telefone', 'email', 'website', 'instagram', 'maps_url', 'nota', 'avaliacoes', 'data_abertura', 'porte', 'cnae', 'fonte',
            ])),
            'sinais' => array_map(static fn (array $s) => ['codigo' => $s['codigo'], 'pontos' => (int) $s['pontos'], 'evidencia' => $s['evidencia']], $this->daily->signalsFor([$id])[$id] ?? []),
            'score' => $score === null ? null : array_intersect_key($score, array_flip(['total', 'faixa', 'necessidade', 'capacidade', 'encaixe', 'contato', 'playbook', 'playbook_id'])),
            'mensagens' => $strategy === null ? null : array_intersect_key($strategy, array_flip(['versao', 'provider', 'oferta_principal', 'whatsapp', 'email_assunto', 'email_corpo', 'dm', 'confianca', 'status'])),
            'funil' => ['etapa' => $pipeline['etapa'] ?? 'novo', 'proxima_acao' => $pipeline['proxima_acao_em'] ?? null, 'anotacoes' => $pipeline['notas'] ?? null],
            'suprimido' => $this->daily->isSuppressed($id),
            'historico' => array_map(static fn (array $e) => ['tipo' => $e['tipo'], 'quando' => $e['created_at']], array_slice($this->daily->events($id), 0, 20)),
        ];
    }

    /** @return array<string,mixed> o que é preciso para escrever as mensagens */
    public function toWrite(int $limit, bool $includeTemplates): array
    {
        $rows = array_values(array_filter(
            $this->daily->queue(date('Y-m-d')),
            static fn (array $r) => $r['strategy_id'] === null || ($includeTemplates && $r['provider'] === 'template'),
        ));
        $rows = array_slice($rows, 0, $limit);
        $signals = $this->daily->signalsFor(array_map(static fn (array $r) => (int) $r['id'], $rows));
        $playbooks = array_column($this->companies->activePlaybooks(), null, 'id');

        $used = [];
        $leads = [];
        foreach ($rows as $row) {
            $id = (int) $row['id'];
            $company = $this->companies->find($id);
            $playbookId = (int) ($this->daily->score($id)['playbook_id'] ?? 0);
            if (isset($playbooks[$playbookId])) {
                $used[$playbookId] = true;
            }
            $leads[] = [
                'id' => $id,
                'playbook_id' => $playbookId ?: null,
            ] + json_decode(PromptBuilder::leadData(['empresa' => $company, 'sinais' => $signals[$id] ?? []]), true);
        }

        $decode = static fn (?string $json) => json_decode((string) $json, true) ?: [];
        $profile = $this->cards->values('perfil');

        return [
            'regras' => PromptBuilder::rules(),
            'perfil' => ['nome' => $profile['nome'], 'assinatura' => $profile['assinatura'], 'tom_de_voz' => $profile['tom'], 'portfolio_por_nicho' => $profile['portfolio']],
            'playbooks' => array_values(array_map(fn (int $id) => [
                'id' => $id,
                'nome' => $playbooks[$id]['nome'],
                'oferta_principal' => $playbooks[$id]['oferta_principal'],
                'dores' => $decode($playbooks[$id]['dores_json']),
                'ofertas_complementares' => $decode($playbooks[$id]['upsells_json']),
                'objecoes' => $decode($playbooks[$id]['objecoes_json']),
                'tom' => $playbooks[$id]['tom'],
                'exemplos' => array_column($this->daily->examples($id), 'texto'),
            ], array_keys($used))),
            'leads' => $leads,
        ];
    }

    /** @return list<array<string,mixed>> */
    public function followUps(): array
    {
        return array_map(function (array $r): array {
            $strategy = $this->daily->latestStrategy((int) $r['id']);
            $followUps = $strategy === null ? [] : (json_decode((string) $strategy['json_ia'], true)['followups'] ?? []);
            $day = (int) $r['toques'] <= 1 ? 3 : 7;
            $text = array_values(array_filter($followUps, static fn (array $f) => ($f['dia'] ?? 0) === $day))[0] ?? null;

            return [
                'id' => (int) $r['id'], 'nome' => $r['nome'], 'etapa' => $r['etapa'], 'agendado_para' => $r['proxima_acao_em'],
                'canal' => $text['canal'] ?? $r['ultimo_canal'] ?? 'whatsapp', 'texto_sugerido' => $text['texto'] ?? null,
                'contatos_feitos' => (int) $r['toques'], 'anotacoes' => $r['notas'],
            ];
        }, $this->reports->followUps(date('Y-m-d')));
    }

    /** @return list<array<string,mixed>> */
    public function campaigns(): array
    {
        return array_map(function (array $c): array {
            $swept = $this->runner->swept($c);
            $neighborhoods = json_decode((string) $c['bairros_json'], true) ?: [];

            return [
                'id' => (int) $c['id'], 'nome' => $c['nome'], 'situacao' => $c['status'],
                'termos' => json_decode((string) $c['termos_json'], true), 'cidade' => $c['cidade'], 'uf' => $c['uf'],
                'bairros' => $neighborhoods, 'bairros_varridos' => $swept, 'bairros_nao_varridos' => array_values(array_diff($neighborhoods, $swept)),
                'fontes' => CampaignRunner::sources($c),
                'filtros' => json_decode((string) $c['filtros_json'], true), 'nota_minima' => (int) $c['nota_minima'],
                'leads_por_dia' => (int) $c['leads_por_dia'], 'dias_semana' => $c['dias_semana'], 'playbook_id' => $c['playbook_id'],
                'proxima_rodada' => $this->runner->plan($c), 'ultima_rodada' => $this->campaignRepository->lastYield((int) $c['id']),
            ];
        }, $this->campaignRepository->all());
    }

    /**
     * Entrada de Campaigns::save a partir dos argumentos, mantendo o que não veio na edição.
     *
     * @param array<string,mixed> $args
     * @param array<string,mixed>|null $current linha de campaigns
     * @return array<string,mixed>
     */
    public static function campaignInput(array $args, ?array $current = null): array
    {
        $base = [];
        if ($current !== null) {
            $filters = json_decode((string) $current['filtros_json'], true) ?: [];
            $base = [
                'nome' => $current['nome'], 'cidade' => $current['cidade'], 'uf' => $current['uf'],
                'termos' => json_decode((string) $current['termos_json'], true), 'bairros' => json_decode((string) $current['bairros_json'], true),
                'playbook_id' => (int) $current['playbook_id'], 'nota_minima' => (int) $current['nota_minima'],
                'leads_por_dia' => (int) $current['leads_por_dia'], 'dias' => explode(',', $current['dias_semana']),
                'ativa' => $current['status'] === 'ativa', 'fontes' => CampaignRunner::sources($current), 'cnae' => (string) ($current['cnae'] ?? ''),
            ] + $filters;
        }
        $input = array_replace($base, $args);
        foreach (['termos', 'bairros', 'excluir'] as $list) {
            if (is_array($input[$list] ?? null)) {
                $input[$list] = implode(', ', $input[$list]);
            }
        }

        return $input;
    }
}
