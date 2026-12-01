<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\DailyRepository;
use App\Services\Jobs\JobQueue;

/** Monta a fila de uma campanha: aplica os filtros, limita ao volume do dia e pede as mensagens. */
final class QueueBuilder
{
    private const WEAK_SITE = ['sem_site', 'site_e_rede_social', 'site_fraco'];

    public function __construct(
        private readonly DailyRepository $daily,
        private readonly StrategyWriter $writer,
        private readonly JobQueue $jobs,
        private readonly SettingsCards $cards,
    ) {
    }

    /**
     * @param array<string,mixed> $campaign linha de campaigns
     * @param string|null $writer 'mcp', 'api' ou 'template'; null = o gerador de Configurações
     * @return int quantos leads entraram na fila agora
     */
    public function build(array $campaign, string $date, ?string $writer = null): int
    {
        // Modo assinatura: a tarefa agendada do Claude escreve pelo conector (plano B às 07:55).
        $writer ??= $this->cards->value('ia', 'gerador') === 'api' ? 'api' : 'mcp';
        $id = (int) $campaign['id'];
        $room = (int) $campaign['leads_por_dia'] - $this->daily->addedOn($id, $date);
        if ($room <= 0) {
            return 0;
        }
        $filters = json_decode((string) $campaign['filtros_json'], true) ?: [];

        $added = 0;
        foreach ($this->daily->candidates($id, (int) $campaign['nota_minima']) as $company) {
            if ($added >= $room) {
                break;
            }
            if (!self::passes($company, $filters)) {
                continue;
            }
            $companyId = (int) $company['id'];
            $this->daily->enqueue($companyId, $id, $date);
            $this->requestMessage($companyId, $writer);
            $added++;
        }

        return $added;
    }

    /** Na API, escrever vira job; sem chave, o modelo escreve na hora. No modo 'mcp' nada é feito. */
    public function requestMessage(int $companyId, string $writer): void
    {
        if ($writer === 'mcp' || $this->daily->latestStrategy($companyId) !== null) {
            return;
        }
        if ($writer === 'api' && $this->writer->apiAvailable()) {
            if (!$this->daily->hasMessageJob($companyId)) {
                $this->jobs->push('ai.strategy', ['company_id' => $companyId], 0, 2);
            }

            return;
        }
        $this->writer->writeTemplate($companyId);
    }

    /**
     * @param array<string,mixed> $company com "sinais"
     * @param array<string,mixed> $filters
     */
    public static function passes(array $company, array $filters): bool
    {
        $fromInstagram = ($company['fonte'] ?? '') === 'instagram';
        $fromMaps = ($company['fonte'] ?? 'google_maps') === 'google_maps';
        // Sem telefone nem e-mail não há como abordar, salvo pela DM de quem foi achado no Instagram.
        if (empty($company['telefone_normalizado']) && empty($company['telefone_celular']) && empty($company['email'])
            && !($fromInstagram && !empty($company['instagram']))) {
            return false;
        }
        if (!empty($filters['so_celular']) && empty($company['telefone_celular'])) {
            return false;
        }
        if ($fromMaps && (int) ($company['avaliacoes'] ?? 0) < (int) ($filters['min_avaliacoes'] ?? 0)) {
            return false;
        }
        if (!empty($filters['sem_site']) && array_intersect(self::WEAK_SITE, explode(',', (string) $company['sinais'])) === []) {
            return false;
        }
        $name = self::fold((string) $company['nome']);
        foreach ($filters['excluir'] ?? [] as $excluded) {
            $needle = self::fold((string) $excluded);
            if ($needle !== '' && str_contains($name, $needle)) {
                return false;
            }
        }

        return true;
    }

    private static function fold(string $text): string
    {
        return (string) preg_replace('/[^a-z0-9]/', '', strtr(mb_strtolower($text), [
            'á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'é' => 'e', 'ê' => 'e', 'í' => 'i',
            'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ú' => 'u', 'ü' => 'u', 'ç' => 'c',
        ]));
    }
}
