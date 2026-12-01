<?php

declare(strict_types=1);

namespace App\Sources;

use App\Repositories\CompanyRepository;
use App\Services\LeadImporter;
use App\Support\Link;
use App\Support\Phone;

/** searches.tipo = tiktok: vídeos da busca viram leads pelo perfil do autor (um por autor). */
final class TikTokKind implements SearchKind
{
    public function __construct(
        private readonly OptionalApify $actor,
        private readonly LeadImporter $importer,
        private readonly CompanyRepository $companies,
        private readonly Link $links,
    ) {
    }

    public function actorKey(): string
    {
        return 'tiktok';
    }

    public function input(array $params): array
    {
        return $this->actor->tiktokInput($params['buscas'], (int) $params['limite']);
    }

    public function estimateUsd(array $params): float
    {
        return $this->actor->usd('tiktok', (int) $params['limite'] * count($params['buscas']));
    }

    public function source(): string
    {
        return 'tiktok';
    }

    public function minimize(array $item): array
    {
        $author = is_array($item['authorMeta'] ?? null) ? $item['authorMeta'] : [];

        return [
            'authorMeta' => array_intersect_key($author, array_flip(['name', 'nickName', 'signature', 'bioLink', 'fans', 'video', 'privateAccount', 'ttSeller', 'commerceUserInfo'])),
            'hasTikTokShopProduct' => !empty($item['hasTikTokShopProduct']),
            'createTimeISO' => $item['createTimeISO'] ?? null,
            'locationCreated' => $item['locationCreated'] ?? null,
            'searchQuery' => $item['searchQuery'] ?? null,
        ];
    }

    public function import(array $item, array $search): array
    {
        $a = $item['authorMeta'];
        $handle = mb_strtolower(trim((string) ($a['name'] ?? '')));
        $params = json_decode((string) ($search['params_json'] ?? ''), true) ?: [];
        $bio = trim((string) ($a['signature'] ?? ''));
        $name = trim((string) ($a['nickName'] ?? '')) ?: $handle;
        $location = (string) ($item['locationCreated'] ?? '');
        if (!preg_match('/^[a-z0-9._]{2,30}$/', $handle) || !empty($a['privateAccount'])
            || ($location !== '' && strtoupper($location) !== 'BR')
            || (!empty($params['lugares']) && !self::mentions("{$name} {$bio}", $params['lugares']))) {
            return ['guardar' => false, 'empresa' => null];
        }
        $link = is_string($a['bioLink'] ?? null) && preg_match('#^https?://#i', $a['bioLink']) ? $a['bioLink'] : null;
        $domain = $this->links->ownDomain($link);
        $phone = self::phone($bio, $link);
        preg_match('/[a-z0-9._%+-]+@[a-z0-9-]+(\.[a-z0-9-]+)+/i', $bio, $m);
        $email = isset($m[0]) && filter_var($m[0], FILTER_VALIDATE_EMAIL) ? mb_strtolower($m[0]) : null;
        $seller = !empty($a['ttSeller']) || !empty($a['commerceUserInfo']['commerceUser']) || !empty($item['hasTikTokShopProduct']);

        $companyId = $this->importer->import([
            'nome' => mb_substr($name, 0, 255), 'tiktok' => $handle, 'cidade' => $search['cidade'] ?? null, 'uf' => $search['uf'] ?? null,
            'website' => $domain === null ? null : $link, 'dominio' => $domain, 'email' => $email, 'email_origem' => $email === null ? null : 'tiktok',
            'telefone' => $phone === null ? null : Phone::format($phone), 'telefone_normalizado' => $phone,
            'telefone_celular' => Phone::isMobile($phone) ? $phone : null, 'fonte' => 'tiktok',
        ]);
        if ($companyId === null) {
            return ['guardar' => false, 'empresa' => null];
        }
        $this->companies->saveSocialProfile($companyId, 'tiktok', [
            'handle' => $handle, 'seguidores' => is_numeric($a['fans'] ?? null) ? (int) $a['fans'] : null,
            'posts' => is_numeric($a['video'] ?? null) ? (int) $a['video'] : null, 'ultimo_post_em' => null,
            'bio' => mb_substr($bio, 0, 2000), 'bio_link' => $link === null ? null : mb_substr($link, 0, 500), 'categoria' => null, 'fonte' => 'apify',
        ]);
        if ($seller) {
            $this->companies->markSeller($companyId);
        }

        return ['guardar' => true, 'empresa' => $companyId];
    }

    public function finish(array $search): void
    {
    }

    private static function phone(string $bio, ?string $link): ?string
    {
        if ($link !== null && preg_match('#(?:wa\.me/|[?&]phone=)\+?(\d{10,13})#i', $link, $m)) {
            return Phone::normalize($m[1]);
        }
        if (preg_match('/(?<!\d)(?:\+?55[\s.-]?)?\(?([1-9]{2})\)?[\s.-]?(9[\s.-]?\d{4})[\s.-]?(\d{4})(?!\d)/', $bio, $m)) {
            return Phone::normalize($m[1] . $m[2] . $m[3]);
        }

        return null;
    }

    /** @param list<string> $places */
    private static function mentions(string $text, array $places): bool
    {
        $fold = static fn (string $t) => (string) preg_replace('/[^a-z0-9]/', '', strtr(mb_strtolower($t), [
            'á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'é' => 'e', 'ê' => 'e', 'í' => 'i', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ú' => 'u', 'ç' => 'c',
        ]));
        $haystack = $fold($text);
        foreach ($places as $place) {
            if ($fold($place) !== '' && str_contains($haystack, $fold($place))) {
                return true;
            }
        }

        return false;
    }
}
