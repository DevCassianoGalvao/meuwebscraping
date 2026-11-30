<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Crypto;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class CryptoTest extends TestCase
{
    public function test_cifra_e_decifra(): void
    {
        $crypto = Crypto::fromAppKey(Crypto::generateAppKey());

        $cipher = $crypto->encrypt('sk-ant-segredo-123');

        self::assertNotSame('sk-ant-segredo-123', $cipher);
        self::assertStringNotContainsString('segredo', $cipher);
        self::assertSame('sk-ant-segredo-123', $crypto->decrypt($cipher));
    }

    public function test_nonce_aleatorio_gera_cifras_diferentes(): void
    {
        $crypto = Crypto::fromAppKey(Crypto::generateAppKey());

        self::assertNotSame($crypto->encrypt('mesmo texto'), $crypto->encrypt('mesmo texto'));
    }

    public function test_texto_vazio_e_unicode(): void
    {
        $crypto = Crypto::fromAppKey(Crypto::generateAppKey());

        self::assertSame('', $crypto->decrypt($crypto->encrypt('')));
        self::assertSame('ação • 🚀', $crypto->decrypt($crypto->encrypt('ação • 🚀')));
    }

    public function test_outra_chave_nao_decifra(): void
    {
        $cipher = Crypto::fromAppKey(Crypto::generateAppKey())->encrypt('segredo');

        $this->expectException(RuntimeException::class);
        Crypto::fromAppKey(Crypto::generateAppKey())->decrypt($cipher);
    }

    public function test_valor_adulterado_nao_decifra(): void
    {
        $crypto = Crypto::fromAppKey(Crypto::generateAppKey());
        $raw = base64_decode($crypto->encrypt('segredo'), true);
        $raw[strlen($raw) - 1] = chr(ord($raw[strlen($raw) - 1]) ^ 1);

        $this->expectException(RuntimeException::class);
        $crypto->decrypt(base64_encode($raw));
    }

    public function test_valor_corrompido_nao_decifra(): void
    {
        $this->expectException(RuntimeException::class);
        Crypto::fromAppKey(Crypto::generateAppKey())->decrypt('isso-nao-e-base64!');
    }

    public function test_app_key_tem_formato_base64_de_32_bytes(): void
    {
        $key = Crypto::generateAppKey();

        self::assertStringStartsWith('base64:', $key);
        self::assertSame(32, strlen((string) base64_decode(substr($key, 7), true)));
    }

    public function test_app_key_sem_prefixo_e_recusada(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Crypto::fromAppKey(base64_encode(random_bytes(32)));
    }

    public function test_app_key_com_tamanho_errado_e_recusada(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Crypto::fromAppKey('base64:' . base64_encode(random_bytes(16)));
    }
}
