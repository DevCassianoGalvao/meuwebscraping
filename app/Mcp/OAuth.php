<?php

declare(strict_types=1);

namespace App\Mcp;

use App\Repositories\AuditLogRepository;

/**
 * OAuth 2.1 mínimo para o conector (para contas do Claude sem cabeçalho fixo): registro dinâmico,
 * código com PKCE e renovação. Quem autoriza é você, logado no painel.
 */
final class OAuth
{
    private const ACCESS_TTL = 7 * 86400;
    private const REFRESH_TTL = 180 * 86400;
    private const MAX_CLIENTS = 50;

    public function __construct(
        private readonly McpRepository $repository,
        private readonly AuditLogRepository $audit,
    ) {
    }

    /** Só o Claude e programas rodando no seu computador (MCP Inspector, Claude Code). */
    public static function allowedRedirect(string $uri): bool
    {
        $parts = parse_url($uri);
        if ($parts === false || isset($parts['fragment']) || isset($parts['user']) || strlen($uri) > 500) {
            return false;
        }
        $scheme = $parts['scheme'] ?? '';
        $host = strtolower($parts['host'] ?? '');

        return ($scheme === 'https' && in_array($host, ['claude.ai', 'claude.com'], true))
            || ($scheme === 'http' && in_array($host, ['localhost', '127.0.0.1'], true));
    }

    /** @return array<string,mixed> */
    public static function resourceMetadata(string $base): array
    {
        return [
            'resource' => "{$base}/mcp",
            'authorization_servers' => [$base],
            'bearer_methods_supported' => ['header'],
            'scopes_supported' => ['mcp'],
            'resource_name' => 'Meu Web Scraping',
        ];
    }

    /** @return array<string,mixed> */
    public static function serverMetadata(string $base): array
    {
        return [
            'issuer' => $base,
            'authorization_endpoint' => "{$base}/oauth/authorize",
            'token_endpoint' => "{$base}/oauth/token",
            'registration_endpoint' => "{$base}/oauth/register",
            'response_types_supported' => ['code'],
            'response_modes_supported' => ['query'],
            'grant_types_supported' => ['authorization_code', 'refresh_token'],
            'code_challenge_methods_supported' => ['S256'],
            'token_endpoint_auth_methods_supported' => ['none'],
            'scopes_supported' => ['mcp'],
            'authorization_response_iss_parameter_supported' => true,
            // Exigidos por quem lê este documento como OpenID Connect.
            'jwks_uri' => "{$base}/oauth/jwks",
            'subject_types_supported' => ['public'],
            'id_token_signing_alg_values_supported' => ['RS256'],
        ];
    }

    /**
     * @param array<mixed> $body
     * @return array{0:int, 1:array<string,mixed>}
     */
    public function register(array $body): array
    {
        $uris = $body['redirect_uris'] ?? null;
        if (!is_array($uris) || $uris === [] || count($uris) > 10) {
            return [400, ['error' => 'invalid_redirect_uri', 'error_description' => 'redirect_uris é obrigatório.']];
        }
        foreach ($uris as $uri) {
            if (!is_string($uri) || !self::allowedRedirect($uri)) {
                return [400, ['error' => 'invalid_redirect_uri', 'error_description' => 'Endereço de retorno não permitido.']];
            }
        }
        if ($this->repository->clientCount() >= self::MAX_CLIENTS) {
            return [429, ['error' => 'temporarily_unavailable', 'error_description' => 'Muitos registros. Tente amanhã.']];
        }
        $name = mb_substr(trim(is_string($body['client_name'] ?? null) ? $body['client_name'] : 'Cliente MCP'), 0, 120) ?: 'Cliente MCP';
        $clientId = 'mws-' . bin2hex(random_bytes(16));
        $this->repository->addClient($clientId, $name, array_values($uris));

        return [201, [
            'client_id' => $clientId,
            'client_name' => $name,
            'redirect_uris' => array_values($uris),
            'token_endpoint_auth_method' => 'none',
            'grant_types' => ['authorization_code', 'refresh_token'],
            'response_types' => ['code'],
        ]];
    }

