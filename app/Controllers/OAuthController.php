<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Mcp\OAuth;

/** Pontos de OAuth usados pelo Claude para entrar no conector MCP. */
final class OAuthController extends Controller
{
    public const RETURN_KEY = 'voltar_para';

    public function resourceMetadata(Request $request): Response
    {
        return $this->open(OAuth::resourceMetadata($this->base($request)));
    }

    public function serverMetadata(Request $request): Response
    {
        return $this->open(OAuth::serverMetadata($this->base($request)));
    }

    public function jwks(Request $request): Response
    {
        return $this->open(['keys' => []]);
    }

    public function preflight(Request $request): Response
    {
        return new Response('', 204, $this->cors());
    }

    public function register(Request $request): Response
    {
        [$status, $data] = $this->container->get(OAuth::class)->register($request->all());

        return $this->open($data, $status);
    }

    public function token(Request $request): Response
    {
        [$status, $data] = $this->container->get(OAuth::class)->token($request->all());

        return $this->open($data, $status);
    }

    /** Tela "Permitir acesso?". Precisa de você logado; sem login, volta para cá depois dele. */
    public function authorize(Request $request): Response
    {
        $query = $request->queryAll();
        if (!Auth::check()) {
            $_SESSION[self::RETURN_KEY] = '/oauth/authorize?' . http_build_query($query);

            return $this->redirect('/login');
        }
        $check = $this->container->get(OAuth::class)->checkAuthorization($query);
        if (is_string($check)) {
            return $this->view('erro', ['status' => 400, 'mensagem' => $check], 400, 'layouts/guest');
        }

        $response = $this->view('autorizar', [
            'titulo' => 'Permitir acesso',
            'cliente' => $check['cliente']['nome'],
            'destino' => (string) parse_url($check['redirect_uri'], PHP_URL_HOST),
            'campos' => array_intersect_key($query, array_flip(['client_id', 'redirect_uri', 'response_type', 'code_challenge', 'code_challenge_method', 'state'])),
        ], 200, 'layouts/guest');
        // O formulário termina redirecionando para o Claude: a política precisa permitir esse destino.
        $response->headers['Content-Security-Policy'] = "default-src 'self'; script-src 'self' 'unsafe-eval'; style-src 'self' 'unsafe-inline'; "
            . "img-src 'self' data:; frame-ancestors 'none'; base-uri 'self'; "
            . "form-action 'self' https://claude.ai https://claude.com http://localhost:* http://127.0.0.1:*";

        return $response;
    }

    public function decide(Request $request): Response
    {
        $oauth = $this->container->get(OAuth::class);
        $check = $oauth->checkAuthorization($request->all());
        if (is_string($check)) {
            return $this->view('erro', ['status' => 400, 'mensagem' => $check], 400, 'layouts/guest');
        }
        $target = $oauth->approve($check, $this->base($request), $request->input('decisao') === 'permitir');

        return new Response('', 303, ['Location' => $target]);
    }

    private function base(Request $request): string
    {
        return ($request->isHttps() ? 'https' : 'http') . '://' . $request->host() . $request->basePath;
    }

    /** @return array<string,string> */
    private function cors(): array
    {
        return [
            'Access-Control-Allow-Origin' => '*',
            'Access-Control-Allow-Methods' => 'GET, POST, OPTIONS',
            'Access-Control-Allow-Headers' => 'Authorization, Content-Type, Mcp-Protocol-Version',
        ];
    }

    /** @param array<string,mixed> $data */
    private function open(array $data, int $status = 200): Response
    {
        $response = Response::json($data, $status);
        $response->headers += $this->cors();

        return $response;
    }
}
