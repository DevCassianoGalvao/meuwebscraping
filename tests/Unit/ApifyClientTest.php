<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Apify\ApifyBudget;
use App\Services\Apify\ApifyClient;
use App\Services\Apify\ApifyException;
use App\Services\Apify\BudgetExceeded;
use App\Services\Apify\SpendLedger;
use App\Sources\FixtureSanitizer;
use App\Sources\GoogleMapsSearch;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Tests\Support\SettingsTestCase;

final class ApifyClientTest extends SettingsTestCase
{
    /** @var array<int, array<string,mixed>> */
    private array $history = [];

    /** @var list<int> */
    private array $sleeps = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->cards->save('coleta', ['apify_token' => 'apify_api_teste']);
    }

    private function client(Response|ConnectException ...$responses): ApifyClient
    {
        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::history($this->history));

        return new ApifyClient(new Client(['handler' => $stack]), $this->settings, function (int $ms): void {
            $this->sleeps[] = $ms;
        });
    }

    private static function json(int $status, array $body): Response
    {
        return new Response($status, [], json_encode($body));
    }

    public function test_inicia_run_com_limite_de_gasto_webhook_e_token_no_cabecalho(): void
    {
        $client = $this->client(self::json(201, ['data' => ['id' => 'run1', 'status' => 'READY']]));

        $run = $client->startRun('compass~crawler-google-places', ['x' => 1], 0.5, 3600, 'https://eu.exemplo/webhooks/apify.php?token=abc');

        self::assertSame('run1', $run['id']);
        $request = $this->history[0]['request'];
        self::assertSame('POST', $request->getMethod());
        self::assertSame('/v2/acts/compass~crawler-google-places/runs', $request->getUri()->getPath());
        self::assertSame('Bearer apify_api_teste', $request->getHeaderLine('Authorization'));
        self::assertStringNotContainsString('apify_api_teste', (string) $request->getUri());
        parse_str($request->getUri()->getQuery(), $query);
        self::assertSame('0.5', $query['maxTotalChargeUsd']);
        $webhooks = json_decode(base64_decode($query['webhooks']), true);
        self::assertSame('https://eu.exemplo/webhooks/apify.php?token=abc', $webhooks[0]['requestUrl']);
        self::assertContains('ACTOR.RUN.SUCCEEDED', $webhooks[0]['eventTypes']);
    }

    public function test_429_repete_com_espera_exponencial_a_partir_de_500ms(): void
    {
        $limit = self::json(429, ['error' => ['message' => 'rate']]);
        $client = $this->client($limit, $limit, $limit, self::json(200, ['data' => ['status' => 'RUNNING']]));

        self::assertSame('RUNNING', $client->getRun('r')['status']);
        self::assertSame([500, 1000, 2000], $this->sleeps);
    }

    public function test_429_persistente_desiste_e_permite_nova_tentativa_depois(): void
    {
        $client = $this->client(...array_fill(0, 5, self::json(429, [])));

        try {
            $client->startRun('a', [], 0.5, 60);
            self::fail('Deveria falhar');
        } catch (ApifyException $e) {
            self::assertTrue($e->retryable);
            self::assertSame(429, $e->status);
        }
        self::assertCount(5, $this->history);
        self::assertSame([500, 1000, 2000, 4000], $this->sleeps);
    }

    public function test_erro_5xx_ou_de_rede_ao_iniciar_run_nao_repete_para_nao_pagar_duas_vezes(): void
    {
        foreach ([self::json(500, []), new ConnectException('timeout', new Request('POST', 'x'))] as $failure) {
            try {
                $this->client($failure)->startRun('a', [], 0.5, 60);
                self::fail('Deveria falhar');
            } catch (ApifyException $e) {
                self::assertFalse($e->retryable);
            }
        }
    }

    public function test_consultas_podem_ser_repetidas_apos_5xx_mas_nao_apos_401(): void
    {
        foreach ([[500, true], [401, false]] as [$status, $retryable]) {
            try {
                $this->client(self::json($status, []))->getRun('r');
                self::fail('Deveria falhar');
            } catch (ApifyException $e) {
                self::assertSame($retryable, $e->retryable);
            }
        }
    }

    public function test_dataset_paginado(): void
    {
        $client = $this->client(self::json(200, [['title' => 'A'], ['title' => 'B']]));

        self::assertCount(2, $client->datasetItems('ds', 100, 100));
        parse_str($this->history[0]['request']->getUri()->getQuery(), $query);
        self::assertSame(['100', '100'], [$query['offset'], $query['limit']]);
    }

    public function test_sem_token_nada_e_chamado(): void
    {
        $this->settings->delete('coleta.apify_token');

        $this->expectException(ApifyException::class);
        $this->client()->getRun('r');
    }

    public function test_teto_usa_o_maior_gasto_conhecido_mais_o_reservado(): void
    {
        $ledger = new class implements SpendLedger {
            public function spentThisMonthUsd(): float
            {
                return 1.00;
            }

            public function committedUsd(): float
            {
                return 0.50;
            }
        };
        $usage = self::json(200, ['data' => ['current' => ['monthlyUsageUsd' => 3.00]]]);

        // 4,50 - (3,00 + 0,50) = 1,00
        $budget = new ApifyBudget($this->client($usage, $usage), $ledger, $this->cards);
        self::assertEqualsWithDelta(1.00, $budget->assertFits(1.00), 0.0001);
        $this->expectException(BudgetExceeded::class);
        $budget->assertFits(1.01);
    }

    public function test_input_do_maps_desliga_dados_pessoais_e_extras_pagos(): void
    {
        $maps = new GoogleMapsSearch(['usd_por_lugar' => 0.004, 'usd_por_inicio' => 0.00005]);
        $input = $maps->input('dentista', GoogleMapsSearch::location('Nova Friburgo', 'RJ', 'Centro'), 20);

        self::assertSame('Centro, Nova Friburgo, RJ, Brasil', $input['locationQuery']);
        self::assertSame(['dentista'], $input['searchStringsArray']);
        self::assertFalse($input['scrapeReviewsPersonalData']);
        self::assertFalse($input['scrapeContacts']);
        self::assertSame(0, $input['maxReviews']);
        self::assertEqualsWithDelta(0.0801, $maps->estimateUsd(20), 0.0001);
        self::assertArrayNotHasKey('reviews', GoogleMapsSearch::minimize(['title' => 'x', 'reviews' => [1]]));
    }

    public function test_fixture_real_e_anonimizada_mantendo_a_estrutura(): void
    {
        $clean = FixtureSanitizer::sanitize([[
            'title' => 'Dra. Fulana', 'phone' => '(22) 99888-7766', 'phoneUnformatted' => '+5522998887766',
            'website' => 'https://www.instagram.com/drafulana', 'placeId' => 'ChIJreal', 'totalScore' => 4.9,
            'categoryName' => 'Dentista', 'ownerEmail' => 'fulana@x.com', 'peopleAlsoSearch' => [['title' => 'Beltrano']],
            'description' => null,
        ]])[0];
        $json = json_encode($clean, JSON_UNESCAPED_UNICODE);

        foreach (['Fulana', 'fulana', '99888', 'ChIJreal', 'Beltrano'] as $secret) {
            self::assertStringNotContainsString($secret, $json);
        }
        self::assertSame(4.9, $clean['totalScore']);
        self::assertSame('Dentista', $clean['categoryName']);
        self::assertSame('https://instagram.com/exemplo1', $clean['website']);
        self::assertSame(['title', 'phone', 'phoneUnformatted', 'website', 'placeId', 'totalScore', 'categoryName', 'ownerEmail', 'peopleAlsoSearch', 'description'], array_keys($clean));
    }
}
