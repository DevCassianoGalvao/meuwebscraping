<?php

declare(strict_types=1);

namespace App\Services\Jobs;

use App\Repositories\CompanyRepository;
use App\Sources\ContactSource;
use App\Support\Link;
use App\Support\Phone;

/** enrich.contacts: visita o site da empresa, completa os contatos e pede o diagnóstico. */
final class EnrichContactsJob implements JobHandler
{
    public function __construct(
        private readonly CompanyRepository $companies,
        private readonly ContactSource $contacts,
        private readonly JobQueue $queue,
    ) {
    }

    public function handle(Job $job): void
    {
        $id = (int) ($job->payload['company_id'] ?? 0);
        $company = $this->companies->find($id);
        if ($company === null) {
            return;
        }
        if (!empty($company['website'])) {
            $site = $this->contacts->inspect($company['website']);
            $this->companies->addPayload($id, 'site', $site);

            $email = self::bestEmail($site['emails'], (string) $company['dominio']);
            $mobiles = array_values(array_filter($site['whatsapps'], Phone::isMobile(...)));
            // Site próprio que abriu: mede no PageSpeed, se a campanha pedir.
            $sources = $this->companies->campaignSources($id);
            if (($site['tipo'] ?? '') === 'site' && !empty($site['alcancado']) && ($sources === null || in_array('pagespeed', $sources, true))) {
                $this->queue->push('enrich.pagespeed', ['company_id' => $id], 30, 7, 2);
            }
            $this->companies->fillEmpty($id, [
                'email' => $email,
                'email_origem' => $email === null ? null : 'site',
                'instagram' => $site['instagram'],
                'telefone_celular' => $mobiles[0] ?? null,
            ]);
        }
        $this->queue->push('diagnose', ['company_id' => $id], 0, 4);
    }

    public function failed(Job $job, string $error): void
    {
        // Sem os contatos, o diagnóstico ainda vale com o que veio do Maps.
        $this->queue->push('diagnose', ['company_id' => (int) ($job->payload['company_id'] ?? 0)], 0, 4);
    }

    /**
     * E-mail do domínio da empresa primeiro.
     *
     * @param list<string> $emails
     */
    private static function bestEmail(array $emails, string $domain): ?string
    {
        foreach ($emails as $email) {
            if ($domain !== '' && Link::host(substr((string) strrchr($email, '@'), 1)) === $domain) {
                return $email;
            }
        }

        return $emails[0] ?? null;
    }
}
