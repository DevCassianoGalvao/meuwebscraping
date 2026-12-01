<?php

declare(strict_types=1);

namespace App\Sources;

use App\Services\Jobs\JobQueue;
use App\Services\LeadImporter;

/** searches.tipo = cnpj: empresas abertas nos últimos dias, por CNAE e município (base aberta da Receita). */
final class CnpjKind implements SearchKind
{
    private const SIZES = ['MICRO EMPRESA' => 'ME', 'EMPRESA DE PEQUENO PORTE' => 'EPP', 'DEMAIS' => 'DEMAIS'];

    public function __construct(
        private readonly OptionalApify $actor,
        private readonly LeadImporter $importer,
        private readonly JobQueue $queue,
    ) {
    }

    public function actorKey(): string
    {
        return 'cnpj';
    }

    public function input(array $params): array
    {
        return $this->actor->cnpjInput($params['cnae'], $params['uf'], $params['municipio'], (int) $params['dias'], (int) $params['limite']);
    }

    public function estimateUsd(array $params): float
    {
        return $this->actor->usd('cnpj', (int) $params['limite']);
    }

    public function source(): string
    {
        return 'cnpj';
    }

    public function minimize(array $item): array
    {
        return array_intersect_key($item, array_flip(['cnpj', 'razao_social', 'nome_fantasia', 'cnae_principal', 'cnae_formatado', 'municipio', 'uf', 'porte', 'data_abertura', 'tem_email', 'tem_telefone']));
    }

    public function import(array $item, array $search): array
    {
        $cnpj = preg_replace('/\D/', '', (string) ($item['cnpj'] ?? ''));
        if (strlen((string) $cnpj) !== 14) {
            return ['guardar' => false, 'empresa' => null];
        }
        $name = trim((string) ($item['nome_fantasia'] ?? '')) ?: trim((string) ($item['razao_social'] ?? ''));
        $date = (string) ($item['data_abertura'] ?? '');
        $companyId = $this->importer->import([
            'nome' => mb_substr(mb_convert_case($name, MB_CASE_TITLE), 0, 255),
            'nome_fantasia' => mb_substr((string) ($item['nome_fantasia'] ?? ''), 0, 255) ?: null,
            'cnpj' => $cnpj,
            'cnae' => mb_substr((string) ($item['cnae_formatado'] ?? $item['cnae_principal'] ?? ''), 0, 10) ?: null,
            'cidade' => $search['cidade'] ?? null,
            'uf' => $search['uf'] ?? null,
            'porte' => self::SIZES[mb_strtoupper((string) ($item['porte'] ?? ''))] ?? null,
            'data_abertura' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) ? $date : null,
            'fonte' => 'cnpj',
        ]);
        if ($companyId === null) {
            return ['guardar' => false, 'empresa' => null];
        }
        // Contatos do cadastro pela BrasilAPI (grátis), em seguida.
        if (!empty($item['tem_email']) || !empty($item['tem_telefone'])) {
            $this->queue->push('enrich.cnpj', ['company_id' => $companyId], 0, 6);
        }

        return ['guardar' => true, 'empresa' => $companyId];
    }

    public function finish(array $search): void
    {
    }
}
