<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Ai\AnthropicConnectionTest;
use App\Services\Connection\McpStatusTest;
use App\Services\Connection\SmtpConnectionTest;
use App\Services\Mail\MailTransport;
use App\Sources\ApifyConnectionTest;
use App\Sources\MetaConnectionTest;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use RuntimeException;
use Tests\Support\SettingsTestCase;

/** Nenhum teste sai para a rede: as respostas são simuladas. */
final class ConnectionTestsTest extends SettingsTestCase
{
    /** @var array<int, array<string,mixed>> */
    private array $history = [];

    private function http(Response|ConnectException ...$responses): Client
    {
        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::history($this->history));

        return new Client(['handler' => $stack, 'http_errors' => false]);
    }

    private static function json(int $status, array $body): Response
    {
        return new Response($status, [], json_encode($body));
    }

    public function test_sem_chave_nenhuma_chamada_sai(): void
    {
        $result = (new AnthropicConnectionTest($this->http(), $this->cards))->test('a@b.c');

        self::assertFalse($result->ok);
        self::assertCount(0, $this->history);
    }

    public function test_anthropic_envia_modelo_escolhido_e_ignora_bloco_de_pensamento(): void
    {
        $this->cards->save('ia', ['anthropic_key' => 'sk-ant-teste', 'modelo' => 'claude-sonnet-5-5']);
        $http = $this->http(self::json(200, ['stop_reason' => 'end_turn', 'content' => [
            ['type' => 'thinking', 'thinking' => ''],
            ['type' => 'text', 'text' => 'Olá, vi sua clínica.'],
        ]]));

        $result = (new AnthropicConnectionTest($http, $this->cards))->test('a@b.c');

        self::assertTrue($result->ok);
        self::assertStringContainsString('Olá, vi sua clínica.', $result->message);
        $request = $this->history[0]['request'];
        self::assertSame('sk-ant-teste', $request->getHeaderLine('x-api-key'));
        self::assertSame('2023-06-01', $request->getHeaderLine('anthropic-version'));
        $body = json_decode((string) $request->getBody(), true);
        self::assertSame('claude-sonnet-5-5', $body['model']);
        self::assertSame(['effort' => 'low'], $body['output_config']);
    }

    public function test_anthropic_chave_recusada_e_falha_de_rede(): void
    {
        $this->cards->save('ia', ['anthropic_key' => 'sk-ant-errada']);
        $refused = (new AnthropicConnectionTest($this->http(self::json(401, [])), $this->cards))->test('a@b.c');
        self::assertFalse($refused->ok);
        self::assertStringContainsString('Chave recusada', $refused->message);

        $offline = new ConnectException('timeout', new Request('POST', 'https://api.anthropic.com'));
        $down = (new AnthropicConnectionTest($this->http($offline), $this->cards))->test('a@b.c');
        self::assertFalse($down->ok);
        self::assertStringNotContainsString('sk-ant', $down->message);
    }

    public function test_apify_mostra_gasto_e_saldo_ate_o_teto(): void
    {
        $this->cards->save('coleta', ['apify_token' => 'apify_api_x', 'teto_usd' => '4.50']);
        $http = $this->http(self::json(200, ['data' => [
            'current' => ['monthlyUsageUsd' => 2.31], 'limits' => ['maxMonthlyUsageUsd' => 5],
        ]]));

        $result = (new ApifyConnectionTest($http, $this->cards))->test('a@b.c');

        self::assertTrue($result->ok);
        self::assertStringContainsString('US$ 2,31', $result->message);
        self::assertStringContainsString('US$ 2,19', $result->message);
        self::assertSame('Bearer apify_api_x', $this->history[0]['request']->getHeaderLine('Authorization'));
    }

    public function test_apify_token_recusado(): void
    {
        $this->cards->save('coleta', ['apify_token' => 'errado']);
        $result = (new ApifyConnectionTest($this->http(self::json(401, [])), $this->cards))->test('a@b.c');

        self::assertSame('Token recusado pela Apify.', $result->message);
    }

    public function test_meta_token_vai_no_cabecalho_e_nao_na_url(): void
    {
        $this->cards->save('instagram', ['meta_token' => 'EAAB-secreto', 'conta_id' => '17841400', 'perfil_teste' => '@bluebottle']);
        $http = $this->http(self::json(200, ['business_discovery' => ['username' => 'bluebottle', 'followers_count' => 12000, 'media_count' => 30]]));

        $result = (new MetaConnectionTest($http, $this->cards))->test('a@b.c');

        self::assertTrue($result->ok);
        self::assertStringContainsString('12.000 seguidores', $result->message);
        $request = $this->history[0]['request'];
        self::assertStringNotContainsString('EAAB', (string) $request->getUri());
        self::assertStringContainsString('username%28bluebottle%29', (string) $request->getUri());
    }

    public function test_meta_token_vencido(): void
    {
        $this->cards->save('instagram', ['meta_token' => 'velho', 'conta_id' => '1']);
        $result = (new MetaConnectionTest($this->http(self::json(400, ['error' => ['code' => 190]])), $this->cards))->test('a@b.c');

        self::assertStringContainsString('venceu', $result->message);
    }

    public function test_smtp_envia_somente_para_o_usuario_logado(): void
    {
        $this->cards->save('email', ['host' => 'smtp.exemplo.com', 'usuario' => 'u', 'senha' => 's', 'remetente' => 'eu@exemplo.com']);
        $mail = new class implements MailTransport {
            public array $sent = [];

            public function send(array $smtp, string $to, string $subject, string $body): void
            {
                $this->sent[] = [$smtp, $to];
            }
        };

        $result = (new SmtpConnectionTest($mail, $this->cards))->test('dono@exemplo.com');

        self::assertTrue($result->ok);
        self::assertSame('dono@exemplo.com', $mail->sent[0][1]);
        self::assertSame(587, $mail->sent[0][0]['port']);
    }

    public function test_smtp_incompleto_ou_com_erro(): void
    {
        $failing = new class implements MailTransport {
            public function send(array $smtp, string $to, string $subject, string $body): void
            {
                throw new RuntimeException('SMTP Error: Could not authenticate.');
            }
        };
        $test = new SmtpConnectionTest($failing, $this->cards);
        self::assertStringContainsString('Preencha', $test->test('a@b.c')->message);

        $this->cards->save('email', ['host' => 'smtp.exemplo.com', 'usuario' => 'u', 'senha' => 's', 'remetente' => 'eu@exemplo.com']);
        self::assertStringContainsString('Could not authenticate', $test->test('a@b.c')->message);
    }

    public function test_mcp_mostra_ultima_chamada(): void
    {
        $test = new McpStatusTest($this->tokens, $this->audit);
        self::assertStringContainsString('Nenhuma conexão', $test->test('a@b.c')->message);

        $this->tokens->generate();
        // Com conexão pronta, o teste passa mesmo antes da primeira chamada.
        self::assertTrue($test->test('a@b.c')->ok);

        $this->audit->add('mcp', 'salvar_mensagens', [], 'ok');
        self::assertStringContainsString('salvar_mensagens', $test->test('a@b.c')->message);
    }
}
