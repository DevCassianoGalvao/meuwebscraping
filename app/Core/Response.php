<?php

declare(strict_types=1);

namespace App\Core;

final class Response
{
    /** @param array<string,string> $headers */
    public function __construct(
        public string $body = '',
        public int $status = 200,
        public array $headers = [],
    ) {
    }

    public static function html(string $body, int $status = 200): self
    {
        return new self($body, $status, ['Content-Type' => 'text/html; charset=UTF-8']);
    }

    /** @param array<mixed> $data */
    public static function json(array $data, int $status = 200): self
    {
        $body = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        return new self($body, $status, ['Content-Type' => 'application/json; charset=UTF-8']);
    }

    /** Só caminhos internos do sistema, para não virar redirecionamento aberto. */
    public static function redirect(string $path, int $status = 303): self
    {
        return new self('', $status, ['Location' => View::url($path)]);
    }

    public function send(): void
    {
        http_response_code($this->status);

        $defaults = [
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY',
            'Referrer-Policy' => 'same-origin',
            'Cache-Control' => 'no-store',
            // 'unsafe-eval' é exigência do Alpine.js; nenhum script inline é permitido.
            'Content-Security-Policy' => "default-src 'self'; script-src 'self' 'unsafe-eval'; "
                . "style-src 'self' 'unsafe-inline'; img-src 'self' data:; "
                . "frame-ancestors 'none'; form-action 'self'; base-uri 'self'",
        ];

        foreach ($this->headers + $defaults as $name => $value) {
            header($name . ': ' . $value);
        }

        echo $this->body;
    }
}
