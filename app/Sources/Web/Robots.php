<?php

declare(strict_types=1);

namespace App\Sources\Web;

/** Leitura do robots.txt: grupo do nosso robô (ou "*"), vence a regra mais específica. */
final class Robots
{
    /** @param list<array{allow:bool, path:string}> $rules */
    private function __construct(private readonly array $rules)
    {
    }

    public static function allowAll(): self
    {
        return new self([]);
    }

    public static function denyAll(): self
    {
        return new self([['allow' => false, 'path' => '/']]);
    }

    public static function parse(string $content, string $agent = 'meuwebscrapingbot'): self
    {
        $groups = [];
        $agents = [];
        $collecting = false;
        foreach (preg_split('/\R/', $content) ?: [] as $line) {
            $line = trim((string) preg_replace('/#.*$/', '', $line));
            if (!preg_match('/^([a-z-]+)\s*:\s*(.*)$/i', $line, $m)) {
                continue;
            }
            [$field, $value] = [strtolower($m[1]), trim($m[2])];
            if ($field === 'user-agent') {
                if ($collecting) {
                    $agents = [];
                    $collecting = false;
                }
                $agents[] = strtolower($value);
                continue;
            }
            if (($field === 'allow' || $field === 'disallow') && $agents !== []) {
                $collecting = true;
                foreach ($agents as $name) {
                    $groups[$name] ??= [];
                    if ($value !== '') {
                        $groups[$name][] = ['allow' => $field === 'allow', 'path' => $value];
                    }
                }
            }
        }

        return new self($groups[$agent] ?? $groups['*'] ?? []);
    }

    public function allows(string $url): bool
    {
        $parts = parse_url($url);
        $path = ($parts['path'] ?? '/') ?: '/';
        if (isset($parts['query'])) {
            $path .= '?' . $parts['query'];
        }

        $best = null;
        foreach ($this->rules as $rule) {
            $anchored = str_ends_with($rule['path'], '$');
            $pattern = str_replace('\*', '.*', preg_quote($anchored ? substr($rule['path'], 0, -1) : $rule['path'], '#'));
            if (!preg_match('#^' . $pattern . ($anchored ? '$' : '') . '#', $path)) {
                continue;
            }
            $length = strlen($rule['path']);
            if ($best === null || $length > $best[0] || ($length === $best[0] && $rule['allow'])) {
                $best = [$length, $rule['allow']];
            }
        }

        return $best[1] ?? true;
    }
}
