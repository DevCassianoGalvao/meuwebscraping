<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\CollectionRepository;
use App\Services\Jobs\JobQueue;

/**
 * Webhook da Apify, validado por segredo na URL. O corpo não é fonte de verdade:
 * só diz qual run consultar, e o worker busca a situação na própria Apify.
 */
final class ApifyWebhook
{
    private const SECRET = 'apify.webhook_secret';

    public function __construct(
        private readonly SettingsCards $cards,
        private readonly Settings $settings,
        private readonly CollectionRepository $collection,
        private readonly JobQueue $queue,
    ) {
    }

    /** URL a registrar no run, ou null quando não há endereço público HTTPS (só polling). */
    public function url(): ?string
    {
        $base = rtrim((string) $this->cards->value('coleta', 'url_publica'), '/');
        if (!str_starts_with($base, 'https://')) {
            return null;
        }
        $secret = $this->settings->get(self::SECRET);
        if ($secret === null) {
            $secret = bin2hex(random_bytes(24));
            $this->settings->set(self::SECRET, $secret, secret: true);
        }

        return "{$base}/webhooks/apify.php?token={$secret}";
    }

    /** @return int código HTTP da resposta */
    public function receive(string $token, string $body): int
    {
        $secret = (string) $this->settings->get(self::SECRET, '');
        if ($secret === '' || !hash_equals($secret, $token)) {
            return 403;
        }
        $data = json_decode($body, true);
        $runId = $data['resource']['id'] ?? $data['eventData']['actorRunId'] ?? null;
        if (!is_string($runId) || $runId === '') {
            return 400;
        }
        $run = $this->collection->runByApifyId($runId);
        if ($run !== null && $run['finalizado_em'] === null) {
            $this->queue->push('apify.poll', ['apify_run_id' => (int) $run['id'], 'webhook' => true], 0, 1);
        }

        return 200;
    }
}
