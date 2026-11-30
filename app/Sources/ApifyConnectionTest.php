<?php

declare(strict_types=1);

namespace App\Sources;

use App\Services\Connection\ConnectionTest;
use App\Services\Connection\TestResult;
use App\Services\SettingsCards;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\TransferException;

/** Consulta os limites da conta: valida o token e mostra o gasto do ciclo, sem custo. */
final class ApifyConnectionTest implements ConnectionTest
{
    private const URL = 'https://api.apify.com/v2/users/me/limits';

    public function __construct(
        private readonly ClientInterface $http,
        private readonly SettingsCards $cards,
    ) {
    }

    public function test(string $userEmail): TestResult
    {
        $token = (string) $this->cards->value('coleta', 'apify_token');
        if ($token === '') {
            return TestResult::fail('Cole o token da Apify antes de testar.');
        }

        try {
            $response = $this->http->request('GET', self::URL, [
                'headers' => ['Authorization' => "Bearer {$token}"],
            ]);
        } catch (TransferException $e) {
            return TestResult::fail('Não consegui falar com a Apify. Verifique a conexão do servidor.');
        }

        $status = $response->getStatusCode();
        if ($status === 401 || $status === 403) {
            return TestResult::fail('Token recusado pela Apify.');
        }
        $data = json_decode((string) $response->getBody(), true)['data'] ?? null;
        if ($status !== 200 || !is_array($data)) {
            return TestResult::fail("A Apify respondeu {$status}. Tente de novo em instantes.");
        }

        $used = $data['current']['monthlyUsageUsd'] ?? null;
        if (!is_numeric($used)) {
            return TestResult::ok('Token válido. A Apify não informou o gasto do mês.');
        }
        $cap = (float) $this->cards->value('coleta', 'teto_usd');
        $money = static fn (float $v) => 'US$ ' . number_format($v, 2, ',', '.');
        $message = sprintf(
            'Token válido. Gasto no ciclo: %s. Sobra até o seu teto de %s: %s.',
            $money((float) $used),
            $money($cap),
            $money(max(0.0, $cap - (float) $used)),
        );
        $accountLimit = $data['limits']['maxMonthlyUsageUsd'] ?? null;
        if (is_numeric($accountLimit)) {
            $message .= ' Limite da conta: ' . $money((float) $accountLimit) . '.';
        }

        return TestResult::ok($message);
    }
}
