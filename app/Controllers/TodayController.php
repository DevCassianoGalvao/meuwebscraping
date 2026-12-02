<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Ai\AiException;
use App\Ai\UsageLedger;
use App\Core\Request;
use App\Core\Response;
use App\Repositories\CampaignRepository;
use App\Repositories\CompanyRepository;
use App\Repositories\DailyRepository;
use App\Services\Apify\SpendLedger;
use App\Services\EmailQueue;
use App\Services\FollowUps;
use App\Services\LeadActions;
use App\Services\Settings;
use App\Services\SettingsCards;
use App\Services\StrategyWriter;
use App\Services\ValidationException;
use App\Services\WhatsAppLink;
use App\Support\Phone;
use Closure;

/** Tela Hoje (fila do dia) e a ficha do lead. */
final class TodayController extends Controller
{
    public function index(Request $request): Response
    {
        // No primeiro acesso, o assistente aparece antes da fila.
        if (!$this->container->get(Settings::class)->getBool(OnboardingController::DONE)) {
            return $this->redirect('/primeiro-acesso');
        }

        return $this->view('hoje', [
            'titulo' => 'Hoje',
            'ativo' => 'hoje',
            'scripts' => ['ficha.js', 'hoje.js'],
            'aviso' => $this->container->get(SettingsCards::class)->metaExpiryWarning(),
            'estado' => $this->state(),
        ]);
    }

    public function refresh(Request $request): Response
    {
        return Response::json($this->state());
    }

    /** @param array<string,string> $params */
    public function lead(Request $request, array $params): Response
    {
        $id = (int) $params['id'];
        $company = $this->container->get(CompanyRepository::class)->find($id);
        if ($company === null) {
            return Response::json(['erro' => 'Lead não encontrado.'], 404);
        }
        $daily = $this->daily();
        $strategy = $daily->latestStrategy($id);
        $extra = $strategy === null ? [] : (json_decode((string) $strategy['json_ia'], true) ?: []);
        $pipeline = $daily->pipeline($id);
        $score = $daily->score($id);

        return Response::json([
            'id' => $id,
            'nome' => $company['nome'],
            'segmento' => $company['segmento'],
            'bairro' => $company['bairro'],
            'cidade' => $company['cidade'],
            'uf' => $company['uf'],
            'telefone' => $company['telefone_celular'] ? Phone::format($company['telefone_celular']) : $company['telefone'],
            'whatsapp_numero' => WhatsAppLink::number($company['telefone_celular'], $company['telefone_normalizado']),
            'email' => $company['email'],
            'nota' => $company['nota'] === null ? null : (float) $company['nota'],
            'avaliacoes' => $company['avaliacoes'],
            'fonte' => ['google_maps' => 'Google Maps', 'instagram' => 'Instagram', 'tiktok' => 'TikTok', 'cnpj' => 'Cadastro do CNPJ'][$company['fonte']] ?? $company['fonte'],
            'tiktok' => $company['tiktok'],
            'anuncia' => isset($this->container->get(CompanyRepository::class)->socialProfiles($id)['meta_ads']),
            'data_abertura' => $company['data_abertura'],
            // Só links http(s): o endereço vem de fora.
            'maps_url' => self::safeUrl($company['maps_url']),
            'site' => self::safeUrl($company['website']),
            'instagram' => $company['instagram'],
            'suprimido' => $daily->isSuppressed($id),
            'email_envio' => $this->container->get(EmailQueue::class)->status($id),
            'email_aberto' => false,
            'sinais' => $daily->signalsFor([$id])[$id] ?? [],
            'score' => $score === null ? null : [
                'total' => (int) $score['total'], 'faixa' => $score['faixa'], 'playbook' => $score['playbook'],
                'partes' => [
                    ['Necessidade', (int) $score['necessidade'], 40], ['Capacidade', (int) $score['capacidade'], 25],
                    ['Encaixe', (int) $score['encaixe'], 20], ['Contato', (int) $score['contato'], 15],
                ],
            ],
            'estrategia' => $strategy === null ? null : [
                'oferta' => $strategy['oferta_principal'],
                'resumo' => $extra['resumo_para_voce'] ?? '',
                'angulo' => $extra['angulo'] ?? '',
                'objecoes' => $extra['objecoes_provaveis'] ?? [],
                'fatos' => $extra['fatos_citados'] ?? [],
                'followups' => $extra['followups'] ?? [],
                'confianca' => (float) $strategy['confianca'],
                'provider' => $strategy['provider'],
                'modelo' => $strategy['modelo'],
                'versao' => (int) $strategy['versao'],
                'dm' => (string) $strategy['dm'],
                'whatsapp' => $strategy['whatsapp'],
                'email_assunto' => $strategy['email_assunto'],
                'email_corpo' => $strategy['email_corpo'],
            ],
            'versoes' => array_map(static fn (array $v) => [
                'versao' => (int) $v['versao'], 'provider' => $v['provider'], 'quando' => $v['created_at'],
            ], $daily->versions($id)),
            'ofertas' => StrategyWriter::OFFERS,
            'ia_disponivel' => $this->container->get(StrategyWriter::class)->apiAvailable(),
            'pipeline' => [
                'etapa' => $pipeline['etapa'] ?? 'novo',
                'proxima_acao' => substr((string) ($pipeline['proxima_acao_em'] ?? ''), 0, 10),
                'notas' => (string) ($pipeline['notas'] ?? ''),
            ],
            'historico' => array_map(static fn (array $e) => [
                'tipo' => $e['tipo'],
                'dados' => json_decode((string) $e['dados_json'], true) ?: [],
                'quando' => $e['created_at'],
            ], $daily->events($id)),
        ]);
    }

