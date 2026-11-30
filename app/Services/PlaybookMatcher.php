<?php

declare(strict_types=1);

namespace App\Services;

/** Escolhe o playbook: prefixo do CNAE (o mais longo vence); sem CNPJ, categoria do Maps e bio. */
final class PlaybookMatcher
{
    /**
     * @param array<string,mixed> $company
     * @param list<array<string,mixed>> $playbooks ativos, em ordem de prioridade
     * @return array<string,mixed>|null
     */
    public static function match(array $company, array $playbooks, string $bio = ''): ?array
    {
        $cnae = (string) preg_replace('/\D/', '', (string) ($company['cnae'] ?? ''));
        if ($cnae !== '') {
            $best = null;
            $length = 0;
            foreach ($playbooks as $playbook) {
                foreach (self::list($playbook['cnae_prefixos'] ?? null) as $prefix) {
                    $prefix = (string) preg_replace('/\D/', '', $prefix);
                    if (strlen($prefix) > $length && str_starts_with($cnae, $prefix)) {
                        [$best, $length] = [$playbook, strlen($prefix)];
                    }
                }
            }
            if ($best !== null) {
                return $best;
            }
        }

        // A categoria do Maps vale mais que o nome e a bio.
        foreach ([(string) ($company['segmento'] ?? ''), ($company['nome'] ?? '') . ' ' . $bio] as $text) {
            $haystack = ' ' . self::fold($text);
            foreach ($playbooks as $playbook) {
                foreach (self::list($playbook['palavras_chave'] ?? null) as $keyword) {
                    $needle = self::fold($keyword);
                    // Começo de palavra: "bar" acha "bares", não "barbearia" nem "embarque".
                    if ($needle !== '' && preg_match('/(?<![a-z0-9])' . preg_quote($needle, '/') . '(?:s|es)?(?![a-z0-9])/', $haystack)) {
                        return $playbook;
                    }
                }
            }
        }

        return null;
    }

    /** @return list<string> */
    private static function list(mixed $json): array
    {
        return array_values(array_filter(array_map('strval', json_decode((string) $json, true) ?: [])));
    }

    private static function fold(string $text): string
    {
        return trim(strtr(mb_strtolower($text), [
            'á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'é' => 'e', 'ê' => 'e', 'í' => 'i',
            'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ú' => 'u', 'ü' => 'u', 'ç' => 'c',
        ]));
    }
}
