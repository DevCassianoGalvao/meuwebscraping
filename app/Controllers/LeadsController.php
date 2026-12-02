<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Ai\AiException;
use App\Core\Request;
use App\Core\Response;
use App\Repositories\CampaignRepository;
use App\Repositories\DailyRepository;
use App\Repositories\ReportRepository;
use App\Services\LeadActions;
use App\Services\QueueBuilder;
use App\Services\StrategyWriter;
use App\Services\ValidationException;
use App\Services\WhatsAppLink;

/** Tela Leads: a base toda, com filtros, ações em lote e exportação. */
final class LeadsController extends Controller
{
    private const PER_PAGE = 50;
    private const FILTERS = ['texto', 'cidade', 'bairro', 'nicho', 'faixa', 'sinal', 'etapa', 'canal', 'fonte', 'campanha', 'situacao', 'nota_min', 'dias'];
    private const MAX_BATCH = 100;
    private const MAX_EXPORT = 5000;

    public function index(Request $request): Response
    {
        return $this->view('leads', [
            'titulo' => 'Leads',
            'ativo' => 'leads',
            'scripts' => ['ficha.js', 'leads.js'],
            'estado' => [
                'campanhas' => array_map(static fn (array $c) => ['id' => (int) $c['id'], 'nome' => $c['nome']], $this->container->get(CampaignRepository::class)->all()),
                'cidades' => $this->container->get(ReportRepository::class)->cities(),
                'tem_api' => $this->container->get(StrategyWriter::class)->apiAvailable(),
                'lista' => $this->list([], 1, 'nota'),
            ],
        ]);
    }

    public function search(Request $request): Response
    {
        return Response::json($this->list($this->filters($request), max(1, (int) $request->query('pagina', 1)), (string) $request->query('ordem', 'nota')));
    }

    /** Ações em lote: fila de hoje, mensagens (modelo ou API) e descarte. */
    public function batch(Request $request): Response
    {
        // Mensagens pela API podem demorar: libera a sessão.
        session_write_close();
        $ids = array_values(array_unique(array_filter(array_map('intval', (array) $request->input('ids', [])))));
        $action = (string) $request->input('acao', '');
        if ($ids === [] || count($ids) > self::MAX_BATCH) {
            return Response::json(['erro' => 'Selecione de 1 a ' . self::MAX_BATCH . ' leads.'], 422);
        }
        $actions = $this->container->get(LeadActions::class);
        $writer = $this->container->get(StrategyWriter::class);
        $daily = $this->container->get(DailyRepository::class);
        $done = 0;
        $skipped = 0;
        $started = microtime(true);

        foreach ($ids as $id) {
            try {
                switch ($action) {
                    case 'fila':
                        $ok = $actions->queueToday($id);
                        break;
                    case 'modelo':
                        $writer->rewriteTemplate($id);
                        $ok = true;
                        break;
                    case 'api':
                        $ok = $this->viaApi($id, $daily);
                        break;
                    case 'encerrar':
                        $actions->close($id);
                        $ok = true;
                        break;
                    case 'descartar':
                        $actions->discard($id);
                        $ok = true;
                        break;
                    default:
                        throw new ValidationException(['acao' => 'Ação desconhecida.']);
                }
            } catch (ValidationException $e) {
                if (isset($e->errors['acao'])) {
                    return Response::json(['erro' => $e->getMessage()], 422);
                }
                $ok = false;
            } catch (AiException) {
                $ok = false;
            }
            $ok ? $done++ : $skipped++;
            if ($action === 'api' && microtime(true) - $started > 50) {
                break; // o resto vai para a fila de jobs
            }
        }
        if ($action === 'fila') {
            // Quem entrou ganha mensagem conforme o gerador de Configurações.
            $builder = $this->container->get(QueueBuilder::class);
            foreach ($ids as $id) {
                $builder->requestMessage($id, $this->defaultWriter());
            }
        }
        $names = ['fila' => 'na fila de hoje', 'modelo' => 'com mensagem nova pelo modelo', 'api' => 'enviados para a API', 'descartar' => 'descartados', 'encerrar' => 'encerrados'];

        return Response::json([
            'mensagem' => "{$done} lead(s) {$names[$action]}" . ($skipped > 0 ? ", {$skipped} ignorado(s)" : '') . '.',
        ]);
    }