    /** @param array<string,string> $params */
    public function messages(Request $request, array $params): Response
    {
        return $this->act($params, function (LeadActions $actions, int $id) use ($request): void {
            $optional = static fn (string $key) => $request->input($key) === null ? null : (string) $request->input($key);
            $actions->saveMessages($id, (string) $request->input('whatsapp', ''), $optional('email_assunto'), $optional('email_corpo'));
        });
    }

    /** @param array<string,string> $params */
    public function openWhatsApp(Request $request, array $params): Response
    {
        return $this->act($params, static fn (LeadActions $a, int $id) => $a->openedWhatsApp($id));
    }

    /** @param array<string,string> $params */
    public function sent(Request $request, array $params): Response
    {
        return $this->act($params, static fn (LeadActions $a, int $id) => $a->markSent($id));
    }

    /** @param array<string,string> $params */
    public function emailGmail(Request $request, array $params): Response
    {
        try {
            $day = (int) $request->input('followup', 0) ?: null;
            $url = $this->container->get(EmailQueue::class)->gmailUrl((int) $params['id'], $day);
        } catch (ValidationException $e) {
            return Response::json(['erro' => $e->getMessage(), 'campos' => $e->errors], 422);
        }

        return Response::json(['url' => $url]);
    }

    /** @param array<string,string> $params */
    public function emailSent(Request $request, array $params): Response
    {
        $day = (int) $request->input('followup', 0) ?: null;

        return $this->act($params, fn (LeadActions $a, int $id) => $this->container->get(EmailQueue::class)->markSent($id, $day));
    }

    /** @param array<string,string> $params */
    public function emailApprove(Request $request, array $params): Response
    {
        $day = (int) $request->input('followup', 0) ?: null;

        return $this->act($params, function (LeadActions $a, int $id) use ($day): void {
            $result = $this->container->get(EmailQueue::class)->approve([$id], 'painel', $day);
            if ($result['recusados'] !== []) {
                throw new ValidationException(['lead' => (string) array_values($result['recusados'])[0]]);
            }
        });
    }

    /** @param array<string,string> $params */
    public function emailCancel(Request $request, array $params): Response
    {
        return $this->act($params, fn (LeadActions $a, int $id) => $this->container->get(EmailQueue::class)->cancel($id));
    }

    /** @param array<string,string> $params */
    public function followUp(Request $request, array $params): Response
    {
        return $this->act($params, fn (LeadActions $a, int $id) => $this->container->get(FollowUps::class)->markDone(
            $id, (int) $request->input('dia', 0), (string) $request->input('canal', 'whatsapp'),
        ));
    }

    /** @param array<string,string> $params */
    public function skipFollowUp(Request $request, array $params): Response
    {
        return $this->act($params, static fn (LeadActions $a, int $id) => $a->skipFollowUp($id, (int) $request->input('dia', 0)));
    }

