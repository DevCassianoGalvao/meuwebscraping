<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\AuditLogRepository;
use App\Repositories\CampaignRepository;
use App\Services\Apify\SpendLedger;
use App\Sources\GoogleMapsSearch;

/** Dispara a coleta de uma campanha: um run por bairro, até o limite de lugares do dia. */
final class CampaignRunner
{
    private const PLACES_PER_NEIGHBORHOOD = 20;
    /** Na tabela de bairros varridos, a cidade toda (campanha sem bairros). */
    private const CITY = '';

    public function __construct(
        private readonly CampaignRepository $campaigns,
        private readonly Searches $searches,
        private readonly GoogleMapsSearch $maps,
        private readonly SpendLedger $ledger,
        private readonly SettingsCards $cards,
        private readonly AuditLogRepository $audit,
    ) {
    }

    /**
     * Fontes ligadas na campanha. O padrão é Google Maps com Instagram e PageSpeed.
     *
     * @param array<string,mixed> $campaign
     * @return list<string>
     */
    public static function sources(array $campaign): array
    {
        $sources = json_decode((string) ($campaign['fontes_json'] ?? ''), true);

        return is_array($sources) && $sources !== [] ? array_values($sources) : ['maps', 'instagram', 'pagespeed'];
    }

    /**
     * O que a próxima rodada faria, sem gastar nada.
     *
     * @param array<string,mixed> $campaign
     * @param int|null $places limite de lugares; null = o de Configurações
     * @return array{alvos:list<string>, por_termo:int, lugares:int, custo_usd:float}
     */
    public function plan(array $campaign, ?int $places = null): array
    {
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

        return ['alvos' => $targets, 'por_termo' => $perTerm, 'lugares' => $places, 'custo_usd' => round($cost, 4)];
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
        if ($plan['alvos'] === []) {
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
        if (!$sample) {
            $this->campaigns->update($campaignId, [
                'bairros_varridos_json' => json_encode(array_values(array_unique($swept)), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            ]);
        }
        $this->audit->add($origin, 'campanhas.rodar', ['id' => $campaignId, 'buscas' => count($plan['alvos'])], 'ok');

        return count($plan['alvos']);
    }
}
