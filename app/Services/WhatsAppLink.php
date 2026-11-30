<?php

declare(strict_types=1);

namespace App\Services;

use App\Support\Phone;

/** Link wa.me com o texto pronto. O envio é sempre um clique seu no WhatsApp. */
final class WhatsAppLink
{
    /** @return string|null null quando não há telefone utilizável */
    public static function number(?string $mobile, ?string $phone): ?string
    {
        $number = Phone::normalize($mobile) ?? Phone::normalize($phone);

        return $number === null ? null : '55' . $number;
    }

    public static function build(string $number, string $text = ''): string
    {
        return 'https://wa.me/' . $number . ($text === '' ? '' : '?text=' . rawurlencode($text));
    }
}
