<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Repositories\CampaignRepository;
use App\Repositories\PlaybookRepository;
use App\Services\Apify\SpendLedger;
use App\Services\CampaignRunner;
use App\Services\Campaigns;
use App\Services\ForcedRun;
use App\Services\SettingsCards;
use App\Services\StrategyWriter;
use App\Services\ValidationException;
use Closure;

final class CampaignController extends Controller
{
    /** Menos que isto de empresas novas na última rodada indica esgotamento. */
    private const LOW_YIELD = 5;

    public function index(Request $request): Response
    {
        return $this->view('campanhas', [
            'titulo' => 'Campanhas',
            'ativo' => 'campanhas',
            'scripts' => ['campanhas.js'],
            'estado' => $this->state(),
        ]);
    }

    public function refresh(Request $request): Response
    {
        return Response::json($this->state());
    }

    public function save(Request $request): Response
    {
        return $this->act(function () use ($request): string {
            $id = (int) $request->input('id', 0);
            $this->service()->save($request->all(), $id ?: null);

            return 'Campanha salva.';
        });
    }

    /** @param array<string,string> $params */
    public function status(Request $request, array $params): Response
    {
        return $this->act(function () use ($request, $params): string {
            $active = filter_var($request->input('ativa', false), FILTER_VALIDATE_BOOL);
            $this->service()->setActive((int) $params['id'], $active);

            return $active ? 'Campanha ativada.' : 'Campanha pausada.';
        });
    }

    /** @param array<string,string> $params */
    public function run(Request $request, array $params): Response
    {
        return $this->act(function () use ($request, $params): string {
            $places = (int) $request->input('lugares', 0);
            $collect = filter_var($request->input('coletar', true), FILTER_VALIDATE_BOOL);
            $this->forced()->start(
                (int) $params['id'],
                (string) $request->input('escritor', 'mcp'),
                $collect,
                $places > 0 ? $places : null,
            );

            return 'Rodada iniciada. Deixe esta tela aberta.';
        });
    }

    /** Uma fatia da rodada forçada. Demora alguns segundos. */
    public function step(Request $request): Response
    {
        // Libera a sessão para as outras telas continuarem respondendo.
        session_write_close();
        set_time_limit(90);
        ignore_user_abort(true);
        $this->forced()->step(date('Y-m-d'));

        return Response::json($this->state());
    }

    public function closeRun(Request $request): Response
    {
        return $this->act(function (): string {
            $this->forced()->clear();

            return 'Acompanhamento fechado.';
        });
    }

    /** @param array<string,string> $params */
    public function duplicate(Request $request, array $params): Response
    {
        return $this->act(function () use ($request, $params): string {
            $this->service()->duplicate((int) $params['id'], (string) $request->input('cidade', ''));

            return 'Campanha duplicada, pausada. Adicione os bairros.';
        });
    }

    /** @param array<string,string> $params */
    public function reset(Request $request, array $params): Response
    {
        return $this->act(function () use ($params): string {
            $this->service()->resetSweep((int) $params['id']);

            return 'Varredura recomeçada.';
        });
    }

    /** @param Closure(): string $action devolve a mensagem para o usuário */
    private function act(Closure $action): Response
    {
        try {
            $message = $action();
        } catch (ValidationException $e) {
            return Response::json(['erro' => $e->getMessage(), 'campos' => $e->errors], 422);
        }

        return Response::json(['mensagem' => $message] + $this->state());
    }

