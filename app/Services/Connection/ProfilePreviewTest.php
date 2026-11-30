<?php

declare(strict_types=1);

namespace App\Services\Connection;

use App\Services\SettingsCards;

/** "Prévia" do cartão Seu perfil: como uma mensagem sai com os dados salvos. */
final class ProfilePreviewTest implements ConnectionTest
{
    public function __construct(private readonly SettingsCards $cards)
    {
    }

    public function test(string $userEmail): TestResult
    {
        $name = trim((string) $this->cards->value('perfil', 'nome'));
        if ($name === '') {
            return TestResult::fail('Preencha o seu nome.');
        }
        $signature = trim((string) $this->cards->value('perfil', 'assinatura'));

        return TestResult::ok(
            "Oi! Sou {$name}. Vi sua empresa no Google e tive uma ideia. Faz sentido eu te mandar 2 exemplos?"
            . ($signature === '' ? '' : "\n\n{$signature}")
        );
    }
}
