<?php

declare(strict_types=1);

namespace App\Support;

/** Telefones brasileiros: só dígitos, com DDD e sem o 55. */
final class Phone
{
    public static function normalize(?string $raw): ?string
    {
        $digits = (string) preg_replace('/\D/', '', (string) $raw);
        if (strlen($digits) >= 12 && str_starts_with($digits, '55')) {
            $digits = substr($digits, 2);
        }
        $digits = ltrim($digits, '0');

        return strlen($digits) === 10 || strlen($digits) === 11 ? $digits : null;
    }

    /** 11 dígitos com 9 depois do DDD: celular, com provável WhatsApp. Fixo fica como incerto. */
    public static function isMobile(?string $normalized): bool
    {
        return $normalized !== null && strlen($normalized) === 11 && $normalized[2] === '9';
    }

    public static function format(string $normalized): string
    {
        $cut = strlen($normalized) === 11 ? 5 : 4;

        return sprintf('(%s) %s-%s', substr($normalized, 0, 2), substr($normalized, 2, $cut), substr($normalized, 2 + $cut));
    }
}
