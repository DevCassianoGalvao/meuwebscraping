<?php

declare(strict_types=1);

namespace App\Ai;

/** Estratégia e mensagens escritas pela API da Anthropic, com a resposta conferida pelo PHP. */
final class ClaudeApiProvider implements AiProvider
{
    private const DM_MAX = 400;

    public function __construct(private readonly ClaudeClient $client)
    {
    }

    public function name(): string
    {
        return 'api';
    }

    public function write(array $lead, array $options = []): array
    {
        $message = "Escreva a estratégia e as mensagens para este lead.\n\n" . PromptBuilder::leadData($lead);
        if (!empty($options['instrucao'])) {
            $previous = array_intersect_key(
                (array) ($lead['anterior'] ?? []),
                array_flip(['whatsapp', 'email_assunto', 'email_corpo', 'oferta_principal', 'angulo']),
            );
            $message .= "\n\nVersão atual:\n" . json_encode($previous, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_INVALID_UTF8_SUBSTITUTE)
                . "\n\nPedido para a nova versão: {$options['instrucao']} As regras continuam valendo.";
        }

        $result = $this->client->json(
            PromptBuilder::system($lead),
            $message,
            PromptBuilder::strategySchema(),
            empty($options['instrucao']) ? 'estrategia' : 'regerar',
            isset($lead['empresa']['id']) ? (int) $lead['empresa']['id'] : null,
            $options['modelo'] ?? null,
            (float) ($options['tempo_limite'] ?? 30.0),
        );

        return StrategyValidator::validate($result['dados'], $lead) + ['modelo' => $result['modelo']];
    }

    /**
     * DM do Instagram, só quando você pede: curta, no tom da rede e sem link no primeiro contato.
     *
     * @param array<string,mixed> $lead
     * @throws AiException
     */
    public function directMessage(array $lead): string
    {
        $result = $this->client->json(
            PromptBuilder::system($lead),
            'Escreva somente uma mensagem direta (DM) do Instagram para este lead, com até ' . self::DM_MAX
                . ' caracteres, leve como uma conversa na rede, sem link, com no máximo um fato e uma única pergunta no final.'
                . "\n\n" . PromptBuilder::leadData($lead),
            PromptBuilder::object(['dm' => ['type' => 'string']]),
            'dm',
            isset($lead['empresa']['id']) ? (int) $lead['empresa']['id'] : null,
            null,
            30.0,
        );

        $dm = trim((string) ($result['dados']['dm'] ?? ''));
        if ($dm === '' || mb_strlen($dm) > self::DM_MAX) {
            throw new AiException('A DM veio vazia ou longa demais. Tente de novo.', true);
        }
        if (preg_match('#https?://|www\.|R\$|US\$#i', $dm)) {
            throw new AiException('A DM veio com link ou preço. Tente de novo.', true);
        }

        return $dm;
    }
}
