<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Ai\AiException;
use App\Ai\ClaudeApiProvider;
use App\Ai\ClaudeClient;
use App\Ai\PromptBuilder;
use App\Ai\StrategyValidator;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ClaudeFake;
use Tests\Support\SettingsTestCase;

final class ClaudeApiProviderTest extends SettingsTestCase
{
    /** @var array<int, array<string,mixed>> */
    private array $history = [];

    private ClaudeFake $ledger;

    protected function setUp(): void
    {
        parent::setUp();
        $this->ledger = new ClaudeFake();
        $this->cards->save('ia', ['anthropic_key' => 'sk-ant-teste']);
    }

    private function provider(Response|ConnectException ...$responses): ClaudeApiProvider
    {
        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::history($this->history));

        return new ClaudeApiProvider(new ClaudeClient(
            new Client(['handler' => $stack]),
            $this->cards,
            $this->ledger,
            require dirname(__DIR__, 2) . '/config/models.php',
        ));
    }

    private static function lead(array $company = []): array
    {
        return [
            'empresa' => $company + ['id' => 7, 'nome' => 'Clínica Sorriso', 'segmento' => 'Dentista', 'nota' => '4.8', 'avaliacoes' => 230,
                'website' => null, 'instagram' => 'sorriso', 'email' => 'segredo@x.com', 'telefone_celular' => '22999990001'],
            'sinais' => [
                ['codigo' => 'sem_site', 'pontos' => 30, 'evidencia' => 'Perfil no Google Maps sem site cadastrado'],
                ['codigo' => 'reputacao_baixa', 'pontos' => 10, 'evidencia' => 'Só 9 avaliações'],
            ],
            'playbook' => ['nome' => 'Saúde', 'oferta_principal' => 'Site com agendamento', 'dores_json' => '["Agenda no WhatsApp"]'],
            'perfil' => ['nome' => 'Cassiano Galvão', 'assinatura' => "Cassiano Galvão\ncassianogalvao.com.br", 'tom' => 'Direto', 'portfolio' => ''],
            'exemplos' => [['canal' => 'whatsapp', 'assunto' => null, 'texto' => 'EXEMPLO APROVADO']],
        ];
    }

    private function body(int $i = 0): array
    {
        return json_decode((string) $this->history[$i]['request']->getBody(), true);
    }

    public function test_pedido_com_cache_saida_estruturada_e_sem_dados_de_contato(): void
    {
        $result = $this->provider(ClaudeFake::reply(ClaudeFake::strategy()))->write(self::lead());

        $body = $this->body();
        self::assertSame('claude-haiku-5-5', $body['model']);
        self::assertSame('low', $body['output_config']['effort']);
        self::assertSame('json_schema', $body['output_config']['format']['type']);
        self::assertFalse($body['output_config']['format']['schema']['additionalProperties']);
        self::assertSame([['type' => 'ephemeral'], ['type' => 'ephemeral']], array_column($body['system'], 'cache_control'));
        self::assertStringContainsString('EXEMPLO APROVADO', $body['system'][1]['text']);
        self::assertStringNotContainsString('Clínica Sorriso', json_encode($body['system'], JSON_UNESCAPED_UNICODE), 'a parte em cache não muda por lead');
        $message = $body['messages'][0]['content'];
        self::assertStringContainsString('nota 4,8 com 230 avaliações', $message);
        self::assertStringNotContainsString('Só 9 avaliações', $message, 'fraqueza de reputação não vai como fato');
        self::assertStringNotContainsString('segredo@x.com', $message);
        self::assertStringNotContainsString('22999990001', $message);
        self::assertArrayNotHasKey('fallbacks', $body);

        self::assertSame(0.85, $result['confianca']);
        self::assertSame([3, 7], array_column($result['followups'], 'dia'));
        self::assertSame('claude-haiku-5-5', $result['modelo']);
    }

    public function test_custo_registrado_com_cache(): void
    {
        $this->provider(ClaudeFake::reply(ClaudeFake::strategy()))->write(self::lead());

        // 1000 x 0,10 + 500 x 0,50 + 2000 x 0,01 por milhão
        self::assertEqualsWithDelta(0.00037, $this->ledger->records[0]['custo'], 0.0000001);
        self::assertSame(['estrategia', 7], [$this->ledger->records[0]['uso'], $this->ledger->records[0]['empresa']]);
    }

    public function test_regerar_com_sonnet_pede_reserva_em_recusa(): void
    {
        $this->provider(ClaudeFake::reply(ClaudeFake::strategy(), model: 'claude-sonnet-5-5'))->write(
            self::lead() + ['anterior' => ['whatsapp' => 'TEXTO ANTERIOR']],
            ['instrucao' => 'Encurte.', 'modelo' => 'claude-sonnet-5-5'],
        );

        self::assertSame('default', $this->body()['fallbacks']);
        self::assertSame('server-side-fallback-2026-07-01', $this->history[0]['request']->getHeaderLine('anthropic-beta'));
        self::assertStringContainsString('TEXTO ANTERIOR', $this->body()['messages'][0]['content']);
        self::assertStringContainsString('Encurte.', $this->body()['messages'][0]['content']);
        self::assertSame('regerar', $this->ledger->records[0]['uso']);
    }

    public function test_limite_mensal_impede_a_chamada(): void
    {
        $this->ledger->spent = 4.9999;
        try {
            $this->provider()->write(self::lead());
            self::fail('Deveria bloquear');
        } catch (AiException $e) {
            self::assertFalse($e->retryable);
            self::assertStringContainsString('limite mensal', $e->getMessage());
        }
        self::assertCount(0, $this->history);
    }

    #[DataProvider('falhas')]
    public function test_falhas(Response|ConnectException $response, bool $retryable, int $recorded): void
    {
        try {
            $this->provider($response)->write(self::lead());
            self::fail('Deveria falhar');
        } catch (AiException $e) {
            self::assertSame($retryable, $e->retryable, $e->getMessage());
        }
        self::assertCount($recorded, $this->ledger->records, 'chamada cobrada é registrada mesmo quando recusada');
    }

    public static function falhas(): array
    {
        return [
            'chave recusada' => [new Response(401, [], '{}'), false, 0],
            'limite de uso' => [new Response(429, [], '{}'), true, 0],
            'sobrecarga' => [new Response(529, [], '{}'), true, 0],
            'sem rede' => [new ConnectException('x', new Request('POST', 'x')), true, 0],
            'recusa' => [ClaudeFake::reply([], 'refusal'), false, 1],
            'cortada' => [ClaudeFake::reply([], 'max_tokens'), true, 1],
            'fato inventado' => [ClaudeFake::reply(ClaudeFake::strategy(['fatos_citados' => ['10 anos de mercado']])), true, 1],
        ];
    }

    #[DataProvider('respostasRecusadas')]
    public function test_validacao_recusa(array $change): void
    {
        $this->expectException(AiException::class);
        StrategyValidator::validate(ClaudeFake::strategy($change), self::lead());
    }

    public static function respostasRecusadas(): array
    {
        return [
            'sem whatsapp' => [['whatsapp' => ' ']],
            'whatsapp longo' => [['whatsapp' => str_repeat('a', 601)]],
            'assunto longo' => [['email_assunto' => str_repeat('a', 61)]],
            'e-mail longo' => [['email_corpo' => str_repeat('palavra ', 200)]],
            'preço' => [['whatsapp' => 'Faço por R$ 500. Quer?']],
            'três fatos' => [['fatos_citados' => ['a', 'b', 'c']]],
        ];
    }

    public function test_completa_saida_e_assinatura_no_email(): void
    {
        $r = StrategyValidator::validate(ClaudeFake::strategy(['email_corpo' => 'Oi! Posso mandar exemplos?']), self::lead());

        self::assertStringContainsString("cassianogalvao.com.br\n\n" . PromptBuilder::OPT_OUT, $r['email_corpo']);
    }

    #[DataProvider('suspeitas')]
    public function test_suspeita_baixa_a_confianca(string $whatsapp): void
    {
        self::assertSame(0.5, StrategyValidator::validate(ClaudeFake::strategy(['whatsapp' => $whatsapp]), self::lead())['confianca']);
    }

    public static function suspeitas(): array
    {
        return [
            'número inventado' => ['Vocês atendem há 15 anos. Posso mandar exemplos?'],
            'duas perguntas' => ['Posso ligar? Posso mandar exemplos?'],
            'link' => ['Veja www.exemplo.com. Posso mandar mais?'],
            'cidade que o perfil não informa' => ['Olá, tudo bem? Sou designer aqui em Teresópolis. Posso mostrar meu portfólio?'],
        ];
    }

    public function test_cidade_de_quem_escreve_so_quando_e_a_mesma_do_perfil_e_do_lead(): void
    {
        $text = 'Olá, tudo bem? Sou designer aqui em Nova Friburgo. Posso mostrar meu portfólio?';
        $lead = self::lead(['cidade' => 'Nova Friburgo']);
        $lead['perfil']['cidade'] = 'Nova Friburgo';
        self::assertSame(0.9, StrategyValidator::validate(ClaudeFake::strategy(['whatsapp' => $text, 'confianca' => 0.9]), $lead)['confianca']);

        $other = self::lead(['cidade' => 'Teresópolis']);
        $other['perfil']['cidade'] = 'Nova Friburgo';
        self::assertSame(0.5, StrategyValidator::validate(ClaudeFake::strategy(['whatsapp' => $text, 'confianca' => 0.9]), $other)['confianca']);
    }

    public function test_dm_curta_sem_link(): void
    {
        $ok = $this->provider(ClaudeFake::reply(['dm' => 'Oi! Vi o perfil de vocês. Posso mandar 2 exemplos?']))->directMessage(self::lead());
        self::assertStringContainsString('2 exemplos', $ok);
        self::assertSame('dm', $this->ledger->records[0]['uso']);

        $this->expectException(AiException::class);
        $this->provider(ClaudeFake::reply(['dm' => 'Veja https://x.com']))->directMessage(self::lead());
    }
}