    /** Várias de uma vez: guardar (sai da fila, volta depois) ou marcar como enviadas. */
    public function queueBatch(Request $request): Response
    {
        $ids = array_slice(array_values(array_unique(array_filter(array_map('intval', (array) $request->input('ids', []))))), 0, 500);
        $action = (string) $request->input('acao', '');
        if ($ids === [] || !in_array($action, ['guardar', 'enviadas'], true)) {
            return Response::json(['erro' => 'Selecione os leads.'], 422);
        }
        $actions = $this->container->get(LeadActions::class);
        $done = 0;
        foreach ($ids as $id) {
            try {
                if ($action === 'guardar') {
                    $done += $actions->park($id) ? 1 : 0;
                } else {
                    $actions->markSent($id);
                    $done++;
                }
            } catch (ValidationException) {
                // sem telefone ou suprimido: continua na fila
            }
        }

        return Response::json(['feitos' => $done, 'estado' => $this->state()]);
    }

    public function queueRestore(Request $request): Response
    {
        $done = $this->container->get(LeadActions::class)->restoreCampaign((int) $request->input('campanha', 0));

        return Response::json(['feitos' => $done, 'estado' => $this->state()]);
    }

    /** @param array<string,string> $params */
    public function close(Request $request, array $params): Response
    {
        return $this->act($params, static fn (LeadActions $a, int $id) => $a->close($id));
    }

    /** @param array<string,string> $params */
    public function discard(Request $request, array $params): Response
    {
        return $this->act($params, static fn (LeadActions $a, int $id) => $a->discard($id));
    }

    /** @param array<string,string> $params */
    public function undo(Request $request, array $params): Response
    {
        return $this->act($params, static fn (LeadActions $a, int $id) => $a->undo($id));
    }

    /** @param array<string,string> $params */
    public function stage(Request $request, array $params): Response
    {
        return $this->act($params, static function (LeadActions $a, int $id) use ($request): void {
            $a->changeStage(
                $id,
                (string) $request->input('etapa', ''),
                (string) $request->input('proxima_acao', ''),
                (string) $request->input('notas', ''),
            );
        });
    }

    /** @param array<string,string> $params */
    public function doNotContact(Request $request, array $params): Response
    {
        return $this->act($params, static fn (LeadActions $a, int $id) => $a->doNotContact($id));
    }

    /** @param array<string,string> $params */
    public function directMessage(Request $request, array $params): Response
    {
        return $this->ai(fn (StrategyWriter $writer, int $id) => ['dm' => $writer->directMessage($id)], (int) $params['id']);
    }

    /** @param array<string,string> $params */
    public function openedDirectMessage(Request $request, array $params): Response
    {
        return $this->act($params, static fn (LeadActions $a, int $id) => $a->openedDirectMessage($id));
    }

    /** @param array<string,string> $params */
    public function rewrite(Request $request, array $params): Response
    {
        $model = $request->input('sonnet') ? 'claude-sonnet-5-5' : null;
        if ($request->input('modo') === 'modelo') {
            return $this->ai(static function (StrategyWriter $writer, int $id): array {
                $writer->rewriteTemplate($id);

                return [];
            }, (int) $params['id']);
        }

        return $this->ai(function (StrategyWriter $writer, int $id) use ($request, $model): array {
            $writer->rewrite($id, (string) $request->input('modo', ''), (string) $request->input('oferta', ''), $model);

            return [];
        }, (int) $params['id']);
    }

    /** @param array<string,string> $params */
    public function restoreVersion(Request $request, array $params): Response
    {
        return $this->ai(function (StrategyWriter $writer, int $id) use ($request): array {
            $writer->restore($id, (int) $request->input('versao', 0));

            return [];
        }, (int) $params['id']);
    }

    /** @param array<string,string> $params */
    public function saveExample(Request $request, array $params): Response
    {
        return $this->ai(function (StrategyWriter $writer, int $id): array {
            $writer->saveAsExample($id);

            return [];
        }, (int) $params['id']);
    }

    /** @param Closure(StrategyWriter, int): array<string,mixed> $action */
    private function ai(Closure $action, int $id): Response
    {
        // A API pode levar alguns segundos: libera a sessão para as outras requisições.
        session_write_close();
        try {
            if ($this->daily()->isSuppressed($id)) {
                throw new ValidationException(['lead' => 'Este lead está na lista de supressão.']);
            }
            $data = $action($this->container->get(StrategyWriter::class), $id);
        } catch (ValidationException $e) {
            return Response::json(['erro' => $e->getMessage(), 'campos' => $e->errors], 422);
        } catch (AiException $e) {
            return Response::json(['erro' => $e->getMessage()], 422);
        }

        return Response::json($data + ['estado' => $this->state()]);
    }

