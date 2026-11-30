<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Sources\Web\Robots;
use App\Sources\Web\SafePageFetcher;
use App\Sources\WebsiteContacts;
use App\Support\Link;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\FakeFetcher;

final class WebsiteContactsTest extends TestCase
{
    private static function links(): Link
    {
        $rules = require dirname(__DIR__, 2) . '/config/diagnosis.php';

        return new Link($rules['dominios_sociais'], $rules['dominios_compartilhados']);
    }

    private function contacts(FakeFetcher $fetcher): WebsiteContacts
    {
        return new WebsiteContacts($fetcher, self::links(), static fn (): float => 0.0);
    }

    public function test_home_paginas_internas_e_linktree(): void
    {
        $fetcher = new FakeFetcher([
            'https://clinica.com.br/' => <<<'HTML'
                <html><head><meta name="viewport" content="width=device-width"></head><body>
                <a href="/contato">Fale conosco</a> <a href="/sobre">Quem somos</a> <a href="/blog">Blog</a>
                <a href="https://www.instagram.com/clinica.exemplo/?hl=pt">Insta</a>
                <a href="https://www.instagram.com/p/abc123/">post</a>
                <a href="https://www.facebook.com/sharer/sharer.php?u=x">compartilhar</a>
                <a href="https://linktr.ee/clinica">links</a>
                <img src="logo@2x.png"><script>var s = "erro@sentry.io";</script>
                <footer>&copy; 2018 - 2021 Clínica</footer></body></html>
                HTML,
            'https://clinica.com.br/contato' => '<a href="mailto:Contato@Clinica.com.br?subject=oi">escreva</a> recepcao [at] x, financeiro@clinica.com.br',
            'https://clinica.com.br/sobre' => '<p>Desde 2001</p>',
            'https://linktr.ee/clinica' => '<script id="d">{"url":"https:\/\/wa.me\/5522999990001?text=oi"}</script><a href="https://facebook.com/clinicaexemplo">fb</a>',
        ]);

        $r = $this->contacts($fetcher)->inspect('http://clinica.com.br/');

        self::assertTrue($r['alcancado']);
        self::assertTrue($r['https'], 'o Maps guardou http, mas o site abre em https');
        self::assertTrue($r['viewport']);
        self::assertSame(2021, $r['copyright']);
        self::assertSame(['contato@clinica.com.br', 'financeiro@clinica.com.br'], $r['emails']);
        self::assertSame('clinica.exemplo', $r['instagram']);
        self::assertSame('https://facebook.com/clinicaexemplo', $r['facebook']);
        self::assertSame(['22999990001'], $r['whatsapps']);
        self::assertTrue($r['tem_whatsapp']);
        self::assertCount(4, $r['paginas']);
        self::assertNotContains('https://clinica.com.br/blog', $fetcher->requested);
    }

    public function test_site_antigo_sem_https_sem_viewport_e_sem_whatsapp(): void
    {
        $r = $this->contacts(new FakeFetcher(['http://velho.com.br' => '<html><body>Copyright 2015</body></html>']))
            ->inspect('http://velho.com.br');

        self::assertFalse($r['https']);
        self::assertFalse($r['viewport']);
        self::assertFalse($r['tem_whatsapp']);
        self::assertSame(2015, $r['copyright']);
    }

    public function test_site_fora_do_ar_nao_afirma_nada(): void
    {
        $r = $this->contacts(new FakeFetcher())->inspect('https://fora.com.br');

        self::assertFalse($r['alcancado']);
        self::assertNull($r['https']);
        self::assertNull($r['viewport']);
    }

    public function test_respeita_robots_txt(): void
    {
        $fetcher = new FakeFetcher([
            'https://fechado.com.br/robots.txt' => "User-agent: *\nDisallow: /",
            'https://fechado.com.br' => '<html></html>',
        ]);

        $r = $this->contacts($fetcher)->inspect('https://fechado.com.br');

        self::assertTrue($r['bloqueado_robots']);
        self::assertFalse($r['alcancado']);
        self::assertSame(['https://fechado.com.br/robots.txt'], $fetcher->requested);
    }

