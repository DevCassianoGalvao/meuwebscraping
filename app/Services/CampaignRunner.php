<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\AuditLogRepository;
use App\Repositories\CampaignRepository;
use App\Services\Apify\SpendLedger;
use App\Sources\GoogleMapsSearch;
use App\Sources\InstagramApify;

/** Dispara a coleta de uma campanha: um run por bairro, até o limite de lugares do dia. */
final class CampaignRunner
{
    private const PLACES_PER_NEIGHBORHOOD = 20;
    /** Na tabela de bairros varridos, a cidade toda (campanha sem bairros). */
    private const CITY = '';
    public const SOURCES = ['maps', 'instagram_busca', 'instagram', 'pagespeed'];
    /** Na rotina, repetir a mesma busca de perfis antes disso é pagar pelos mesmos resultados. */
    private const INSTAGRAM_EVERY_DAYS = 7;

    public function __construct(
        private readonly CampaignRepository $campaigns,
        private readonly Searches $searches,
        private readonly GoogleMapsSearch $maps,
        private readonly SpendLedger $ledger,
        private readonly SettingsCards $cards,
        private readonly AuditLogRepository $audit,
        private readonly InstagramApify $instagram,
    ) {
    }

    /**
     * Fontes ligadas na campanha: maps (Google Maps), instagram_busca (procurar perfis) e
     * instagram (ler o perfil dos leads) e pagespeed (medir o site). Sem escolha gravada, todas.
     *
     * @param array<string,mixed> $campaign
     * @return list<string>
     */
    public static function sources(array $campaign): array
    {
        $sources = json_decode((string) ($campaign['fontes_json'] ?? ''), true);
        $sources = is_array($sources) ? array_values(array_intersect(self::SOURCES, $sources)) : [];

        return $sources !== [] ? $sources : self::SOURCES;
    }

    /**
     * O que a próxima rodada faria, sem gastar nada.
     *
     * @param array<string,mixed> $campaign
     * @param int|null $places limite de lugares; null = o de Configurações
     * @return array{alvos:list<string>, por_termo:int, lugares:int, custo_usd:float,
     *               instagram:?array{termos:list<string>, por_termo:int, perfis:int, custo_usd:float}}
     */
    public function plan(array $campaign, ?int $places = null): array
    {
        $places_override = $places;
        $all = json_decode((string) $campaign['bairros_json'], true) ?: [self::CITY];
        $pending = array_values(array_diff($all, $this->swept($campaign)));

        $daily = max(1, $places ?? (int) $this->cards->value('coleta', 'lugares_dia'));
        $terms = max(1, count(json_decode((string) $campaign['termos_json'], true) ?: []));
        // Cidade toda usa o limite inteiro; por bairro, fatias de até 20 lugares.
        $perRun = $pending === [self::CITY] ? $daily : min($daily, self::PLACES_PER_NEIGHBORHOOD);
        $targets = array_slice($pending, 0, max(1, intdiv($daily, $perRun)));
        $perTerm = max(1, intdiv(min($perRun, GoogleMapsSearch::MAX_PLACES), $terms));

        $places = count($targets) * $perTerm * $terms;
        $cost = count($targets) * $this->maps->estimateUsd($perTerm * $terms);

        if (!in_array('maps', self::sources($campaign), true)) {
            [$targets, $perTerm, $places, $cost] = [[], 0, 0, 0.0];
        }
        $instagram = $this->instagramPlan($campaign, $places_override);

        return [
            'alvos' => $targets, 'por_termo' => $perTerm, 'lugares' => $places,
            'custo_usd' => round($cost + ($instagram['custo_usd'] ?? 0), 4), 'instagram' => $instagram,
        ];
    }