    /**
     * Executa a ação e devolve a fila atualizada.
     *
     * @param array<string,string> $params
     * @param Closure(LeadActions, int): void $action
     */
    private function act(array $params, Closure $action): Response
    {
        try {
            $action($this->container->get(LeadActions::class), (int) $params['id']);
        } catch (ValidationException $e) {
            return Response::json(['erro' => $e->getMessage(), 'campos' => $e->errors], 422);
        }

        return Response::json($this->state());
    }

    /** @return array<string,mixed> */
    private function state(): array
    {
        $today = date('Y-m-d');
        $daily = $this->daily();
        $campaigns = $this->container->get(CampaignRepository::class);
        $cards = $this->container->get(SettingsCards::class);

        $rows = $daily->queue($today);
        $signals = $daily->signalsFor(array_map(static fn (array $r) => (int) $r['id'], $rows));
        $refusals = $daily->claudeRefusals(array_map(static fn (array $r) => (int) $r['id'], $rows));

        $all = $campaigns->all();
        $active = array_values(array_filter($all, static fn (array $c) => $c['status'] === 'ativa'));
        $todays = array_filter($active, static fn (array $c) => in_array(date('N'), explode(',', $c['dias_semana']), true));

        $names = array_column($all, 'nome', 'id');
        $label = static fn (int $id) => $names[$id] ?? 'Colocados à mão';

        return [
            'guardados' => array_map(static fn (array $g) => $g + ['nome' => $label($g['campanha'])], $daily->parked()),
            'campanhas_fila' => array_values(array_map(
                static fn (int $id) => ['id' => $id, 'nome' => $label($id)],
                array_unique(array_map(static fn (array $r) => (int) $r['campaign_id'], $rows)),
            )),
            'nome' => explode(' ', trim((string) $cards->value('perfil', 'nome')))[0],
            'campanhas_hoje' => array_values(array_column($todays, 'nome')),
            'tem_campanha_ativa' => $active !== [],
            'coletando' => $campaigns->running() + $campaigns->pendingLeadJobs() > 0,
            'escrevendo' => $campaigns->pendingMessageJobs(),
            'meta' => (int) $cards->value('perfil', 'meta_diaria'),
            'indicadores' => $daily->stats($today) + [
                'gasto_apify' => $this->container->get(SpendLedger::class)->spentThisMonthUsd(),
                'gasto_ia' => $this->container->get(UsageLedger::class)->spentThisMonthUsd(),
                'dms_hoje' => $daily->directMessagesOpenedToday($today),
            ],
            'email_modo' => $this->container->get(EmailQueue::class)->mode(),
            'followups' => $this->container->get(FollowUps::class)->due($today),
            'leads' => array_map(static fn (array $r) => [
                'campanha' => (int) $r['campaign_id'],
                'escrita_por' => $r['provider'],
                // Só interessa se o texto atual não é do Claude.
                'recusa' => $r['provider'] === 'mcp' ? null : ($refusals[(int) $r['id']] ?? null),
                'id' => (int) $r['id'],
                'nome' => $r['nome'],
                'bairro' => $r['bairro'] ?: $r['cidade'],
                'nota' => $r['nota'] === null ? null : (float) $r['nota'],
                'avaliacoes' => $r['avaliacoes'],
                'total' => (int) $r['total'],
                'faixa' => $r['faixa'] ?: 'C',
                'pendente' => $r['fila_data'] < $today,
                'aberto' => $r['whatsapp_aberto_em'] !== null,
                'numero' => WhatsAppLink::number($r['telefone_celular'], $r['telefone_normalizado']),
                'incerto' => $r['telefone_celular'] === null,
                'email' => $r['email'] !== null,
                'instagram' => $r['instagram'],
                'dm' => (string) $r['dm'],
                'escrevendo' => $r['strategy_id'] === null,
                'oferta' => $r['oferta_estrategia'] ?: $r['oferta'],
                'whatsapp' => (string) $r['whatsapp'],
                'confianca' => $r['confianca'] === null ? null : (float) $r['confianca'],
                'sinais' => array_column(array_slice($signals[(int) $r['id']] ?? [], 0, 3), 'codigo'),
            ], $rows),
        ];
    }

    private static function safeUrl(?string $url): ?string
    {
        return $url !== null && preg_match('#^https?://#i', $url) ? $url : null;
    }

    private function daily(): DailyRepository
    {
        return $this->container->get(DailyRepository::class);
    }
}