    /**
     * @param array<mixed> $query
     * @return array{cliente:array<string,mixed>, redirect_uri:string, challenge:string, state:string}|string
     *         dados do pedido, ou a mensagem de erro (que nunca é redirecionada)
     */
    public function checkAuthorization(array $query): array|string
    {
        $get = static fn (string $k) => is_string($query[$k] ?? null) ? $query[$k] : '';
        $client = $this->repository->client($get('client_id'));
        if ($client === null) {
            return 'Pedido de acesso de um aplicativo desconhecido. Remova o conector no Claude e adicione de novo.';
        }
        $redirect = $get('redirect_uri');
        if (!in_array($redirect, $client['redirect_uris'], true) || !self::allowedRedirect($redirect)) {
            return 'Endereço de retorno não confere com o registrado.';
        }
        if ($get('response_type') !== 'code' || $get('code_challenge_method') !== 'S256'
            || !preg_match('/^[A-Za-z0-9_-]{43,128}$/', $get('code_challenge'))) {
            return 'Pedido de acesso incompleto (é obrigatório código com PKCE S256).';
        }

        return ['cliente' => $client, 'redirect_uri' => $redirect, 'challenge' => $get('code_challenge'), 'state' => mb_substr($get('state'), 0, 1000)];
    }

    /**
     * @param array{cliente:array<string,mixed>, redirect_uri:string, challenge:string, state:string} $request
     * @return string para onde mandar o navegador
     */
    public function approve(array $request, string $issuer, bool $allow): string
    {
        $params = ['iss' => $issuer] + ($request['state'] === '' ? [] : ['state' => $request['state']]);
        if ($allow) {
            $code = bin2hex(random_bytes(32));
            $this->repository->addCode($code, $request['cliente']['client_id'], $request['redirect_uri'], $request['challenge']);
            $params = ['code' => $code] + $params;
            $this->audit->add('painel', 'mcp.autorizar', ['cliente' => $request['cliente']['nome']], 'ok');
        } else {
            $params = ['error' => 'access_denied'] + $params;
        }

        return $request['redirect_uri'] . (str_contains($request['redirect_uri'], '?') ? '&' : '?') . http_build_query($params);
    }

    /**
     * @param array<mixed> $body
     * @return array{0:int, 1:array<string,mixed>}
     */
    public function token(array $body): array
    {
        $get = static fn (string $k) => is_string($body[$k] ?? null) ? $body[$k] : '';
        $invalid = static fn (string $why) => [400, ['error' => 'invalid_grant', 'error_description' => $why]];

        if ($get('grant_type') === 'authorization_code') {
            $code = $this->repository->takeCode($get('code'));
            if ($code === null) {
                return $invalid('Código inválido ou vencido.');
            }
            $challenge = rtrim(strtr(base64_encode(hash('sha256', $get('code_verifier'), true)), '+/', '-_'), '=');
            if (!hash_equals($code['code_challenge'], $challenge)
                || $code['client_id'] !== $get('client_id') || $code['redirect_uri'] !== $get('redirect_uri')) {
                return $invalid('O código não confere com o pedido.');
            }

            return [200, $this->tokens($code['client_id'])];
        }

        if ($get('grant_type') === 'refresh_token') {
            $client = $this->repository->consumeRefresh($get('refresh_token'));
            if ($client === null || ($get('client_id') !== '' && $get('client_id') !== $client)) {
                return $invalid('Renovação inválida. Conecte de novo.');
            }

            return [200, $this->tokens($client)];
        }

        return [400, ['error' => 'unsupported_grant_type']];
    }

    /** @return array<string,mixed> */
    private function tokens(string $clientId): array
    {
        return [
            'access_token' => $this->repository->issue('acesso', $clientId, self::ACCESS_TTL),
            'token_type' => 'Bearer',
            'expires_in' => self::ACCESS_TTL,
            'refresh_token' => $this->repository->issue('renovar', $clientId, self::REFRESH_TTL),
            'scope' => 'mcp',
        ];
    }
}
