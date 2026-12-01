<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\AuditLogRepository;
use App\Repositories\CampaignRepository;
use App\Repositories\DailyRepository;
use App\Services\Jobs\JobQueue;
use Closure;

/**
 * Rodada forçada pela tela, para testar ou adiantar o dia: coleta, processa a fila e monta a
 * Fila do dia sem esperar o cron nem o dia útil. Não há processo longo: a tela chama step()
 * a cada poucos segundos e cada chamada faz uma fatia do trabalho.
 */
final class ForcedRun
{
    /** Quem escreve as mensagens: o Claude pelo conector, a API ou o modelo do playbook. */
    public const WRITERS = ['mcp', 'api', 'template'];
    private const KEY = 'rodada.forcada';
    private const GIVE_UP_SECONDS = 1800;
    private const LEAD_JOBS = ['enrich.contacts', 'enrich.instagram', 'enrich.pagespeed', 'enrich.cnpj', 'instagram.batch', 'diagnose'];

    private readonly Closure $clock;

    /**
     * @param Closure():bool $work processa uma fatia da fila; false = o cron está processando agora
     * @param (Closure():int)|null $clock
     */
    public function __construct(
        private readonly CampaignRepository $campaigns,
        private readonly CampaignRunner $runner,
        private readonly QueueBuilder $builder,
        private readonly DailyRepository $daily,
        private readonly Settings $settings,
        private readonly StrategyWriter $writer,
        private readonly JobQueue $jobs,
        private readonly AuditLogRepository $audit,
        private readonly Closure $work,
        ?Closure $clock = null,
    ) {
        $this->clock = $clock ?? static fn (): int => time();
    }

    /**
     * @param bool $collect buscar lugares novos (gasta crédito da Apify)
     * @param int|null $places limite de lugares desta rodada; null = o de Configurações
     * @throws ValidationException
     */
    public function start(int $campaignId, string $writer, bool $collect, ?int $places = null): void
    {
        if ($this->campaigns->find($campaignId) === null) {
            throw new ValidationException(['id' => 'Campanha não encontrada.']);
        }
        if (!in_array($writer, self::WRITERS, true)) {
            throw new ValidationException(['escritor' => 'Escolha quem escreve as mensagens.']);
        }
        if ($writer === 'api' && !$this->writer->apiAvailable()) {
            throw new ValidationException(['escritor' => 'Salve a chave da API em Configurações para usar essa opção.']);
        }
        if ($places !== null && ($places < 1 || $places > 200)) {
            throw new ValidationException(['lugares' => 'Use de 1 a 200 lugares.']);
        }

        $since = $this->campaigns->lastIds();
        $searches = 0;
        // Coleta já em andamento: a tela só passa a acompanhar.
        if ($collect && $this->campaigns->running($campaignId) === 0) {
            $searches = $this->runner->run($campaignId, 'painel', $places);
        }
        $this->save([
            'campanha' => $campaignId,
            'escritor' => $writer,
            'buscas' => $searches,
            'busca_desde' => $since['busca'],
            'job_desde' => $since['job'],
            'iniciada' => ($this->clock)(),
            'fase' => 'coletando',
            'entraram' => 0,
        ]);
    }

    /**
     * Faz uma fatia do trabalho e devolve o andamento.
     *
     * @return array<string,mixed>|null null = nenhuma rodada aberta
     */
    public function step(string $today): ?array
    {
        $state = $this->state();
        if ($state === null || $state['fase'] === 'concluida') {
            return $this->report($today);
        }
        $campaign = $this->campaigns->find((int) $state['campanha']);
        if ($campaign === null) {
            $this->clear();

            return null;
        }
        $busy = !($this->work)();
        $this->settings->refresh();
        $id = (int) $campaign['id'];
        $late = ($this->clock)() - (int) $state['iniciada'] > self::GIVE_UP_SECONDS;

        if ($state['fase'] === 'coletando') {
            $collecting = $this->campaigns->running($id) > 0 || $this->campaigns->openJobs(self::LEAD_JOBS) > 0;
            if (!$collecting || $late) {
                $state['entraram'] = $this->builder->build($campaign, $today, $state['escritor']);
                $this->requestMessages($id, $today, $state['escritor']);
                $state['fase'] = 'escrevendo';
            }
        }
        if ($state['fase'] === 'escrevendo') {
            $writing = $state['escritor'] === 'api' && $this->campaigns->openJobs(['ai.strategy']) > 0;
            if (!$writing || $late) {
                $state['fase'] = 'concluida';
                $this->audit->add('painel', 'campanhas.rodada_forcada', ['id' => $id, 'entraram' => $state['entraram']], $late ? 'tempo esgotado' : 'ok');
            }
        }
        $this->save($state);

        return $this->report($today, $busy);
    }

    /** @return array<string,mixed>|null andamento, sem processar nada */
    public function report(string $today, bool $busy = false): ?array
    {
        $state = $this->state();
        $campaign = $state === null ? null : $this->campaigns->find((int) $state['campanha']);
        if ($state === null || $campaign === null) {
            return null;
        }
        $id = (int) $campaign['id'];
        $minimum = (int) $campaign['nota_minima'];
        $funnel = $this->campaigns->funnel($id, $minimum);

        return [
            'campanha' => $id,
            'nome' => $campaign['nome'],
            'fase' => $state['fase'],
            'escritor' => $state['escritor'],
            'buscas' => $this->campaigns->searchesAfter($id, (int) $state['busca_desde']),
            'empresas' => $funnel['empresas'],
            'com_nota' => $funnel['com_nota'],
            'nota_minima' => $minimum,
            'entraram' => (int) $state['entraram'],
            'na_fila' => $this->daily->addedOn($id, $today),
            'limite_dia' => (int) $campaign['leads_por_dia'],
            'sem_mensagem' => count($this->daily->withoutMessageIn($id, $today)),
            'pendentes' => $this->campaigns->openJobs(['apify.start', 'apify.poll', 'apify.import', ...self::LEAD_JOBS]),
            'erros' => $this->campaigns->jobErrorsAfter((int) $state['job_desde']),
            'ocupado' => $busy,
        ];
    }

    public function clear(): void
    {
        $this->settings->delete(self::KEY);
    }

    private function requestMessages(int $campaignId, string $today, string $writer): void
    {
        // Escolheu o Claude: o plano B das 07:55 não passa por cima destes leads.
        if ($writer === 'mcp') {
            $this->daily->waitForClaude($campaignId, $today);

            return;
        }
        foreach ($this->daily->withoutMessageIn($campaignId, $today) as $companyId) {
            $this->builder->requestMessage($companyId, $writer);
        }
    }

    /** @return array<string,mixed>|null */
    private function state(): ?array
    {
        $state = $this->settings->getJson(self::KEY);

        return is_array($state) ? $state : null;
    }

    /** @param array<string,mixed> $state */
    private function save(array $state): void
    {
        $this->settings->setJson(self::KEY, $state);
    }
}
