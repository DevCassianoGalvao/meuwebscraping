<?php

declare(strict_types=1);

namespace App\Sources;

use App\Services\SettingsCards;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\TransferException;
use RuntimeException;

/** Business Discovery da Meta: grátis, só para contas profissionais. */
final class MetaInstagram
{
    // Sem versão no caminho: a Meta usa a versão padrão do seu app.
    private const BASE = 'https://graph.facebook.com/';

    public function __construct(
        private readonly ClientInterface $http,
        private readonly SettingsCards $cards,
    ) {
    }

    public function configured(): bool
    {
        return (string) $this->cards->value('instagram', 'meta_token') !== ''
            && (string) $this->cards->value('instagram', 'conta_id') !== '';
    }

    /**
     * @return InstagramProfile|null null quando a Meta não entrega este perfil (conta pessoal, inexistente
     *                               ou token recusado): quem chama usa a reserva
     * @throws RuntimeException falha passageira, vale tentar de novo
     */
    public function fetch(string $handle): ?InstagramProfile
    {
        // O @ entra na consulta: só os caracteres que o Instagram permite.
        if (!preg_match('/^[a-z0-9._]{1,30}$/', $handle)) {
            return null;
        }
        $fields = "business_discovery.username({$handle}){username,name,biography,website,followers_count,media_count,media.limit(5){timestamp}}";
        try {
            $response = $this->http->request('GET', self::BASE . rawurlencode((string) $this->cards->value('instagram', 'conta_id')), [
                'headers' => ['Authorization' => 'Bearer ' . $this->cards->value('instagram', 'meta_token')],
                'query' => ['fields' => $fields],
                'timeout' => 12,
            ]);
        } catch (TransferException) {
            throw new RuntimeException('Não consegui falar com a Meta.');
        }
        $status = $response->getStatusCode();
        $body = json_decode((string) $response->getBody(), true);
        // 4, 17, 32 e 613: limite de chamadas.
        if ($status >= 500 || $status === 429 || in_array($body['error']['code'] ?? null, [4, 17, 32, 613], true)) {
            throw new RuntimeException('A Meta pediu para esperar (limite ou instabilidade).');
        }
        $found = $body['business_discovery'] ?? null;

        return $status === 200 && is_array($found) ? InstagramProfile::fromMeta($found) : null;
    }
}
