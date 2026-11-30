<?php

declare(strict_types=1);

namespace App\Sources;

use App\Support\Link;
use App\Support\Phone;

final class GoogleMapsSource implements LeadSource
{
    private const STATES = [
        'acre' => 'AC', 'alagoas' => 'AL', 'amapá' => 'AP', 'amazonas' => 'AM', 'bahia' => 'BA', 'ceará' => 'CE',
        'distrito federal' => 'DF', 'espírito santo' => 'ES', 'goiás' => 'GO', 'maranhão' => 'MA',
        'mato grosso' => 'MT', 'mato grosso do sul' => 'MS', 'minas gerais' => 'MG', 'pará' => 'PA',
        'paraíba' => 'PB', 'paraná' => 'PR', 'pernambuco' => 'PE', 'piauí' => 'PI', 'rio de janeiro' => 'RJ',
        'rio grande do norte' => 'RN', 'rio grande do sul' => 'RS', 'rondônia' => 'RO', 'roraima' => 'RR',
        'santa catarina' => 'SC', 'são paulo' => 'SP', 'sergipe' => 'SE', 'tocantins' => 'TO',
    ];

    public function __construct(private readonly Link $links)
    {
    }

    public function name(): string
    {
        return 'google_maps';
    }

    public function normalize(array $item, array $search): ?array
    {
        $name = self::text($item['title'] ?? null, 255);
        $placeId = self::text($item['placeId'] ?? null, 255);
        if ($name === null || $placeId === null || !empty($item['permanentlyClosed'])) {
            return null;
        }

        $phone = Phone::normalize($item['phoneUnformatted'] ?? $item['phone'] ?? null);
        $website = self::text($item['website'] ?? null, 500);
        $state = mb_strtolower(trim((string) ($item['state'] ?? '')));
        $uf = self::STATES[$state] ?? (preg_match('/^[a-z]{2}$/', $state) ? strtoupper($state) : ($search['uf'] ?? null));
        $score = $item['totalScore'] ?? null;
        $reviews = $item['reviewsCount'] ?? null;

        return [
            'nome' => $name,
            'place_id' => $placeId,
            'segmento' => self::text($item['categoryName'] ?? null, 120),
            'endereco' => self::text($item['address'] ?? null, 255),
            'bairro' => self::text($item['neighborhood'] ?? $search['bairro'] ?? null, 120),
            'cidade' => self::text($item['city'] ?? $search['cidade'] ?? null, 120),
            'uf' => $uf,
            'telefone' => $phone === null ? null : Phone::format($phone),
            'telefone_normalizado' => $phone,
            'telefone_celular' => Phone::isMobile($phone) ? $phone : null,
            'website' => $website,
            'dominio' => $this->links->ownDomain($website),
            'instagram' => Link::instagramHandle($website),
            'maps_url' => self::text($item['url'] ?? null, 500),
            // Sem avaliações, o Maps não tem nota.
            'nota' => is_numeric($score) && $score > 0 ? round((float) $score, 1) : null,
            'avaliacoes' => is_numeric($reviews) ? max(0, (int) $reviews) : null,
            'fonte' => $this->name(),
        ];
    }

    private static function text(mixed $value, int $max): ?string
    {
        if (!is_scalar($value)) {
            return null;
        }
        $value = trim((string) $value);

        return $value === '' ? null : mb_substr($value, 0, $max);
    }
}
