<?php

declare(strict_types=1);

namespace App\Core;

use Throwable;

/** Recebe a requisição, aplica CSRF e middlewares e chama o controller da rota. */
final class Kernel
{
    private const UNSAFE_METHODS = ['POST', 'PUT', 'PATCH', 'DELETE'];

    public function __construct(
        private readonly Container $container,
        private readonly Router $router,
    ) {
    }

    private bool $json = false;

    public function handle(Request $request): Response
    {
        $this->json = $request->wantsJson();

        try {
            $match = $this->router->match($request->method, $request->path);

            if ($match['status'] === 404) {
                return $this->error(404, 'Página não encontrada.');
            }
            if ($match['status'] === 405) {
                $response = $this->error(405, 'Método não permitido.');
                $response->headers['Allow'] = implode(', ', $match['allowed']);

                return $response;
            }

            $options = $match['options'];

            if (in_array($request->method, self::UNSAFE_METHODS, true)
                && ($options['csrf'] ?? true)
                && !Csrf::validate($request->input('_csrf') ?? $request->header('X-CSRF-Token'))
            ) {
                // 403, não 419: o Apache troca status fora do padrão HTTP por 500.
                return $this->error(403, 'Sessão expirada. Recarregue a página e tente de novo.');
            }

            $middleware = $options['middleware'] ?? [];
            if (in_array('auth', $middleware, true) && !Auth::check()) {
                return $this->json
                    ? $this->error(401, 'Sua sessão terminou. Entre de novo.')
                    : Response::redirect('/login');
            }
            if (in_array('guest', $middleware, true) && Auth::check()) {
                return Response::redirect('/');
            }

            [$class, $method] = $match['handler'];
            $controller = new $class($this->container);

            return $controller->{$method}($request, $match['params']);
        } catch (Throwable $e) {
            error_log((string) $e);
            $detail = $this->container->get('debug')
                ? get_class($e) . ': ' . $e->getMessage() . ' em ' . $e->getFile() . ':' . $e->getLine()
                : 'Erro interno. O detalhe ficou em storage/logs.';

            return $this->error(500, $detail);
        }
    }

    private function error(int $status, string $message): Response
    {
        if ($this->json) {
            return Response::json(['erro' => $message], $status);
        }

        $html = View::render('erro', ['status' => $status, 'mensagem' => $message], 'layouts/guest');

        return Response::html($html, $status);
    }
}
