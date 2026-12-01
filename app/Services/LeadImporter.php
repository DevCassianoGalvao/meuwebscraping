<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\CompanyRepository;
use App\Services\Jobs\JobQueue;

/** Une o lead à empresa existente (ou cria), respeitando a supressão, e agenda o enriquecimento. */
final class LeadImporter
{
    public function __construct(
        private readonly CompanyRepository $companies,
        private readonly JobQueue $queue,
    ) {
    }

    /**
     * @param array<string,mixed> $data colunas de companies
     * @return int|null id da empresa, ou null quando ela pediu para não ser contatada
     */
    public function import(array $data): ?int
    {
        if ($this->companies->isSuppressed(self::suppressionKeys($data))) {
            return null;
        }

        $existing = $this->companies->findDuplicate($data);
        if ($existing === null) {
            $id = $this->companies->insert($data);
        } else {
            $id = (int) $existing['id'];
            $this->companies->fillEmpty($id, $data);
        }

        // enrich.contacts termina chamando o diagnóstico; sem site, vai direto.
        $website = $data['website'] ?? $existing['website'] ?? null;
        $this->queue->push($website ? 'enrich.contacts' : 'diagnose', ['company_id' => $id], 0, $website ? 6 : 4);

        return $id;
    }

    /**
     * @param array<string,mixed> $data
     * @return list<array{tipo:string, valor:string}>
     */
    private static function suppressionKeys(array $data): array
    {
        $keys = [];
        foreach (['email' => 'email', 'telefone_normalizado' => 'telefone', 'telefone_celular' => 'telefone', 'dominio' => 'dominio'] as $column => $type) {
            if (!empty($data[$column])) {
                $keys[] = ['tipo' => $type, 'valor' => mb_strtolower((string) $data[$column])];
            }
        }

        if (!empty($data['instagram'])) {
            $keys[] = ['tipo' => 'instagram', 'valor' => mb_strtolower((string) $data['instagram'])];
        }

        return $keys;
    }
}
