<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\SettingsRepository;
use InvalidArgumentException;
use RuntimeException;

/**
 * Configurações do sistema guardadas na tabela settings.
 * Segredos (chaves de API, senhas) são cifrados com a APP_KEY; o resto fica em texto.
 * O cache vale só dentro da requisição/execução, então o próximo job já vê o valor novo.
 */
final class Settings
{
    /** @var array<string, array{valor: ?string, criptografado: bool}>|null */
    private ?array $cache = null;

    public function __construct(
        private readonly SettingsRepository $repository,
        private readonly Crypto $crypto,
    ) {
    }

    public function get(string $key, ?string $default = null): ?string
    {
        $row = $this->rows()[$key] ?? null;
        if ($row === null || $row['valor'] === null) {
            return $default;
        }
        if (!$row['criptografado']) {
            return $row['valor'];
        }

        try {
            return $this->crypto->decrypt($row['valor']);
        } catch (RuntimeException $e) {
            throw new RuntimeException("Configuração '{$key}' ilegível: {$e->getMessage()}", 0, $e);
        }
    }

    public function getInt(string $key, int $default = 0): int
    {
        $value = $this->get($key);

        return $value === null || $value === '' ? $default : (int) $value;
    }

    public function getFloat(string $key, float $default = 0.0): float
    {
        $value = $this->get($key);

        return $value === null || $value === '' ? $default : (float) $value;
    }

    public function getBool(string $key, bool $default = false): bool
    {
        $value = $this->get($key);

        return $value === null || $value === '' ? $default : in_array(strtolower($value), ['1', 'true', 'sim', 'on'], true);
    }

    public function getJson(string $key, mixed $default = null): mixed
    {
        $value = $this->get($key);

        return $value === null || $value === '' ? $default : json_decode($value, true, 512, JSON_THROW_ON_ERROR);
    }

    public function set(string $key, ?string $value, bool $secret = false): void
    {
        self::assertKey($key);
        $stored = ($secret && $value !== null) ? $this->crypto->encrypt($value) : $value;
        $this->repository->put($key, $stored, $secret);
        $this->cache = null;
    }

    public function setJson(string $key, mixed $value): void
    {
        $this->set($key, json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    }

    public function has(string $key): bool
    {
        return isset($this->rows()[$key]) && $this->rows()[$key]['valor'] !== null;
    }

    public function isSecret(string $key): bool
    {
        return $this->rows()[$key]['criptografado'] ?? false;
    }

    public function delete(string $key): void
    {
        $this->repository->delete($key);
        $this->cache = null;
    }

    /** Para exibir segredos já salvos: só os 4 últimos caracteres. */
    public function masked(string $key): ?string
    {
        $value = $this->get($key);
        if ($value === null || $value === '') {
            return null;
        }

        return mb_strlen($value) <= 8 ? '••••' : '••••' . mb_substr($value, -4);
    }

    public function refresh(): void
    {
        $this->cache = null;
    }

    /** @return array<string, array{valor: ?string, criptografado: bool}> */
    private function rows(): array
    {
        return $this->cache ??= $this->repository->all();
    }

    private static function assertKey(string $key): void
    {
        if (!preg_match('/^[a-z0-9_.]{1,100}$/', $key)) {
            throw new InvalidArgumentException("Nome de configuração inválido: {$key}");
        }
    }
}
