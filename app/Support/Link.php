<?php

declare(strict_types=1);

namespace App\Support;

/** Classificação de endereços: site próprio, rede social ou plataforma compartilhada. */
final class Link
{
    /**
     * @param list<string> $social
     * @param list<string> $shared
     */
    public function __construct(
        private readonly array $social,
        private readonly array $shared,
    ) {
    }

    public static function host(?string $url): string
    {
        $url = trim((string) $url);
        if ($url === '') {
            return '';
        }
        if (!preg_match('#^[a-z][a-z0-9+.-]*://#i', $url)) {
            $url = 'http://' . $url;
        }
        $host = mb_strtolower((string) parse_url($url, PHP_URL_HOST));

        return (string) preg_replace('/^www\./', '', rtrim($host, '.'));
    }

    public function isSocial(?string $url): bool
    {
        return self::matches(self::host($url), $this->social);
    }

    /** Domínio que identifica a empresa, ou null para redes sociais e plataformas. */
    public function ownDomain(?string $url): ?string
    {
        $host = self::host($url);
        if ($host === '' || !str_contains($host, '.') || mb_strlen($host) > 190
            || self::matches($host, $this->social) || self::matches($host, $this->shared)) {
            return null;
        }

        return $host;
    }

    /** @return string|null o @ (minúsculo) quando a URL é de um perfil do Instagram */
    public static function instagramHandle(?string $url): ?string
    {
        if (self::host($url) !== 'instagram.com') {
            return null;
        }
        $path = trim((string) parse_url(str_contains((string) $url, '://') ? (string) $url : 'http://' . $url, PHP_URL_PATH), '/');
        $first = mb_strtolower(explode('/', $path)[0]);
        $reserved = ['', 'p', 'reel', 'reels', 'explore', 'accounts', 'stories', 'share', 'tv', 'direct', 'about', 'developer', 'legal'];

        return !in_array($first, $reserved, true) && preg_match('/^[a-z0-9._]{1,30}$/', $first) ? $first : null;
    }

    /** @param list<string> $domains */
    private static function matches(string $host, array $domains): bool
    {
        foreach ($domains as $domain) {
            if ($host === $domain || str_ends_with($host, '.' . $domain)) {
                return true;
            }
        }

        return false;
    }
}
