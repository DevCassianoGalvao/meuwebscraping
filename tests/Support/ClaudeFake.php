<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Ai\PromptBuilder;
use App\Ai\UsageLedger;
use GuzzleHttp\Psr7\Response;

/** Respostas de mentira da Messages API e um registro de gasto em memória. */
final class ClaudeFake implements UsageLedger
{
    public float $spent = 0.0;

    /** @var list<array<string,mixed>> */
    public array $records = [];

    /** @param array<string,mixed> $override */
    public static function strategy(array $override = []): array
    {
        return $override + [
            'oferta_principal' => 'Site com agendamento',
            'resumo_para_voce' => 'Boa reputação e sem site.',
            'angulo' => 'Transformar a nota em consulta marcada.',
            'whatsapp' => 'Oi! Sou o Cassiano Galvão. Vi a nota 4,8 com 230 avaliações. Posso te mandar 2 exemplos de sites?',
            'email_assunto' => 'Um site para a clínica',
            'email_corpo' => "Oi! Sou o Cassiano Galvão. Posso te mandar 2 exemplos?\n\n" . PromptBuilder::OPT_OUT,
            'followups' => [['dia' => 7, 'canal' => 'email', 'texto' => 'Segue exemplo.'], ['dia' => 3, 'canal' => 'whatsapp', 'texto' => 'Posso mandar?']],
            'objecoes_provaveis' => ['Já tenho Instagram.'],
            'fatos_citados' => ['nota 4,8 com 230 avaliações'],
            'confianca' => 0.85,
        ];
    }

    /** @param array<string,mixed> $data */
    public static function reply(array $data, string $stop = 'end_turn', string $model = 'claude-haiku-5-5'): Response
    {
        return new Response(200, [], json_encode([
            'model' => $model,
            'stop_reason' => $stop,
            'content' => [['type' => 'thinking', 'thinking' => ''], ['type' => 'text', 'text' => json_encode($data)]],
            'usage' => ['input_tokens' => 1000, 'output_tokens' => 500, 'cache_creation_input_tokens' => 0, 'cache_read_input_tokens' => 2000],
        ]));
    }

    public function spentThisMonthUsd(): float
    {
        return $this->spent;
    }

    public function record(?int $companyId, string $use, string $model, array $tokens, float $costUsd): void
    {
        $this->records[] = ['empresa' => $companyId, 'uso' => $use, 'modelo' => $model, 'tokens' => $tokens, 'custo' => $costUsd];
    }
}
