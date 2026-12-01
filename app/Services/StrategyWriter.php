<?php

declare(strict_types=1);

namespace App\Services;

use App\Ai\AiException;
use App\Ai\ClaudeApiProvider;
use App\Ai\ClaudeClient;
use App\Ai\StrategyValidator;
use App\Ai\TemplateProvider;
use App\Repositories\CompanyRepository;
use App\Repositories\DailyRepository;

/** Reúne os dados do lead, chama quem escreve (API ou modelo) e grava cada versão. */
final class StrategyWriter
{
    /** Pedidos dos botões da ficha. */
    private const REWRITES = [
        'angulo' => 'Use outro ângulo de abordagem, com uma ideia central diferente da atual.',
        'curta' => 'Deixe o WhatsApp e o e-mail bem mais curtos, mantendo a pergunta final.',
        'formal' => 'Use um tom mais formal, sem perder a clareza.',
        'oferta' => 'Troque a oferta principal para: ',
    ];

    public const OFFERS = ['Site', 'Landing page', 'Social media e design', 'Motion design', 'Sistemas e automação com IA'];

    public function __construct(
        private readonly DailyRepository $daily,
        private readonly CompanyRepository $companies,
        private readonly SettingsCards $cards,
        private readonly ClaudeClient $client,
        private readonly ClaudeApiProvider $api,
        private readonly TemplateProvider $template,
    ) {
    }

    public function apiAvailable(): bool
    {
        return $this->client->configured();
    }

    /** Primeira versão pelo modelo do playbook, se o lead ainda não tiver mensagem. */
    public function writeTemplate(int $companyId): void
    {
        if ($this->daily->latestStrategy($companyId) !== null) {
            return;
        }
        $lead = $this->lead($companyId);
        if ($lead !== null) {
            $this->save($lead, $this->template->write($lead), 'template');
        }
    }

    /** Nova versão pelo modelo do playbook (grátis), mantendo as anteriores. */
    public function rewriteTemplate(int $companyId): void
    {
        $lead = $this->lead($companyId) ?? throw new ValidationException(['lead' => 'Lead não encontrado.']);
        $this->save($lead, $this->template->write($lead), 'template');
    }

    /**
     * Primeira versão pela API.
     *
     * @throws AiException
     */
    public function writeWithApi(int $companyId, float $timeout): void
    {
        if ($this->daily->latestStrategy($companyId) !== null) {
            return;
        }
        $lead = $this->lead($companyId);
        if ($lead !== null) {
            $strategy = $this->api->write($lead, ['tempo_limite' => $timeout]);
            // Outro caminho (o plano B) pode ter escrito enquanto a API respondia.
            if ($this->daily->latestStrategy($companyId) === null) {
                $this->save($lead, $strategy, 'api');
            }
        }
    }

    /**
     * Botões da ficha: nova versão, sem apagar as anteriores.
     *
     * @throws AiException|ValidationException
     */
    public function rewrite(int $companyId, string $mode, string $offer = '', ?string $model = null): void
    {
        $instruction = self::REWRITES[$mode] ?? throw new ValidationException(['modo' => 'Pedido desconhecido.']);
        if ($mode === 'oferta') {
            if (!in_array($offer, self::OFFERS, true)) {
                throw new ValidationException(['oferta' => 'Escolha uma oferta da lista.']);
            }
            $instruction .= $offer . '.';
        }
        $lead = $this->lead($companyId) ?? throw new ValidationException(['lead' => 'Lead não encontrado.']);
        $previous = $this->daily->latestStrategy($companyId);
        if ($previous !== null) {
            $lead['anterior'] = (json_decode((string) $previous['json_ia'], true) ?: []);
            // O que vale é o texto da tela, que você pode ter editado.
            $lead['anterior'] = array_merge($lead['anterior'], array_intersect_key($previous, array_flip(['whatsapp', 'email_assunto', 'email_corpo', 'oferta_principal'])));
        }

        $strategy = $this->api->write($lead, ['instrucao' => $instruction, 'modelo' => $model, 'tempo_limite' => 40.0]);
        $this->save($lead, $strategy, 'api');
    }

