<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Services\Crypto;
use App\Services\McpTokens;
use App\Services\Settings;
use App\Services\SettingsCards;
use PHPUnit\Framework\TestCase;

/** Monta os cartões de Configurações reais (config/settings.php) sobre repositórios em memória. */
abstract class SettingsTestCase extends TestCase
{
    protected InMemorySettingsRepository $repo;
    protected InMemoryAuditLog $audit;
    protected Settings $settings;
    protected McpTokens $tokens;
    protected SettingsCards $cards;

    protected function setUp(): void
    {
        $this->repo = new InMemorySettingsRepository();
        $this->audit = new InMemoryAuditLog();
        $this->settings = new Settings($this->repo, Crypto::fromAppKey(Crypto::generateAppKey()));
        $this->tokens = new McpTokens(new InMemoryMcpTokens(), $this->audit);
        $this->cards = new SettingsCards(
            $this->settings,
            $this->audit,
            $this->tokens,
            require dirname(__DIR__, 2) . '/config/settings.php',
        );
    }

    /** @return array<string,mixed> */
    protected function cardState(string $id): array
    {
        foreach ($this->cards->state() as $card) {
            if ($card['id'] === $id) {
                return $card;
            }
        }
        self::fail("Cartão {$id} não existe");
    }
}
