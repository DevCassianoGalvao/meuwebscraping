<?php

declare(strict_types=1);

namespace App\Sources;

/**
 * Fontes opcionais da Apify (conferidas em 01/12/2026), todas desligadas por padrão:
 *  - clockworks/tiktok-scraper: vídeos por busca, com o perfil do autor;
 *  - apify/facebook-ads-scraper: anúncios da Biblioteca de Anúncios da Meta;
 *  - gangary/new-brazilian-companies: CNPJs abertos nos últimos dias, por CNAE e município.
 */
final class OptionalApify
{
    /** @param array<string,mixed> $config config/apify.php ['opcionais'] */
    public function __construct(private readonly array $config)
    {
    }

    /** @param list<string> $queries */
    public function tiktokInput(array $queries, int $perQuery): array
    {
        return [
            'searchQueries' => array_values($queries),
            'resultsPerPage' => $perQuery,
            'shouldDownloadVideos' => false,
            'shouldDownloadCovers' => false,
            'shouldDownloadAvatars' => false,
            'shouldDownloadSlideshowImages' => false,
            'shouldDownloadMusicCovers' => false,
            'proxyCountryCode' => 'BR',
        ];
    }

    /** @param list<string> $queries */
    public function adsInput(array $queries, int $limit): array
    {
        $urls = array_map(static fn (string $q) => ['url' => 'https://www.facebook.com/ads/library/?' . http_build_query([
            'active_status' => 'active', 'ad_type' => 'all', 'country' => 'BR', 'q' => $q, 'search_type' => 'keyword_unordered', 'media_type' => 'all',
        ])], $queries);

        return ['startUrls' => array_values($urls), 'resultsLimit' => $limit, 'activeStatus' => 'active'];
    }

    public function cnpjInput(string $cnae, string $uf, string $city, int $days, int $limit): array
    {
        return ['cnae' => $cnae, 'ufs' => [$uf], 'municipio' => $city, 'dias' => $days, 'limit' => $limit];
    }

    public function usd(string $source, int $results): float
    {
        $p = $this->config['precos'][$source];

        return round($results * $p['por_resultado'] + ($p['por_execucao'] ?? 0), 4);
    }

    public function limit(string $source): int
    {
        return (int) $this->config['por_rodada'][$source];
    }

    /** Dias entre buscas na rotina (o botão Rodar agora não espera). */
    public function every(string $source): int
    {
        return (int) $this->config['a_cada_dias'][$source];
    }
}
