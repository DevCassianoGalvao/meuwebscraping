<?php

declare(strict_types=1);

namespace App\Core;

final class Request
{
    /**
     * @param array<string,mixed> $query
     * @param array<string,mixed> $body
     * @param array<string,mixed> $server
     */
    public function __construct(
        public readonly string $method,
        public readonly string $path,
        public readonly string $basePath,
        private readonly array $query = [],
        private readonly array $body = [],
        private readonly array $server = [],
    ) {
    }

    public static function fromGlobals(): self
    {
        $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        $uri = (string) (parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/');

        [$base, $uri] = self::splitBase($uri, (string) ($_SERVER['SCRIPT_NAME'] ?? '/index.php'));

        $body = $_POST;
        if (str_starts_with(strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? '')), 'application/json')) {
            $decoded = json_decode((string) file_get_contents('php://input', false, null, 0, 1_048_576), true);
            $body = is_array($decoded) ? $decoded : [];
        }

        return new self($method, Router::normalize($uri), $base, $_GET, $body, $_SERVER);
    }

    /**
     * Separa a subpasta da instalação do caminho da rota. Só remove um prefixo com que a URL
     * realmente começa: com o .htaccess da raiz reescrevendo para public/, o SCRIPT_NAME traz
     * /public (ex.: /scrap/public/index.php) e a URL não (/scrap/login).
     *
     * @return array{0:string, 1:string} [subpasta sem barra no final, caminho restante]
     */
    public static function splitBase(string $uri, string $scriptName): array
    {
        $dir = rtrim(str_replace('\\', '/', dirname($scriptName)), '/.');
        $candidates = [$dir];
        if (str_ends_with($dir, '/public')) {
            $candidates[] = substr($dir, 0, -strlen('/public'));
        }
        foreach ($candidates as $base) {
            if ($base !== '' && ($uri === $base || str_starts_with($uri, $base . '/'))) {
                return [$base, substr($uri, strlen($base)) ?: '/'];
            }
        }

        return ['', $uri];
    }

    public function input(string $key, mixed $default = null): mixed
    {
        return $this->body[$key] ?? $this->query[$key] ?? $default;
    }

    public function query(string $key, mixed $default = null): mixed
    {
        return $this->query[$key] ?? $default;
    }

    /** @return array<string,mixed> */
    public function queryAll(): array
    {
        return $this->query;
    }

    /** @return array<string,mixed> */
    public function all(): array
    {
        return $this->body;
    }

    public function wantsJson(): bool
    {
        return str_contains((string) $this->header('Accept'), 'application/json');
    }

    public function host(): string
    {
        $host = (string) ($this->server['HTTP_HOST'] ?? 'localhost');

        return preg_match('/^[a-z0-9.-]+(:\d+)?$/i', $host) ? $host : 'localhost';
    }

    public function header(string $name): ?string
    {
        $key = 'HTTP_' . strtoupper(str_replace('-', '_', $name));
        $value = $this->server[$key] ?? null;

        return is_string($value) ? $value : null;
    }

    /** Só REMOTE_ADDR: cabeçalhos de proxy podem ser forjados e o IP serve ao limite de login. */
    public function ip(): string
    {
        return (string) ($this->server['REMOTE_ADDR'] ?? '0.0.0.0');
    }

    public function isHttps(): bool
    {
        $https = strtolower((string) ($this->server['HTTPS'] ?? ''));

        return ($https !== '' && $https !== 'off')
            || (string) ($this->server['SERVER_PORT'] ?? '') === '443'
            || strtolower((string) ($this->server['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
    }
}
