<?php

declare(strict_types=1);

namespace App\Sources;

use App\Services\SettingsCards;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\TransferException;

/** Nota de desempenho no celular pela API PageSpeed Insights do Google (grátis; a chave é opcional). */
final class PageSpeed
{
    private const URL = 'https://www.googleapis.com/pagespeedonline/v5/runPagespeed';

    public function __construct(
        private readonly ClientInterface $http,
        private readonly SettingsCards $cards,
    ) {
    }

    /** @return int|null nota de 0 a 100, ou null quando o Google não conseguiu medir */
    public function mobileScore(string $url, float $timeout = 40.0): ?int
    {
        if (!preg_match('#^https?://#i', $url)) {
            return null;
        }
        $query = ['url' => $url, 'strategy' => 'mobile', 'category' => 'performance'];
        $key = trim((string) $this->cards->value('coleta', 'pagespeed_key'));
        if ($key !== '') {
            $query['key'] = $key;
        }
        try {
            $response = $this->http->request('GET', self::URL, ['query' => $query, 'timeout' => $timeout, 'http_errors' => false]);
        } catch (TransferException) {
            return null;
        }
        if ($response->getStatusCode() !== 200) {
            return null;
        }
        $score = json_decode((string) $response->getBody(), true)['lighthouseResult']['categories']['performance']['score'] ?? null;

        return is_numeric($score) ? (int) round((float) $score * 100) : null;
    }
}
