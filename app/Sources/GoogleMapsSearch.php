<?php

declare(strict_types=1);

namespace App\Sources;

/** Monta o input do Google Maps Scraper e estima o custo. Uma localização por run. */
final class GoogleMapsSearch
{
    public const MAX_PLACES = 500;

    /** @param array{usd_por_lugar:float, usd_por_inicio:float} $prices */
    public function __construct(private readonly array $prices)
    {
    }

    /**
     * @param string|list<string> $term
     * @return array<string,mixed>
     */
    public function input(string|array $term, string $location, int $limit): array
    {
        return [
            'searchStringsArray' => array_values((array) $term),
            'locationQuery' => $location,
            'maxCrawledPlacesPerSearch' => $limit,
            'language' => 'pt-BR',
            // Extras pagos desligados. Cada filtro do Actor também é cobrado: filtramos aqui.
            'scrapeContacts' => false,
            'scrapePlaceDetailPage' => false,
            'maxImages' => 0,
            'maxReviews' => 0,
            'maxQuestions' => 0,
            'maximumLeadsEnrichmentRecords' => 0,
            // LGPD: nada sobre autores de avaliações (o Actor liga isso por padrão).
            'scrapeReviewsPersonalData' => false,
            'scrapeImageAuthors' => false,
        ];
    }

    public function estimateUsd(int $limit): float
    {
        return round($limit * $this->prices['usd_por_lugar'] + $this->prices['usd_por_inicio'], 4);
    }

    public static function location(string $city, string $uf, ?string $neighborhood = null): string
    {
        return implode(', ', array_filter([$neighborhood, $city, $uf, 'Brasil']));
    }

    /**
     * Remove do item bruto o que não deve ser guardado, caso o Actor devolva mesmo assim.
     *
     * @param array<string,mixed> $item
     * @return array<string,mixed>
     */
    public static function minimize(array $item): array
    {
        unset($item['reviews'], $item['questionsAndAnswers'], $item['imageAuthors'], $item['images'], $item['leadsEnrichment']);

        return $item;
    }
}
