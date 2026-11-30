<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Crypto;
use App\Services\Settings;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tests\Support\InMemorySettingsRepository;

final class SettingsTest extends TestCase
{
    private InMemorySettingsRepository $repo;
    private Settings $settings;

    protected function setUp(): void
    {
        $this->repo = new InMemorySettingsRepository();
        $this->settings = new Settings($this->repo, Crypto::fromAppKey(Crypto::generateAppKey()));
    }

    public function test_segredo_fica_cifrado_no_banco(): void
    {
        $this->settings->set('anthropic.api_key', 'sk-ant-api03-abcdef1234', secret: true);

        $stored = $this->repo->rows['anthropic.api_key'];
        self::assertTrue($stored['criptografado']);
        self::assertStringNotContainsString('abcdef1234', (string) $stored['valor']);
        self::assertSame('sk-ant-api03-abcdef1234', $this->settings->get('anthropic.api_key'));
        self::assertTrue($this->settings->isSecret('anthropic.api_key'));
    }

    public function test_valor_comum_fica_em_texto(): void
    {
        $this->settings->set('ia.modelo', 'claude-haiku-5-5');

        self::assertSame(['valor' => 'claude-haiku-5-5', 'criptografado' => false], $this->repo->rows['ia.modelo']);
        self::assertFalse($this->settings->isSecret('ia.modelo'));
    }

    public function test_padrao_quando_nao_existe(): void
    {
        self::assertNull($this->settings->get('nao.existe'));
        self::assertSame('x', $this->settings->get('nao.existe', 'x'));
        self::assertFalse($this->settings->has('nao.existe'));
    }

    public function test_mascara_mostra_so_quatro_ultimos(): void
    {
        $this->settings->set('apify.token', 'apify_api_XYZ9876', secret: true);
        $this->settings->set('curto', 'abc', secret: true);

        self::assertSame('••••9876', $this->settings->masked('apify.token'));
        self::assertSame('••••', $this->settings->masked('curto'));
        self::assertNull($this->settings->masked('nao.existe'));
    }

    public function test_tipos(): void
    {
        $this->settings->set('apify.teto_usd', '4.50');
        $this->settings->set('coleta.lugares_por_dia', '60');
        $this->settings->set('mcp.aprovar_emails', '0');
        $this->settings->setJson('score.pesos', ['sem_site' => 30]);

        self::assertSame(4.5, $this->settings->getFloat('apify.teto_usd'));
        self::assertSame(60, $this->settings->getInt('coleta.lugares_por_dia'));
        self::assertFalse($this->settings->getBool('mcp.aprovar_emails', true));
        self::assertTrue($this->settings->getBool('nao.existe', true));
        self::assertSame(['sem_site' => 30], $this->settings->getJson('score.pesos'));
    }

    public function test_cache_por_execucao_e_invalidado_ao_gravar(): void
    {
        $this->settings->set('a', '1');
        $this->settings->get('a');
        $this->settings->get('a');
        self::assertSame(1, $this->repo->loads);

        $this->settings->set('a', '2');
        self::assertSame('2', $this->settings->get('a'));
        self::assertSame(2, $this->repo->loads);
    }

    public function test_apagar(): void
    {
        $this->settings->set('a', '1');
        $this->settings->delete('a');

        self::assertFalse($this->settings->has('a'));
    }

    public function test_chave_com_nome_invalido_e_recusada(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->settings->set('Chave Inválida', '1');
    }

    public function test_app_key_trocada_gera_erro_claro(): void
    {
        $this->settings->set('smtp.senha', 'segredo', secret: true);
        $other = new Settings($this->repo, Crypto::fromAppKey(Crypto::generateAppKey()));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage("Configuração 'smtp.senha' ilegível");
        $other->get('smtp.senha');
    }
}
