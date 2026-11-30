<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Roteador mínimo: método + caminho, parâmetros no formato {nome}.
 * Opções por rota: 'middleware' => ['auth'|'guest'], 'csrf' => bool (padrão true em POST).
 */
final class Router
{
    /** @var list<array{method:string, regex:string, params:list<string>, handler:array{0:class-string,1:string}, options:array<string,mixed>}> */
    private array $routes = [];

    /** @param array{0:class-string,1:string} $handler */
    public function get(string $path, array $handler, array $options = []): void
    {
        $this->add('GET', $path, $handler, $options);
    }

    /** @param array{0:class-string,1:string} $handler */
    public function post(string $path, array $handler, array $options = []): void
    {
        $this->add('POST', $path, $handler, $options);
    }

    /** @param array{0:class-string,1:string} $handler */
    public function add(string $method, string $path, array $handler, array $options = []): void
    {
        $parts = preg_split('#\{([a-zA-Z_]\w*)\}#', self::normalize($path), -1, PREG_SPLIT_DELIM_CAPTURE);
        $regex = '';
        $params = [];
        foreach ($parts as $i => $part) {
            if ($i % 2 === 0) {
                $regex .= preg_quote($part, '#');
            } else {
                $params[] = $part;
                $regex .= '([^/]+)';
            }
        }

        $this->routes[] = [
            'method' => strtoupper($method),
            'regex' => '#^' . $regex . '$#',
            'params' => $params,
            'handler' => $handler,
            'options' => $options,
        ];
    }

    /**
     * @return array{status:200, handler:array{0:class-string,1:string}, params:array<string,string>, options:array<string,mixed>}
     *       |array{status:404}
     *       |array{status:405, allowed:list<string>}
     */
    public function match(string $method, string $path): array
    {
        $method = strtoupper($method);
        $lookup = $method === 'HEAD' ? 'GET' : $method;
        $path = self::normalize($path);
        $allowed = [];

        foreach ($this->routes as $route) {
            if (!preg_match($route['regex'], $path, $m)) {
                continue;
            }
            if ($route['method'] !== $lookup) {
                $allowed[] = $route['method'];
                continue;
            }
            $values = array_map('rawurldecode', array_slice($m, 1));

            return [
                'status' => 200,
                'handler' => $route['handler'],
                'params' => array_combine($route['params'], $values),
                'options' => $route['options'],
            ];
        }

        if ($allowed !== []) {
            return ['status' => 405, 'allowed' => array_values(array_unique($allowed))];
        }

        return ['status' => 404];
    }

    public static function normalize(string $path): string
    {
        $path = '/' . trim($path, '/');

        return $path === '/' ? '/' : rtrim($path, '/');
    }
}
