<?php

declare(strict_types=1);

namespace App\Services\Connection;

/** Botão Testar de um cartão: usa o que está salvo e diz na hora se funciona. */
interface ConnectionTest
{
    /** @param string $userEmail e-mail de quem está logado (destino do e-mail de teste) */
    public function test(string $userEmail): TestResult;
}
