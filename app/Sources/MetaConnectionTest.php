<?php

declare(strict_types=1);

namespace App\Sources;

use App\Services\Connection\ConnectionTest;
use App\Services\Connection\TestResult;
use App\Services\SettingsCards;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\TransferException;

/** Consulta um perfil profissional pela Business Discovery da Meta. */
final class MetaConnectionTest implements ConnectionTest
{
    // Sem versão no caminho: a Meta usa a versão padrão do seu app.
    private const BASE = 'https://graph.facebook.com/';

    public function __construct(
        private readonly ClientInterface $http,
        private readonly SettingsCards $cards,
    ) {
    }

    public function test(string $userEmail): TestResult
    {
        $token = (string) $this->cards->value('instagram', 'meta_token');
        $account = (string) $this->cards->value('instagram', 'conta_id');
        $profile = (string) $this->cards->value('instagram', 'perfil_teste');
        if ($token === '' || $account === '' || $profile === '') {
            return TestResult::fail('Preencha o token, o ID da conta e o perfil de teste.');
        }

        try {
            $response = $this->http->request('GET', self::BASE . rawurlencode($account), [
                // Token no cabeçalho, para não aparecer em logs de URL.
                'headers' => ['Authorization' => "Bearer {$token}"],
                'query' => ['fields' => "business_discovery.username({$profile}){username,followers_count,media_count}"],
            ]);
        } catch (TransferException $e) {
            return TestResult::fail('Não consegui falar com a Meta. Verifique a conexão do servidor.');
        }

        $body = json_decode((string) $response->getBody(), true);
        $found = $body['business_discovery'] ?? null;

        if ($response->getStatusCode() !== 200 || !is_array($found)) {
            if (($body['error']['code'] ?? null) === 190) {
                return TestResult::fail('O token venceu ou é inválido. Gere um token de longa duração no painel da Meta e cole aqui.');
            }
            $detail = mb_substr((string) ($body['error']['message'] ?? 'sem detalhe'), 0, 200);

            return TestResult::fail("A Meta recusou a consulta: {$detail}");
        }

        return TestResult::ok(sprintf(
            'Conectado. @%s: %s seguidores e %s posts.',
            $found['username'] ?? $profile,
            number_format((int) ($found['followers_count'] ?? 0), 0, ',', '.'),
            number_format((int) ($found['media_count'] ?? 0), 0, ',', '.'),
        ));
    }
}
