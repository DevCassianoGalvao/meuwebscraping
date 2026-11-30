<?php

declare(strict_types=1);

namespace App\Ai;

use App\Services\Connection\ConnectionTest;
use App\Services\Connection\TestResult;
use App\Services\SettingsCards;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\TransferException;

/** Pede uma frase de exemplo à Messages API com o modelo escolhido. */
final class AnthropicConnectionTest implements ConnectionTest
{
    private const URL = 'https://api.anthropic.com/v1/messages';

    public function __construct(
        private readonly ClientInterface $http,
        private readonly SettingsCards $cards,
    ) {
    }

    public function test(string $userEmail): TestResult
    {
        $key = (string) $this->cards->value('ia', 'anthropic_key');
        if ($key === '') {
            return TestResult::fail('Cole a chave da API antes de testar.');
        }
        $model = (string) $this->cards->value('ia', 'modelo');

        try {
            $response = $this->http->request('POST', self::URL, [
                'headers' => ['x-api-key' => $key, 'anthropic-version' => '2023-06-01'],
                'json' => [
                    'model' => $model,
                    // Os modelos 5.5 pensam por padrão e o pensamento conta em max_tokens.
                    'max_tokens' => 1024,
                    'output_config' => ['effort' => 'low'],
                    'messages' => [[
                        'role' => 'user',
                        'content' => 'Escreva em português uma única frase curta de abordagem para uma clínica que não tem site. Responda só com a frase.',
                    ]],
                ],
            ]);
        } catch (TransferException $e) {
            return TestResult::fail('Não consegui falar com a API da Anthropic. Verifique a conexão do servidor.');
        }

        $status = $response->getStatusCode();
        $body = json_decode((string) $response->getBody(), true);

        if ($status !== 200) {
            $detail = mb_substr((string) ($body['error']['message'] ?? ''), 0, 200);

            return TestResult::fail(match ($status) {
                401 => 'Chave recusada: confira se copiou a chave inteira.',
                403 => 'Essa chave não tem permissão para usar a API.',
                429 => 'Limite de uso atingido. Tente de novo em instantes.',
                500, 529 => 'A API da Anthropic está instável. Tente de novo em instantes.',
                default => "A API respondeu {$status}. {$detail}",
            });
        }
        if (($body['stop_reason'] ?? '') === 'refusal') {
            return TestResult::fail('A chave funciona, mas o modelo recusou o pedido de teste.');
        }

        $text = '';
        foreach ($body['content'] ?? [] as $block) {
            if (($block['type'] ?? '') === 'text') {
                $text .= $block['text'];
            }
        }
        $text = trim($text);

        return $text === ''
            ? TestResult::fail('A chave funciona, mas a resposta veio sem texto. Tente de novo.')
            : TestResult::ok("Frase de exemplo: “{$text}”");
    }
}