    /**
     * Uma rodada pedida pela tela (com limite) sempre busca; a rotina espera uma semana.
     *
     * @param array<string,mixed> $campaign
     * @return array{termos:list<string>, por_termo:int, perfis:int, custo_usd:float}|null
     */
    private function instagramPlan(array $campaign, ?int $limit): ?array
    {
        if (!in_array('instagram_busca', self::sources($campaign), true)) {
            return null;
        }
        $days = $this->campaigns->daysSinceInstagramSearch((int) $campaign['id']);
        if ($limit === null && $days !== null && $days < self::INSTAGRAM_EVERY_DAYS) {
            return null;
        }
        $terms = array_values(json_decode((string) $campaign['termos_json'], true) ?: []);
        if ($terms === []) {
            return null;
        }
        $total = (int) $this->cards->value('coleta', 'perfis_busca');
        $total = $limit === null ? $total : min($total, $limit);
        $perTerm = max(1, intdiv(max(1, $total), count($terms)));
        $profiles = $perTerm * count($terms);

        return ['termos' => $terms, 'por_termo' => $perTerm, 'perfis' => $profiles, 'custo_usd' => $this->instagram->searchUsd($profiles)];
    }

    /**
     * Bairros já varridos; os que tiveram falha na última busca voltam a ficar disponíveis.
     *
     * @param array<string,mixed> $campaign
     * @return list<string>
     */
    public function swept(array $campaign): array
    {
        $marked = json_decode((string) $campaign['bairros_varridos_json'], true) ?: [];
        $statuses = $this->campaigns->neighborhoodStatuses((int) $campaign['id']);

        return array_values(array_filter(
            $marked,
            static fn (string $n) => !in_array($statuses[$n] ?? '', ['falhou', 'bloqueada'], true),
        ));
    }

    /**
     * Uma rodada menor que a do dia é um teste: o bairro não fica marcado como varrido.
     *
     * @return int quantas buscas foram enfileiradas (0 = todos os bairros já varridos)
     * @throws ValidationException quando o teto de gasto não permite
     */
    public function run(int $campaignId, string $origin = 'painel', ?int $places = null): int
    {
        $campaign = $this->campaigns->find($campaignId)
            ?? throw new ValidationException(['id' => 'Campanha não encontrada.']);
        if ($this->campaigns->running($campaignId) > 0) {
            throw new ValidationException(['id' => 'Esta campanha já está coletando.']);
        }
        $sample = $places !== null && $places < (int) $this->cards->value('coleta', 'lugares_dia');
        $plan = $this->plan($campaign, $places);
        if ($plan['alvos'] === [] && $plan['instagram'] === null) {
            return 0;
        }
        // Checagem rápida pelo registro local; o job confere de novo com a conta da Apify.
        $cap = (float) $this->cards->value('coleta', 'teto_usd');
        if ($this->ledger->spentThisMonthUsd() + $this->ledger->committedUsd() + $plan['custo_usd'] > $cap) {
            throw new ValidationException(['teto' => 'Esta rodada passaria do teto mensal da Apify.']);
        }

        $terms = json_decode((string) $campaign['termos_json'], true);
        $swept = $this->swept($campaign);
        foreach ($plan['alvos'] as $target) {
            $this->searches->createMaps(
                $terms,
                $campaign['cidade'],
                $campaign['uf'],
                $plan['por_termo'],
                $target === self::CITY ? null : $target,
                $campaignId,
            );
            $swept[] = $target;
        }
        if ($plan['instagram'] !== null) {
            $filters = json_decode((string) $campaign['filtros_json'], true) ?: [];
            $places = ($filters['instagram_so_cidade'] ?? true)
                ? [$campaign['cidade'], ...(json_decode((string) $campaign['bairros_json'], true) ?: [])]
                : [];
            $this->searches->createInstagram(
                $plan['instagram']['termos'], $campaign['cidade'], $campaign['uf'], $plan['instagram']['por_termo'], $places, $campaignId,
            );
        }
        if (!$sample && $plan['alvos'] !== []) {
            $this->campaigns->update($campaignId, [
                'bairros_varridos_json' => json_encode(array_values(array_unique($swept)), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            ]);
        }
        $count = count($plan['alvos']) + ($plan['instagram'] === null ? 0 : 1);
        $this->audit->add($origin, 'campanhas.rodar', ['id' => $campaignId, 'buscas' => $count], 'ok');

        return $count;
    }
}