    /** @return array<string,mixed> */
    private function state(): array
    {
        $repository = $this->container->get(CampaignRepository::class);
        $runner = $this->container->get(CampaignRunner::class);
        $ledger = $this->container->get(SpendLedger::class);
        $cards = $this->container->get(SettingsCards::class);

        $campaigns = array_map(function (array $c) use ($repository, $runner): array {
            $id = (int) $c['id'];
            $neighborhoods = json_decode((string) $c['bairros_json'], true) ?: [];
            $swept = $runner->swept($c);
            $filters = json_decode((string) $c['filtros_json'], true) ?: [];
            $plan = $runner->plan($c);
            $yield = $repository->lastYield($id);
            $running = $repository->running($id) > 0;

            $warning = null;
            if (!$running && $plan['alvos'] === [] && in_array('maps', CampaignRunner::sources($c), true)) {
                $warning = $neighborhoods === []
                    ? 'A cidade já foi buscada. Adicione bairros para achar mais empresas, ou recomece a varredura.'
                    : 'Todos os bairros foram varridos. Adicione outro bairro, duplique para uma cidade vizinha ou recomece.';
            } elseif (!$running && $yield !== null && $yield['novos'] < self::LOW_YIELD) {
                $next = $plan['alvos'][0] ?? '';
                $warning = "Poucas empresas novas na última rodada ({$yield['novos']})."
                    . ($next !== '' ? " Próximo bairro: {$next}." : ' Considere outro nicho ou cidade.');
            }

            return [
                'id' => $id,
                'nome' => $c['nome'],
                'termos' => json_decode((string) $c['termos_json'], true) ?: [],
                'cidade' => $c['cidade'],
                'uf' => $c['uf'],
                'bairros' => array_map(static fn (string $n) => ['nome' => $n, 'varrido' => in_array($n, $swept, true)], $neighborhoods),
                'playbook_id' => (int) $c['playbook_id'],
                'playbook' => $c['playbook_nome'],
                'sem_site' => (bool) ($filters['sem_site'] ?? false),
                'so_celular' => (bool) ($filters['so_celular'] ?? false),
                'min_avaliacoes' => (int) ($filters['min_avaliacoes'] ?? 0),
                'excluir' => $filters['excluir'] ?? [],
                'instagram_so_cidade' => (bool) ($filters['instagram_so_cidade'] ?? true),
                'fontes' => CampaignRunner::sources($c),
                'cnae' => (string) ($c['cnae'] ?? ''),
                'nota_minima' => (int) $c['nota_minima'],
                'leads_por_dia' => (int) $c['leads_por_dia'],
                'dias' => array_map('intval', explode(',', $c['dias_semana'])),
                'ativa' => $c['status'] === 'ativa',
                'rodando' => $running,
                'plano' => $plan,
                'rendimento' => $yield,
                'aviso' => $warning,
            ];
        }, $repository->all());

        $apify = $this->container->get('apify.config');
        $maps = $apify['google_maps'];

        return [
            'rodada' => $this->forced()->report(date('Y-m-d')),
            'tem_api' => $this->container->get(StrategyWriter::class)->apiAvailable(),
            'escritor_padrao' => $cards->value('ia', 'gerador') === 'api' ? 'api' : 'mcp',
            'campanhas' => $campaigns,
            'playbooks' => array_map(
                static fn (array $p) => ['id' => (int) $p['id'], 'nome' => $p['nome']],
                $this->container->get(PlaybookRepository::class)->all(),
            ),
            'gasto' => $ledger->spentThisMonthUsd(),
            'reservado' => $ledger->committedUsd(),
            'teto' => (float) $cards->value('coleta', 'teto_usd'),
            'horario' => $cards->value('coleta', 'horario'),
            'lugares_dia' => (int) $cards->value('coleta', 'lugares_dia'),
            'usd_por_lugar' => $maps['usd_por_lugar'],
            'usd_por_busca_ig' => $apify['instagram']['usd_por_busca'],
            'usd_por_perfil_ig' => $apify['instagram']['usd_por_perfil'],
            'opcionais' => $apify['opcionais'],
            'perfis_busca' => (int) $cards->value('coleta', 'perfis_busca'),
            'perfis_dia' => (int) $cards->value('coleta', 'perfis_instagram_dia'),
            'dia_hoje' => (int) date('N'),
        ];
    }

    private function forced(): ForcedRun
    {
        return $this->container->get(ForcedRun::class);
    }

    private function service(): Campaigns
    {
        return $this->container->get(Campaigns::class);
    }
}
