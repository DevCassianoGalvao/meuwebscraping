<?php

declare(strict_types=1);

namespace App\Services;

use App\Ai\AiProvider;
use App\Repositories\CompanyRepository;
use App\Repositories\DailyRepository;

/** Monta a fila de uma campanha: aplica os filtros, limita ao volume do dia e escreve as mensagens. */
final class QueueBuilder
{
    private const WEAK_SITE = ['sem_site', 'site_e_rede_social', 'site_fraco'];

    public function __construct(
        private readonly DailyRepository $daily,
        private readonly CompanyRepository $companies,
        private readonly AiProvider $writer,
        private readonly SettingsCards $cards,
    ) {
    }

    /**
     * @param array<string,mixed> $campaign linha de campaigns
     * @return int quantos leads entraram na fila agora
     */
    public function build(array $campaign, string $date): int
    {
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
            $this->write((int) $company['id']);
            $this->daily->enqueue((int) $company['id'], $id, $date);
            $added++;
        }

        return $added;
    }

    /** Escreve a primeira versão das mensagens, se o lead ainda não tiver nenhuma. */
    public function write(int $companyId): void
    {
        if ($this->daily->latestStrategy($companyId) !== null) {
            return;
        }
        $company = $this->companies->find($companyId);
        if ($company === null) {
            return;
        }
        $score = $this->daily->score($companyId);
        $playbooks = array_column($this->companies->activePlaybooks(), null, 'id');
        $playbook = $playbooks[$score['playbook_id'] ?? 0] ?? null;

        $strategy = $this->writer->write([
            'empresa' => $company,
            'sinais' => $this->daily->signalsFor([$companyId])[$companyId] ?? [],
            'playbook' => $playbook,
            'perfil' => $this->cards->values('perfil'),
        ]);

        $this->daily->insertStrategy([
            'company_id' => $companyId,
            'playbook_id' => $playbook['id'] ?? null,
            'versao' => 1,
            'json_ia' => json_encode($strategy, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            'oferta_principal' => mb_substr($strategy['oferta_principal'], 0, 60),
            'whatsapp' => $strategy['whatsapp'],
            'email_assunto' => mb_substr($strategy['email_assunto'], 0, 120),
            'email_corpo' => $strategy['email_corpo'],
            'confianca' => $strategy['confianca'],
            'provider' => $this->writer->name(),
        ]);
    }

    /**
     * @param array<string,mixed> $company com "sinais"
     * @param array<string,mixed> $filters
     */
    public static function passes(array $company, array $filters): bool
    {
        // Sem telefone nem e-mail não há como abordar.
        if (empty($company['telefone_normalizado']) && empty($company['telefone_celular']) && empty($company['email'])) {
            return false;
        }
        if (!empty($filters['so_celular']) && empty($company['telefone_celular'])) {
            return false;
        }
        if ((int) ($company['avaliacoes'] ?? 0) < (int) ($filters['min_avaliacoes'] ?? 0)) {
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
