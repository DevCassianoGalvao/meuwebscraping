<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\AuditLogRepository;
use App\Repositories\SuppressionRepository;
use App\Support\Link;

/** Quem pediu para não ser contatado. Valores são normalizados para a comparação funcionar. */
final class Suppression
{
    public const MAX_IMPORT_LINES = 5000;

    public function __construct(
        private readonly SuppressionRepository $list,
        private readonly AuditLogRepository $audit,
    ) {
    }

    /**
     * E-mail em minúsculas; telefone só com dígitos, sem o 55 do país; domínio sem www;
     * Instagram como @ ou link do perfil.
     *
     * @return array{tipo:string, valor:string}|null null quando não é nenhum dos quatro
     */
    public static function normalize(string $raw): ?array
    {
        $value = mb_strtolower(trim($raw));

        if (preg_match('/^@([a-z0-9._]{1,30})$/', $value, $m)) {
            return ['tipo' => 'instagram', 'valor' => $m[1]];
        }
        $handle = Link::instagramHandle($value);
        if ($handle !== null) {
            return ['tipo' => 'instagram', 'valor' => $handle];
        }

        if (str_contains($value, '@')) {
            return filter_var($value, FILTER_VALIDATE_EMAIL, FILTER_FLAG_EMAIL_UNICODE)
                ? ['tipo' => 'email', 'valor' => $value]
                : null;
        }

        if (preg_match('/^\+?[\d\s().-]+$/', $value)) {
            $digits = (string) preg_replace('/\D/', '', $value);
            if (strlen($digits) >= 12 && str_starts_with($digits, '55')) {
                $digits = substr($digits, 2);
            }
            $digits = ltrim($digits, '0');

            return strlen($digits) >= 10 && strlen($digits) <= 13 ? ['tipo' => 'telefone', 'valor' => $digits] : null;
        }

        $host = (string) preg_replace('#^https?://#', '', $value);
        $host = (string) preg_replace('#[/?\#].*$#', '', $host);
        $host = (string) preg_replace('#^www\.#', '', $host);

        return preg_match('/^(?=.{4,190}$)([\p{L}\d]([\p{L}\d-]*[\p{L}\d])?\.)+\p{L}{2,}$/u', $host)
            ? ['tipo' => 'dominio', 'valor' => $host]
            : null;
    }

    public function add(string $raw, string $reason = ''): bool
    {
        $entry = self::normalize($raw)
            ?? throw new ValidationException(['valor' => 'Informe um e-mail, telefone com DDD, domínio ou @ do Instagram.']);
        $reason = mb_substr(trim($reason), 0, 255) ?: 'adicionado à mão';

        $added = $this->list->add($entry['tipo'], $entry['valor'], $reason);
        if ($added) {
            $this->audit->add('painel', 'supressao.adicionar', ['tipo' => $entry['tipo']], 'ok');
        }

        return $added;
    }

    /**
     * Importa texto ou CSV: uma entrada por linha, "valor" ou "valor;motivo" (também com vírgula).
     *
     * @return array{novos:int, repetidos:int, invalidos:int}
     */
    public function import(string $content): array
    {
        $content = (string) preg_replace('/^\xEF\xBB\xBF/', '', $content);
        $lines = array_values(array_filter(
            preg_split('/\R/', $content) ?: [],
            static fn (string $l) => trim($l) !== '',
        ));
        if (count($lines) > self::MAX_IMPORT_LINES) {
            throw new ValidationException(['arquivo' => 'Máximo de ' . self::MAX_IMPORT_LINES . ' linhas por importação.']);
        }

        $result = ['novos' => 0, 'repetidos' => 0, 'invalidos' => 0];
        foreach ($lines as $i => $line) {
            [$value, $reason] = array_pad(preg_split('/[;,\t]/', $line, 2) ?: [], 2, '');
            $entry = self::normalize(trim($value, " \"'"));
            if ($entry === null) {
                // A primeira linha costuma ser o cabeçalho do CSV.
                if ($i > 0) {
                    $result['invalidos']++;
                }
                continue;
            }
            $reason = mb_substr(trim($reason, " \"'"), 0, 255) ?: 'importado';
            $result[$this->list->add($entry['tipo'], $entry['valor'], $reason) ? 'novos' : 'repetidos']++;
        }

        if ($result['novos'] > 0) {
            $this->audit->add('painel', 'supressao.importar', $result, 'ok');
        }

        return $result;
    }

    public function search(string $term = '', int $limit = 200): array
    {
        return $this->list->search(trim($term), $limit);
    }

    public function count(): int
    {
        return $this->list->count();
    }
}
