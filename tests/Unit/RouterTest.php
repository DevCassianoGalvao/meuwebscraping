<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Router;
use PHPUnit\Framework\TestCase;

final class RouterTest extends TestCase
{
    private Router $router;

    protected function setUp(): void
    {
        $this->router = new Router();
        $this->router->get('/', ['Home', 'index']);
        $this->router->get('/leads/{id}', ['Leads', 'show'], ['middleware' => ['auth']]);
        $this->router->post('/login', ['Auth', 'login']);
        $this->router->get('/login', ['Auth', 'form']);
    }

    public function test_rota_raiz(): void
    {
        $m = $this->router->match('GET', '/');

        self::assertSame(200, $m['status']);
        self::assertSame(['Home', 'index'], $m['handler']);
    }

    public function test_parametros_e_opcoes(): void
    {
        $m = $this->router->match('GET', '/leads/42');

        self::assertSame(200, $m['status']);
        self::assertSame(['id' => '42'], $m['params']);
        self::assertSame(['middleware' => ['auth']], $m['options']);
    }

    public function test_barra_no_final_e_ignorada(): void
    {
        self::assertSame(200, $this->router->match('GET', '/leads/7/')['status']);
    }

    public function test_metodo_certo_na_mesma_url(): void
    {
        self::assertSame(['Auth', 'login'], $this->router->match('POST', '/login')['handler']);
        self::assertSame(['Auth', 'form'], $this->router->match('GET', '/login')['handler']);
    }

    public function test_head_usa_rota_get(): void
    {
        self::assertSame(['Home', 'index'], $this->router->match('HEAD', '/')['handler']);
    }

    public function test_404(): void
    {
        self::assertSame(['status' => 404], $this->router->match('GET', '/nao-existe'));
        self::assertSame(404, $this->router->match('GET', '/leads/1/extra')['status']);
    }

    public function test_405_informa_metodos_permitidos(): void
    {
        self::assertSame(['status' => 405, 'allowed' => ['GET']], $this->router->match('POST', '/leads/1'));
    }

    #[\PHPUnit\Framework\Attributes\TestWith(['/login', '/index.php', '', '/login'])]
    #[\PHPUnit\Framework\Attributes\TestWith(['/scrap/login', '/scrap/index.php', '/scrap', '/login'])]
    #[\PHPUnit\Framework\Attributes\TestWith(['/scrap', '/scrap/index.php', '/scrap', '/'])]
    #[\PHPUnit\Framework\Attributes\TestWith(['/scrap/leads/4', '/scrap/public/index.php', '/scrap', '/leads/4'])]
    #[\PHPUnit\Framework\Attributes\TestWith(['/scrap/public/login', '/scrap/public/index.php', '/scrap/public', '/login'])]
    #[\PHPUnit\Framework\Attributes\TestWith(['/login', '/public/index.php', '', '/login'])]
    #[\PHPUnit\Framework\Attributes\TestWith(['/scrapbook', '/scrap/index.php', '', '/scrapbook'])]
    public function test_instalacao_em_subpasta(string $uri, string $script, string $base, string $path): void
    {
        self::assertSame([$base, $path], \App\Core\Request::splitBase($uri, $script));
    }

    public function test_pontos_na_url_nao_viram_curinga(): void
    {
        $this->router->get('/arquivo.csv', ['Export', 'csv']);

        self::assertSame(200, $this->router->match('GET', '/arquivo.csv')['status']);
        self::assertSame(404, $this->router->match('GET', '/arquivoXcsv')['status']);
    }
}