    /** @throws AiException|ValidationException */
    public function directMessage(int $companyId): string
    {
        $lead = $this->lead($companyId) ?? throw new ValidationException(['lead' => 'Lead não encontrado.']);
        if (empty($lead['empresa']['instagram'])) {
            throw new ValidationException(['lead' => 'Este lead não tem Instagram.']);
        }
        $dm = $this->api->directMessage($lead);
        $this->writeTemplate($companyId);
        $strategy = $this->daily->latestStrategy($companyId);
        $this->daily->setDirectMessage((int) $strategy['id'], $dm);

        return $dm;
    }

    /**
     * Rascunho escrito pelo Claude via conector MCP, com a mesma conferência da API.
     *
     * @param array<string,mixed> $data
     * @return float confiança depois da conferência
     * @throws AiException|ValidationException
     */
    public function saveExternal(int $companyId, array $data): float
    {
        $lead = $this->lead($companyId) ?? throw new ValidationException(['id' => 'Lead não encontrado.']);
        if ($this->daily->isSuppressed($companyId)) {
            throw new ValidationException(['id' => 'Este lead está na lista de supressão: não escreva para ele.']);
        }
        $strategy = StrategyValidator::validate($data, $lead);
        $this->save($lead, $strategy, 'mcp');

        return $strategy['confianca'];
    }

    /** @throws ValidationException */
    public function saveDirectMessage(int $companyId, string $text): void
    {
        $lead = $this->lead($companyId) ?? throw new ValidationException(['id' => 'Lead não encontrado.']);
        if (empty($lead['empresa']['instagram'])) {
            throw new ValidationException(['id' => 'Este lead não tem Instagram.']);
        }
        $text = trim($text);
        if ($text === '' || mb_strlen($text) > 400 || preg_match('#https?://|www\.|R\$|US\$#i', $text)) {
            throw new ValidationException(['texto' => 'A DM precisa ter até 400 caracteres, sem link e sem preço.']);
        }
        $this->writeTemplate($companyId);
        $this->daily->setDirectMessage((int) $this->daily->latestStrategy($companyId)['id'], $text);
    }

    /** Volta a uma versão anterior, copiando-a como a mais nova. */
    public function restore(int $companyId, int $version): void
    {
        if (!$this->daily->copyStrategy($companyId, $version)) {
            throw new ValidationException(['versao' => 'Versão não encontrada.']);
        }
    }

    /** Guarda a mensagem atual como exemplo do playbook para as próximas escritas pela IA. */
    public function saveAsExample(int $companyId): void
    {
        $strategy = $this->daily->latestStrategy($companyId)
            ?? throw new ValidationException(['lead' => 'Este lead não tem mensagem.']);
        $playbook = $strategy['playbook_id'] ?? $this->daily->score($companyId)['playbook_id'] ?? null;
        if ($playbook === null) {
            throw new ValidationException(['lead' => 'Este lead não tem playbook, então não há onde guardar o exemplo.']);
        }
        $this->daily->addExample((int) $playbook, (string) $strategy['whatsapp']);
    }

    /** @return array<string,mixed>|null o pacote que quem escreve recebe */
    private function lead(int $companyId): ?array
    {
        $company = $this->companies->find($companyId);
        if ($company === null) {
            return null;
        }
        $score = $this->daily->score($companyId);
        $playbook = array_column($this->companies->activePlaybooks(), null, 'id')[$score['playbook_id'] ?? 0] ?? null;

        return [
            'empresa' => $company,
            'sinais' => $this->daily->signalsFor([$companyId])[$companyId] ?? [],
            'playbook' => $playbook,
            'perfil' => $this->cards->values('perfil'),
            'exemplos' => $playbook === null ? [] : $this->daily->examples((int) $playbook['id']),
        ];
    }

    /**
     * @param array<string,mixed> $lead
     * @param array<string,mixed> $strategy
     */
    private function save(array $lead, array $strategy, string $provider): void
    {
        $id = (int) $lead['empresa']['id'];
        $this->daily->insertStrategy([
            'company_id' => $id,
            'playbook_id' => $lead['playbook']['id'] ?? null,
            'versao' => 1 + (int) ($this->daily->latestStrategy($id)['versao'] ?? 0),
            'json_ia' => json_encode($strategy, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR),
            'oferta_principal' => mb_substr($strategy['oferta_principal'], 0, 60),
            'whatsapp' => $strategy['whatsapp'],
            'email_assunto' => mb_substr($strategy['email_assunto'], 0, 120),
            'email_corpo' => $strategy['email_corpo'],
            'confianca' => $strategy['confianca'],
            'provider' => $provider,
            'modelo' => $strategy['modelo'] ?? null,
        ]);
    }
}
