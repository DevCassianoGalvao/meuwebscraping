<?php

declare(strict_types=1);

namespace App\Ai;

use App\Services\SettingsCards;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\TransferException;

/** Messages API com saída em JSON: respeita o limite mensal e registra o custo de cada chamada. */
final class ClaudeClient
{
    private const URL = 'https://api.anthropic.com/v1/messages';
    private const MAX_TOKENS = 4000;

    /** @param array<string,mixed> $models config/models.php */
    public function __construct(
        private readonly ClientInterface $http,
        private readonly SettingsCards $cards,
        private readonly UsageLedger $ledger,
        private readonly array $models,
    ) {
    }

    public function configured(): bool
    {
        return (string) $this->cards->value('ia', 'anthropic_key') !== '';
    }

    /** O modelo pedido, se estiver na lista; senão o escolhido em Configurações. */
    public function model(?string $requested = null): string
    {
        foreach ([$requested, $this->cards->value('ia', 'modelo')] as $candidate) {
            if ($candidate !== null && isset($this->models['modelos'][$candidate])) {
                return $candidate;
            }
        }

        return $this->models['padrao'];
    }

    /**
     * @param list<array<string,mixed>> $system
     * @param array<string,mixed> $schema
     * @return array{dados:array<mixed>, modelo:string}
     * @throws AiException
     */
    public function json(
        array $system,
        string $message,
        array $schema,
        string $use,
        ?int $companyId = null,
        ?string $model = null,
        float $timeout = 30.0,
    ): array {
        $key = (string) $this->cards->value('ia', 'anthropic_key');
        if ($key === '') {
            throw new AiException('Cole a chave da API da Anthropic em Configurações.');
        }
        $model = $this->model($model);
        $info = $this->models['modelos'][$model];

        $limit = (float) $this->cards->value('ia', 'limite_usd');
        // Estimativa folgada de uma chamada: 4 mil tokens de entrada e 2 mil de saída.
        $estimate = (4000 * $info['entrada_usd_mtok'] + 2000 * $info['saida_usd_mtok']) / 1_000_000;
        if ($this->ledger->spentThisMonthUsd() + $estimate > $limit) {
            throw new AiException('O limite mensal da API definido em Configurações foi atingido.');
        }

        $headers = ['x-api-key' => $key, 'anthropic-version' => '2023-06-01'];
        $body = [
            'model' => $model,
            'max_tokens' => self::MAX_TOKENS,
            'system' => $system,
            'messages' => [['role' => 'user', 'content' => $message]],
            // Os modelos 5.5 pensam por padrão; esforço baixo basta para textos curtos.
            'output_config' => ['effort' => 'low', 'format' => ['type' => 'json_schema', 'schema' => $schema]],
        ];
        if ($info['reserva_em_recusa']) {
            // Se o modelo recusar, a própria API tenta um modelo reserva.
            $headers['anthropic-beta'] = 'server-side-fallback-2026-07-01';
            $body['fallbacks'] = 'default';
        }

        try {
            $response = $this->http->request('POST', self::URL, [
                'headers' => $headers, 'json' => $body, 'timeout' => $timeout, 'connect_timeout' => 5, 'http_errors' => false,
            ]);
        } catch (TransferException) {
            throw new AiException('A API da Anthropic não respondeu a tempo.', true);
        }

        $status = $response->getStatusCode();
        $result = json_decode((string) $response->getBody(), true);
        if ($status !== 200 || !is_array($result)) {
            $detail = mb_substr((string) ($result['error']['message'] ?? ''), 0, 200);
            throw new AiException(
                match ($status) {
                    401 => 'Chave da API recusada.',
                    429 => 'Limite de uso da API atingido; tente em instantes.',
                    default => "A API respondeu {$status}. {$detail}",
                },
                $status === 429 || $status >= 500 || $status === 200,
            );
        }

        // O custo é registrado antes de qualquer conferência: a chamada já foi cobrada.
        $this->record($result, $model, $use, $companyId);

        if (($result['stop_reason'] ?? '') === 'refusal') {
            throw new AiException('O modelo recusou o pedido.');
        }
        if (($result['stop_reason'] ?? '') === 'max_tokens') {
            throw new AiException('A resposta veio cortada.', true);
        }
        $text = '';
        foreach ($result['content'] ?? [] as $block) {
            if (($block['type'] ?? '') === 'text') {
                $text .= $block['text'];
            }
        }
        $data = json_decode($text, true);
        if (!is_array($data)) {
            throw new AiException('A resposta não veio no formato esperado.', true);
        }

        return ['dados' => $data, 'modelo' => (string) ($result['model'] ?? $model)];
    }

    /** @param array<mixed> $result */
    private function record(array $result, string $model, string $use, ?int $companyId): void
    {
        $usage = $result['usage'] ?? [];
        $tokens = [
            'entrada' => (int) ($usage['input_tokens'] ?? 0),
            'saida' => (int) ($usage['output_tokens'] ?? 0),
            'cache_escrita' => (int) ($usage['cache_creation_input_tokens'] ?? 0),
            'cache_leitura' => (int) ($usage['cache_read_input_tokens'] ?? 0),
        ];
        // Com reserva em recusa, quem respondeu pode ser outro modelo.
        $served = (string) ($result['model'] ?? $model);
        $price = $this->models['modelos'][$served] ?? $this->models['modelos'][$model];
        $cost = (
            $tokens['entrada'] * $price['entrada_usd_mtok']
            + $tokens['saida'] * $price['saida_usd_mtok']
            + $tokens['cache_escrita'] * $price['entrada_usd_mtok'] * 1.25
            + $tokens['cache_leitura'] * $price['cache_leitura_usd_mtok']
        ) / 1_000_000;

        $this->ledger->record($companyId, $use, $served, $tokens, round($cost, 6));
    }
}
