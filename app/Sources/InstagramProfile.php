<?php

declare(strict_types=1);

namespace App\Sources;

use App\Support\Link;
use App\Support\Phone;
use DateTimeImmutable;
use DateTimeZone;
use Throwable;

/** Um perfil do Instagram, venha da Apify ou da API da Meta. */
final class InstagramProfile
{
    private function __construct(
        public readonly string $handle,
        public readonly string $name,
        public readonly string $bio,
        public readonly ?string $category,
        public readonly ?int $followers,
        public readonly ?int $posts,
        public readonly ?string $lastPostAt,
        /** @var list<string> */
        public readonly array $links,
        public readonly bool $private,
        public readonly string $address,
    ) {
    }

    /** @param array<string,mixed> $item item dos Actors de Instagram */
    public static function fromApify(array $item): ?self
    {
        $handle = self::handle($item['username'] ?? null);
        if ($handle === null || !empty($item['error'])) {
            return null;
        }
        $links = array_merge([$item['externalUrl'] ?? null], array_column((array) ($item['externalUrls'] ?? []), 'url'));
        $category = implode(', ', array_filter(
            array_map('trim', explode(',', (string) ($item['businessCategoryName'] ?? ''))),
            static fn (string $c) => $c !== '' && strcasecmp($c, 'none') !== 0,
        ));

        return new self(
            $handle,
            trim((string) ($item['fullName'] ?? '')),
            trim((string) ($item['biography'] ?? '')),
            $category === '' ? null : mb_substr($category, 0, 120),
            self::count($item['followersCount'] ?? null),
            self::count($item['postsCount'] ?? null),
            self::newest(array_column((array) ($item['latestPosts'] ?? []), 'timestamp')),
            self::urls($links),
            !empty($item['private']),
            is_scalar($item['businessAddress'] ?? '') ? (string) ($item['businessAddress'] ?? '')
                : (string) json_encode($item['businessAddress'], JSON_UNESCAPED_UNICODE),
        );
    }

    /** @param array<string,mixed> $found bloco business_discovery da Meta */
    public static function fromMeta(array $found): ?self
    {
        $handle = self::handle($found['username'] ?? null);
        if ($handle === null) {
            return null;
        }

        return new self(
            $handle,
            trim((string) ($found['name'] ?? '')),
            trim((string) ($found['biography'] ?? '')),
            null,
            self::count($found['followers_count'] ?? null),
            self::count($found['media_count'] ?? null),
            self::newest(array_column((array) ($found['media']['data'] ?? []), 'timestamp')),
            self::urls([$found['website'] ?? null]),
            false,
            '',
        );
    }

    /** Primeiro link que é um site da própria empresa; senão, o primeiro da bio. */
    public function bioLink(): ?string
    {
        foreach ($this->links as $link) {
            if (!in_array(Link::host($link), ['instagram.com', 'facebook.com'], true)) {
                return mb_substr($link, 0, 500);
            }
        }

        return isset($this->links[0]) ? mb_substr($this->links[0], 0, 500) : null;
    }

    public function email(): ?string
    {
        if (!preg_match('/[a-z0-9._%+-]+@[a-z0-9-]+(\.[a-z0-9-]+)+/i', $this->bio, $m)) {
            return null;
        }
        $email = mb_strtolower($m[0]);

        return filter_var($email, FILTER_VALIDATE_EMAIL) ? mb_substr($email, 0, 190) : null;
    }

    /** Link de WhatsApp primeiro; depois um telefone com DDD escrito na bio. */
    public function phone(): ?string
    {
        foreach ($this->links as $link) {
            if (preg_match('#(?:wa\.me/|[?&]phone=)\+?(\d{10,13})#i', $link, $m)) {
                $phone = Phone::normalize($m[1]);
                if ($phone !== null) {
                    return $phone;
                }
            }
        }
        // Exige o formato de telefone com DDD, para não confundir com CRO, CNPJ ou datas.
        if (preg_match('/(?<!\d)(?:\+?55[\s.-]?)?\(?([1-9]{2})\)?[\s.-]?(9[\s.-]?\d{4}|[2-5]\d{3})[\s.-]?(\d{4})(?!\d)/', $this->bio, $m)) {
            return Phone::normalize($m[1] . $m[2] . $m[3]);
        }

        return null;
    }

    /** @param list<string> $places cidade e bairros */
    public function mentions(array $places): bool
    {
        $haystack = self::fold(implode(' ', [$this->handle, $this->name, $this->bio, $this->address]));
        foreach ($places as $place) {
            $needle = self::fold($place);
            if ($needle !== '' && str_contains($haystack, $needle)) {
                return true;
            }
        }

        return false;
    }

    /** @return array<string,mixed> colunas de social_profiles */
    public function row(string $origin): array
    {
        return [
            'handle' => $this->handle,
            'seguidores' => $this->followers,
            'posts' => $this->posts,
            'ultimo_post_em' => $this->lastPostAt,
            'bio' => mb_substr($this->bio, 0, 2000),
            'bio_link' => $this->bioLink(),
            'categoria' => $this->category,
            'fonte' => $origin,
        ];
    }

    private static function handle(mixed $value): ?string
    {
        $value = mb_strtolower(trim((string) (is_scalar($value) ? $value : '')));

        return preg_match('/^[a-z0-9._]{1,30}$/', $value) ? $value : null;
    }

    private static function count(mixed $value): ?int
    {
        return is_numeric($value) && $value >= 0 ? (int) $value : null;
    }

    /** @param list<mixed> $timestamps */
    private static function newest(array $timestamps): ?string
    {
        $newest = null;
        foreach ($timestamps as $timestamp) {
            if (!is_string($timestamp) || $timestamp === '') {
                continue;
            }
            try {
                $date = new DateTimeImmutable($timestamp);
            } catch (Throwable) {
                continue;
            }
            $newest = $newest === null || $date > $newest ? $date : $newest;
        }

        return $newest?->setTimezone(new DateTimeZone(date_default_timezone_get()))->format('Y-m-d H:i:s');
    }

    /**
     * @param list<mixed> $links
     * @return list<string> só endereços http(s), sem repetir
     */
    private static function urls(array $links): array
    {
        return array_values(array_unique(array_filter(
            $links,
            static fn (mixed $l) => is_string($l) && preg_match('#^https?://#i', $l) === 1,
        )));
    }

    private static function fold(string $text): string
    {
        return (string) preg_replace('/[^a-z0-9]/', '', strtr(mb_strtolower($text), [
            'á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'é' => 'e', 'ê' => 'e', 'í' => 'i',
            'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ú' => 'u', 'ü' => 'u', 'ç' => 'c',
        ]));
    }
}
