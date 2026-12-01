<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Services\LoginThrottle;

final class AuthController extends Controller
{
    public function showLogin(Request $request): Response
    {
        return $this->form();
    }

    public function login(Request $request): Response
    {
        $email = mb_strtolower(trim((string) $request->input('email', '')));
        $password = (string) $request->input('senha', '');

        /** @var LoginThrottle $throttle */
        $throttle = $this->container->get(LoginThrottle::class);
        if ($throttle->tooManyAttempts($request->ip())) {
            $minutes = $throttle->windowMinutes();

            return $this->form($email, "Muitas tentativas. Tente de novo em {$minutes} minutos.", 429);
        }

        /** @var Auth $auth */
        $auth = $this->container->get(Auth::class);
        $ok = $email !== '' && $password !== '' && $auth->attempt($email, $password);
        $throttle->record($request->ip(), $email, $ok);

        if (!$ok) {
            return $this->form($email, 'E-mail ou senha incorretos.', 422);
        }

        // Veio de um pedido de autorização do conector: volta para ele. Só caminho interno conhecido.
        $return = $_SESSION[OAuthController::RETURN_KEY] ?? '';
        unset($_SESSION[OAuthController::RETURN_KEY]);

        return $this->redirect(is_string($return) && str_starts_with($return, '/oauth/authorize?') ? $return : '/');
    }

    public function logout(Request $request): Response
    {
        $this->container->get(Auth::class)->logout();

        return $this->redirect('/login');
    }

    private function form(string $email = '', ?string $error = null, int $status = 200): Response
    {
        return $this->view('auth/login', ['email' => $email, 'erro' => $error], $status, 'layouts/guest');
    }
}
