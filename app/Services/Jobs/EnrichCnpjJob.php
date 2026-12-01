<?php

declare(strict_types=1);

namespace App\Services\Jobs;

use App\Repositories\CompanyRepository;
use App\Sources\BrasilApi;
use App\Support\Phone;

/** enrich.cnpj: telefone e e-mail do cadastro; e-mail repetido em vários CNPJs é marcado como de contador. */
final class EnrichCnpjJob implements JobHandler
{
    public function __construct(
        private readonly CompanyRepository $companies,
        private readonly BrasilApi $api,
        private readonly JobQueue $queue,
    ) {
    }

    public function handle(Job $job): void
    {
        $id = (int) ($job->payload['company_id'] ?? 0);
        $company = $this->companies->find($id);
        if ($company === null || empty($company['cnpj'])) {
            return;
        }
        $data = $this->api->cnpj((string) $company['cnpj']);
        if ($data !== null) {
            $phone = Phone::normalize((string) ($data['ddd_telefone_1'] ?? ''));
            $email = mb_strtolower(trim((string) ($data['email'] ?? '')));
            $email = filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null;
            $this->companies->fillEmpty($id, [
                'telefone' => $phone === null ? null : Phone::format($phone),
                'telefone_normalizado' => $phone,
                'telefone_celular' => Phone::isMobile($phone) ? $phone : null,
                'email' => $email,
                'email_origem' => $email === null ? null : 'cnpj',
                'endereco' => mb_substr(trim(implode(', ', array_filter([$data['logradouro'] ?? null, $data['numero'] ?? null]))), 0, 255) ?: null,
                'bairro' => mb_substr((string) ($data['bairro'] ?? ''), 0, 120) ?: null,
            ]);
            if ($email !== null) {
                $this->companies->flagAccountantEmail($email);
            }
        }
        $this->queue->push('diagnose', ['company_id' => $id], 0, 4);
    }

    public function failed(Job $job, string $error): void
    {
        $this->queue->push('diagnose', ['company_id' => (int) ($job->payload['company_id'] ?? 0)], 0, 4);
    }
}
