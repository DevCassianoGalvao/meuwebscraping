<?php

declare(strict_types=1);

namespace App\Services\Apify;

use App\Services\Settings;
use Closure;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\TransferException;
use Psr\Http\Message\ResponseInterface;

/**
 * API v2 da Apify. Em 429 repete com espera exponencial a partir de 500 ms.
 * Iniciar um run custa dinheiro: só é repetido quando é certo que a Apify não o criou.
 */
final class ApifyClient implements ApifyApi
{
    private const BASE = 'https://api.apify.com/v2/';
    private const MAX_RETRIES = 4; // esperas de 0,5 + 1 + 2 + 4 s

    private readonly Closure $sleep;

    /** @param (Closure(int):void)|null $sleep recebe milissegundos */
    public function __construct(
        private readonly ClientInterface $http,
        private readonly Settings $settings,
        ?Closure $sleep = null,
    ) {
        $this->sleep = $sleep ?? static function (int $ms): void {
            usleep($ms * 1000);
        };
    }

    public function startRun(string $actorId, array $input, float $maxChargeUsd, int $timeoutSeconds, ?string $webhookUrl = null): array
    {
        $query = ['maxTotalChargeUsd' => $maxChargeUsd, 'timeout' => $timeoutSeconds];
        if ($webhookUrl !== null) {
            $query['webhooks'] = base64_encode(json_encode([[
                'eventTypes' => ['ACTOR.RUN.SUCCEEDED', 'ACTOR.RUN.FAILED', 'ACTOR.RUN.TIMED_OUT', 'ACTOR.RUN.ABORTED'],
                'requestUrl' => $webhookUrl,
            ]], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        }

        $body = $this->send('POST', 'acts/' . rawurlencode($actorId) . '/runs', ['query' => $query, 'json' => $input]);

        return $this->data($body);
    }

    public function getRun(string $runId): array
    {
        return $this->data($this->send('GET', 'actor-runs/' . rawurlencode($runId)));
    }

    public function datasetItems(string $datasetId, int $offset, int $limit): array
    {
        $items = $this->send('GET', 'datasets/' . rawurlencode($datasetId) . '/items', [
            'query' => ['offset' => $offset, 'limit' => $limit, 'format' => 'json'],
        ]);
        if (!array_is_list($items)) {
            throw new ApifyException('A Apify devolveu um dataset em formato inesperado.', true);
        }

        return $items;
    }

    public function monthlyUsageUsd(): float
    {
        $data = $this->data($this->send('GET', 'users/me/limits'));
        $used = $data['current']['monthlyUsageUsd'] ?? null;
        if (!is_numeric($used)) {
            throw new ApifyException('A Apify não informou o gasto do mês.', true);
        }

        return (float) $used;
    }

    /**
     * @param array<string,mixed> $options
     * @return array<mixed>
     */
    private function send(string $method, string $path, array $options = []): array
    {
        $token = (string) $this->settings->get('coleta.apify_token', '');
        if ($token === '') {
            throw new ApifyException('Token da Apify não configurado.', false);
        }
        $options['headers'] = ['Authorization' => "Bearer {$token}"];
        $options['http_errors'] = false;
        $idempotent = $method === 'GET';

        for ($attempt = 0; ; $attempt++) {
            try {
                $response = $this->http->request($method, self::BASE . $path, $options);
            } catch (ConnectException) {
                // Pode ter sido timeout depois do envio: num POST não dá para saber se o run nasceu.
                throw new ApifyException('Sem conexão com a Apify.', $idempotent);
            } catch (TransferException) {
                throw new ApifyException('Falha na comunicação com a Apify.', $idempotent);
            }

            $status = $response->getStatusCode();
            if ($status === 429 && $attempt < self::MAX_RETRIES) {
                ($this->sleep)(500 * 2 ** $attempt);
                continue;
            }

            return $this->decode($response, $idempotent);
        }
    }

    /** @return array<mixed> */
    private function decode(ResponseInterface $response, bool $idempotent): array
    {
        $status = $response->getStatusCode();
        $body = json_decode((string) $response->getBody(), true);

        if ($status >= 200 && $status < 300 && is_array($body)) {
            return $body;
        }

        $detail = mb_substr((string) ($body['error']['message'] ?? ''), 0, 300);
        // 429 recusa a chamada antes de executar, então repetir é seguro mesmo em POST.
        $retryable = $status === 429 || ($idempotent && ($status >= 500 || $status < 300));

        throw new ApifyException("A Apify respondeu {$status}. {$detail}", $retryable, $status);
    }

    /**
     * @param array<mixed> $body
     * @return array<string,mixed>
     */
    private function data(array $body): array
    {
        if (!is_array($body['data'] ?? null)) {
            throw new ApifyException('Resposta da Apify sem o campo "data".', false);
        }

        return $body['data'];
    }
}
