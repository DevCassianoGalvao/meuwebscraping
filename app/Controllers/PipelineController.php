<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Repositories\EmailRepository;
use App\Repositories\ReportRepository;
use App\Services\EmailQueue;
use App\Services\LeadActions;
use App\Services\ValidationException;

/** Pipeline: quadro do funil, resultados por recorte e a fila de e-mails. */
final class PipelineController extends Controller
{
    private const CUTS = ['nicho', 'playbook', 'sinal', 'canal', 'cidade'];

    public function index(Request $request): Response
    {
        return $this->view('pipeline', [
            'titulo' => 'Pipeline',
            'ativo' => 'pipeline',
            'scripts' => ['chart.umd.min.js', 'ficha.js', 'pipeline.js'],
            'estado' => $this->state('nicho', 30),
        ]);
    }

    public function refresh(Request $request): Response
    {
        $cut = (string) $request->query('recorte', 'nicho');
        $days = (int) $request->query('dias', 30);

        return Response::json($this->state(in_array($cut, self::CUTS, true) ? $cut : 'nicho', in_array($days, [7, 30, 90, 365], true) ? $days : 30));
    }

    /** Arrastar um cartão: muda a etapa sem mexer na data e nas anotações. */
    public function move(Request $request): Response
    {
        $id = (int) $request->input('id', 0);
        $stage = (string) $request->input('etapa', '');
        try {
            $actions = $this->container->get(LeadActions::class);
            $current = $this->container->get(\App\Repositories\DailyRepository::class)->pipeline($id) ?? [];
            $next = substr((string) ($current['proxima_acao_em'] ?? ''), 0, 10);
            // Ganho e perdido encerram: sem próxima ação.
            $actions->changeStage($id, $stage, in_array($stage, ['ganho', 'perdido'], true) ? null : $next, null);
        } catch (ValidationException $e) {
            return Response::json(['erro' => $e->getMessage(), 'campos' => $e->errors], 422);
        }

        return Response::json(['ok' => true]);
    }

    /** E-mails aprovados: aprovar vários de uma vez (só no modo SMTP). */
    public function approveEmails(Request $request): Response
    {
        $ids = array_values(array_filter(array_map('intval', (array) $request->input('ids', []))));
        $result = $this->container->get(EmailQueue::class)->approve($ids);

        return Response::json([
            'mensagem' => count($result['aprovados']) . ' aprovado(s)' . ($result['recusados'] ? ', ' . count($result['recusados']) . ' recusado(s)' : '') . '.',
        ]);
    }

    /** @return array<string,mixed> */
    private function state(string $cut, int $days): array
    {
        $reports = $this->container->get(ReportRepository::class);
        $email = $this->container->get(EmailQueue::class);
        $board = array_map(static fn (array $rows) => array_map(static fn (array $r) => [
            'id' => (int) $r['id'],
            'nome' => $r['nome'],
            'local' => implode(', ', array_filter([$r['bairro'], $r['cidade']])),
            'faixa' => $r['faixa'] ?: 'C',
            'total' => $r['total'] === null ? null : (int) $r['total'],
            'proxima' => $r['proxima_acao_em'] === null ? null : substr($r['proxima_acao_em'], 0, 10),
            'notas' => mb_substr(trim((string) $r['notas']), -140),
            'canal' => $r['ultimo_canal'],
            'toques' => (int) $r['toques'],
        ], $rows), $reports->board());

        return [
            'quadro' => $board,
            'contagem' => $reports->stageCounts(),
            'recorte' => $cut,
            'dias' => $days,
            'metricas' => $reports->metrics($cut, $days),
            'email_modo' => $email->mode(),
            'emails_aguardando' => array_map(static fn (array $r) => [
                'id' => (int) $r['id'], 'nome' => $r['nome'], 'email' => $r['email'], 'faixa' => $r['faixa'] ?: 'C',
                'assunto' => $r['email_assunto'], 'confianca' => (float) $r['confianca'],
            ], $email->waiting()),
            'emails' => array_map(static fn (array $r) => [
                'id' => (int) $r['company_id'], 'nome' => $r['nome'], 'destino' => $r['destino'], 'assunto' => $r['assunto'],
                'status' => $r['status'], 'dia' => $r['followup_dia'] === null ? null : (int) $r['followup_dia'],
                'enviado_em' => $r['enviado_em'], 'erro' => $r['erro'],
            ], $this->container->get(EmailRepository::class)->recent()),
            'hoje' => date('Y-m-d'),
        ];
    }
}
