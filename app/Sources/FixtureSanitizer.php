<?php

declare(strict_types=1);

namespace App\Sources;

/**
 * Anonimiza itens reais antes de virarem fixture no repositório: mantém a estrutura e os campos
 * que não identificam ninguém; nomes, telefones, endereços, links e IDs são trocados.
 */
final class FixtureSanitizer
{
    private const KEEP = [
        'categoryName', 'categories', 'neighborhood', 'city', 'state', 'countryCode', 'totalScore',
        'reviewsCount', 'reviewsDistribution', 'permanentlyClosed', 'temporarilyClosed', 'openingHours',
        'scrapedAt', 'searchString', 'language', 'price', 'isAdvertisement', 'claimThisBusiness', 'rank',
        'imagesCount',
    ];

    /**
     * @param list<array<string,mixed>> $items
     * @return list<array<string,mixed>>
     */
    public static function sanitize(array $items): array
    {
        return array_map(static function (array $item, int $i): array {
            $n = $i + 1;
            $clean = [];
            foreach ($item as $key => $value) {
                $clean[$key] = in_array($key, self::KEEP, true)
                    ? $value
                    : (is_string($value) && $value !== '' ? 'removido' : (is_array($value) ? [] : null));
            }

            $fake = [
                'title' => "Empresa Exemplo {$n}",
                'placeId' => sprintf('ChIJexemplo%04d', $n),
                'address' => "Rua Exemplo, {$n}",
                'street' => "Rua Exemplo, {$n}",
                'postalCode' => '28600-000',
                'phone' => sprintf('(22) 90000-%04d', $n),
                'phoneUnformatted' => sprintf('+552290000%04d', $n),
                'url' => "https://www.google.com/maps/place/exemplo-{$n}",
                'website' => self::fakeWebsite($item['website'] ?? null, $n),
                'location' => ['lat' => -22.28, 'lng' => -42.53],
            ];
            foreach ($fake as $key => $value) {
                // Só substitui o que existia, para preservar quem não tem telefone ou site.
                if (!empty($item[$key])) {
                    $clean[$key] = $value;
                }
            }

            return $clean;
        }, $items, array_keys($items));
    }

    /** Mantém o tipo do link (rede social ou site próprio), que o diagnóstico precisa distinguir. */
    private static function fakeWebsite(mixed $website, int $n): string
    {
        $host = strtolower((string) parse_url((string) $website, PHP_URL_HOST));
        foreach (['instagram.com', 'facebook.com', 'linktr.ee', 'wa.me'] as $social) {
            if ($host === $social || str_ends_with($host, '.' . $social)) {
                return "https://{$social}/exemplo{$n}";
            }
        }

        return "https://exemplo-{$n}.com.br/";
    }
}