    public function export(Request $request): Response
    {
        $rows = $this->container->get(ReportRepository::class)->leads($this->filters($request), 1, self::MAX_EXPORT, (string) $request->query('ordem', 'nota'))['itens'];
        $out = fopen('php://temp', 'r+');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, ['id', 'nome', 'nicho', 'bairro', 'cidade', 'uf', 'telefone', 'email', 'site', 'instagram', 'nota_google', 'avaliacoes', 'score', 'faixa', 'etapa', 'sinais', 'fonte', 'criado_em'], ';');
        foreach ($rows as $r) {
            fputcsv($out, array_map(self::safeCell(...), [
                $r['id'], $r['nome'], $r['segmento'], $r['bairro'], $r['cidade'], $r['uf'], $r['telefone'], $r['email'], $r['website'],
                $r['instagram'], $r['nota'], $r['avaliacoes'], $r['total'], $r['faixa'], $r['etapa'], $r['sinais'], $r['fonte'], $r['created_at'],
            ]), ';');
        }
        rewind($out);
        $csv = (string) stream_get_contents($out);

        return new Response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="leads-' . date('Y-m-d') . '.csv"',
        ]);
    }

    private function viaApi(int $id, DailyRepository $daily): bool
    {
        $writer = $this->container->get(StrategyWriter::class);
        if (!$writer->apiAvailable()) {
            throw new ValidationException(['acao' => 'Salve a chave da API em Configurações para usar essa opção.']);
        }
        if ($daily->latestStrategy($id) === null) {
            $writer->writeWithApi($id, 25.0);
        } else {
            $writer->rewrite($id, 'angulo');
        }

        return true;
    }

    private function defaultWriter(): string
    {
        return $this->container->get(\App\Services\SettingsCards::class)->value('ia', 'gerador') === 'api' ? 'api' : 'mcp';
    }

    /** @return array<string,mixed> */
    private function filters(Request $request): array
    {
        $filters = [];
        foreach (self::FILTERS as $key) {
            $value = $request->query($key);
            if (is_scalar($value) && trim((string) $value) !== '') {
                $filters[$key] = mb_substr(trim((string) $value), 0, 120);
            }
        }

        return $filters;
    }

    /**
     * @param array<string,mixed> $filters
     * @return array<string,mixed>
     */
    private function list(array $filters, int $page, string $order): array
    {
        $result = $this->container->get(ReportRepository::class)->leads($filters, $page, self::PER_PAGE, $order);

        return [
            'total' => $result['total'],
            'pagina' => $page,
            'paginas' => max(1, (int) ceil($result['total'] / self::PER_PAGE)),
            'itens' => array_map(static fn (array $r) => [
                'id' => (int) $r['id'],
                'nome' => $r['nome'],
                'nicho' => $r['segmento'],
                'local' => implode(', ', array_filter([$r['bairro'], $r['cidade']])),
                'nota' => $r['nota'] === null ? null : (float) $r['nota'],
                'avaliacoes' => $r['avaliacoes'] === null ? null : (int) $r['avaliacoes'],
                'total' => $r['total'] === null ? null : (int) $r['total'],
                'faixa' => $r['faixa'] ?: 'C',
                'etapa' => $r['etapa'],
                'fila' => $r['fila'],
                'fonte' => $r['fonte'],
                'numero' => WhatsAppLink::number($r['telefone_celular'], $r['telefone_normalizado']),
                'email' => $r['email'] !== null,
                'instagram' => $r['instagram'],
                'site' => $r['website'] !== null,
                'tem_mensagem' => (bool) $r['tem_mensagem'],
                'escrita_por' => $r['escrita_por'],
                'sinais' => $r['sinais'] === null ? [] : array_slice(explode(',', $r['sinais']), 0, 4),
            ], $result['itens']),
        ];
    }

    /** Planilhas executam células que começam com = + - @: viram texto. */
    private static function safeCell(mixed $value): string
    {
        $value = (string) ($value ?? '');

        return preg_match('/^[=+\-@\t\r]/', $value) ? "'" . $value : $value;
    }
}
