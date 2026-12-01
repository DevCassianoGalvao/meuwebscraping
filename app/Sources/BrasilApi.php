<?php

declare(strict_types=1);

namespace App\Sources;

use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\TransferException;
use RuntimeException;

/** Cadastro público do CNPJ pela BrasilAPI (grátis, sem chave). */
final class BrasilApi
{
    public function __construct(private readonly ClientInterface $http)
    {
    }

    /**
     * @return array<string,mixed>|null null quando o CNPJ não existe
     * @throws RuntimeException falha passageira
     */
    public function cnpj(string $cnpj): ?array
    {
        try {
            $response = $this->http->request('GET', 'https://brasilapi.com.br/api/cnpj/v1/' . rawurlencode($cnpj), ['timeout' => 12, 'http_errors' => false]);
        } catch (TransferException) {
            throw new RuntimeException('Não consegui falar com a BrasilAPI.');
        }
        $status = $response->getStatusCode();
        if ($status === 404 || $status === 400) {
            return null;
        }
        if ($status !== 200) {
            throw new RuntimeException("A BrasilAPI respondeu {$status}.");
        }
        $data = json_decode((string) $response->getBody(), true);

        return is_array($data) ? $data : null;
    }
}
