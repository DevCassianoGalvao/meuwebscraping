<?php

declare(strict_types=1);

namespace App\Services;

use InvalidArgumentException;
use RuntimeException;

/**
 * Criptografia simétrica com libsodium (XSalsa20-Poly1305).
 * Formato gravado: base64(nonce de 24 bytes || texto cifrado com MAC).
 */
final class Crypto
{
    private const PREFIX = 'base64:';

    public function __construct(#[\SensitiveParameter] private readonly string $key)
    {
        if (strlen($key) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES) {
            throw new InvalidArgumentException('A chave precisa ter 32 bytes.');
        }
    }

    public static function fromAppKey(#[\SensitiveParameter] string $appKey): self
    {
        if (!str_starts_with($appKey, self::PREFIX)) {
            throw new InvalidArgumentException('APP_KEY inválida: esperado o formato base64:... (gere com bin/gerar-app-key.php).');
        }
        $raw = base64_decode(substr($appKey, strlen(self::PREFIX)), true);
        if ($raw === false || strlen($raw) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES) {
            throw new InvalidArgumentException('APP_KEY inválida: precisa ter 32 bytes em base64.');
        }

        return new self($raw);
    }

    public static function generateAppKey(): string
    {
        return self::PREFIX . base64_encode(sodium_crypto_secretbox_keygen());
    }

    public function encrypt(#[\SensitiveParameter] string $plain): string
    {
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);

        return base64_encode($nonce . sodium_crypto_secretbox($plain, $nonce, $this->key));
    }

    public function decrypt(string $payload): string
    {
        $raw = base64_decode($payload, true);
        $min = SODIUM_CRYPTO_SECRETBOX_NONCEBYTES + SODIUM_CRYPTO_SECRETBOX_MACBYTES;
        if ($raw === false || strlen($raw) < $min) {
            throw new RuntimeException('Valor cifrado corrompido.');
        }

        $nonce = substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $cipher = substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $plain = sodium_crypto_secretbox_open($cipher, $nonce, $this->key);
        if ($plain === false) {
            throw new RuntimeException('Não foi possível decifrar: a APP_KEY mudou ou o valor foi alterado.');
        }

        return $plain;
    }
}
