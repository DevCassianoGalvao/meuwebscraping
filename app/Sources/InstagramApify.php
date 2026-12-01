<?php

declare(strict_types=1);

namespace App\Sources;

/**
 * Inputs dos Actors oficiais de Instagram, conferidos em 30/11/2026. Nenhum deles recebe login.
 * apify/instagram-search-scraper (procura perfis) e apify/instagram-profile-scraper (lê perfis).
 */
final class InstagramApify
{
    /** @param array{usd_por_busca:float, usd_por_perfil:float} $prices */
    public function __construct(private readonly array $prices)
    {
    }

    /** @return array<string,mixed> */
    public function searchInput(array $queries, int $limitPerQuery): array
    {
        // O Actor separa várias buscas por vírgula.
        $queries = array_map(static fn (string $q) => trim(str_replace(',', ' ', $q)), $queries);

        return [
            'search' => implode(', ', $queries),
            'searchType' => 'user',
            'searchLimit' => $limitPerQuery,
        ];
    }

    /**
     * @param list<string> $usernames
     * @return array<string,mixed>
     */
    public function profileInput(array $usernames): array
    {
        return ['usernames' => array_values($usernames)];
    }

    public function searchUsd(int $results): float
    {
        return round($results * $this->prices['usd_por_busca'], 4);
    }

    public function profilesUsd(int $profiles): float
    {
        return round($profiles * $this->prices['usd_por_perfil'], 4);
    }

    /**
     * Guarda só o que o sistema usa: nada de fotos, textos de posts ou perfis relacionados.
     *
     * @param array<string,mixed> $item
     * @return array<string,mixed>
     */
    public static function minimize(array $item): array
    {
        $kept = array_intersect_key($item, array_flip([
            'username', 'fullName', 'biography', 'externalUrl', 'externalUrls', 'followersCount', 'postsCount',
            'businessCategoryName', 'isBusinessAccount', 'private', 'businessAddress', 'searchTerm', 'error', 'errorDescription',
        ]));
        $kept['latestPosts'] = array_values(array_map(
            static fn (mixed $post) => ['timestamp' => is_array($post) ? ($post['timestamp'] ?? null) : null],
            is_array($item['latestPosts'] ?? null) ? $item['latestPosts'] : [],
        ));
        $kept['externalUrls'] = array_values(array_filter(array_map(
            static fn (mixed $link) => is_array($link) && !empty($link['url']) ? ['url' => $link['url']] : null,
            is_array($item['externalUrls'] ?? null) ? $item['externalUrls'] : [],
        )));

        return $kept;
    }
}