    public function test_instagram_nunca_e_acessado(): void
    {
        $fetcher = new FakeFetcher();
        $r = $this->contacts($fetcher)->inspect('https://www.instagram.com/loja.exemplo/');

        self::assertSame([], $fetcher->requested);
        self::assertSame('rede_social', $r['tipo']);
        self::assertSame('loja.exemplo', $r['instagram']);
    }

    public function test_link_do_whatsapp_como_site(): void
    {
        $r = $this->contacts(new FakeFetcher())->inspect('https://wa.me/5522988887777');

        self::assertSame(['22988887777'], $r['whatsapps']);
    }

    public function test_robots_regra_mais_especifica_vence(): void
    {
        $robots = Robots::parse("User-agent: *\nDisallow: /p\nAllow: /publico\nDisallow: /*.pdf$\n\nUser-agent: OutroBot\nDisallow: /");

        self::assertFalse($robots->allows('https://x.com/privado'));
        self::assertTrue($robots->allows('https://x.com/publico/a'));
        self::assertFalse($robots->allows('https://x.com/a.pdf'));
        self::assertTrue($robots->allows('https://x.com/'));
    }

    #[DataProvider('enderecosProibidos')]
    public function test_nao_acessa_rede_interna(string $url, array $ips): void
    {
        $history = [];
        $stack = HandlerStack::create(new MockHandler([new Response(200, [], 'segredo')]));
        $stack->push(Middleware::history($history));
        $fetcher = new SafePageFetcher(new Client(['handler' => $stack]), static fn () => $ips);

        self::assertNull($fetcher->get($url, 5));
        self::assertCount(0, $history);
    }

    public static function enderecosProibidos(): array
    {
        return [
            'loopback' => ['http://interno.exemplo.com', ['127.0.0.1']],
            'metadados da nuvem' => ['http://meta.exemplo.com', ['169.254.169.254']],
            'rede privada' => ['https://lan.exemplo.com', ['10.0.0.5']],
            'CGNAT' => ['https://cg.exemplo.com', ['100.64.1.1']],
            'um IP público e um privado' => ['https://misto.exemplo.com', ['93.184.216.34', '192.168.0.1']],
            'IPv6 local' => ['https://v6.exemplo.com', ['::1']],
            'IP na URL' => ['http://127.0.0.1/', ['127.0.0.1']],
            'localhost' => ['http://localhost/', ['127.0.0.1']],
            'porta incomum' => ['http://exemplo.com:3306/', ['93.184.216.34']],
            'outro esquema' => ['file:///etc/passwd', ['93.184.216.34']],
            'credenciais' => ['http://a:b@exemplo.com/', ['93.184.216.34']],
        ];
    }

    public function test_redirecionamento_para_rede_interna_e_barrado(): void
    {
        $history = [];
        $stack = HandlerStack::create(new MockHandler([new Response(302, ['Location' => 'http://interno.exemplo.com/'])]));
        $stack->push(Middleware::history($history));
        $fetcher = new SafePageFetcher(
            new Client(['handler' => $stack]),
            static fn (string $host) => $host === 'interno.exemplo.com' ? ['10.0.0.1'] : ['93.184.216.34'],
        );

        self::assertNull($fetcher->get('https://publico.exemplo.com/', 5));
        self::assertCount(1, $history);
    }

    public function test_ip_conferido_e_fixado_na_conexao_e_resposta_vira_utf8(): void
    {
        $history = [];
        $stack = HandlerStack::create(new MockHandler([new Response(200, [], "Aten\xE7\xE3o")]));
        $stack->push(Middleware::history($history));
        $fetcher = new SafePageFetcher(new Client(['handler' => $stack]), static fn () => ['93.184.216.34']);

        $page = $fetcher->get('https://publico.exemplo.com/a', 5);

        self::assertSame('Atenção', $page->body);
        self::assertSame(['publico.exemplo.com:443:93.184.216.34'], $history[0]['options']['curl'][CURLOPT_RESOLVE]);
    }
}
