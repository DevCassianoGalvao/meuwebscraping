<?php

declare(strict_types=1);

namespace App\Core;

final class Session
{
    /**
     * Sessões ficam em storage/sessions: em hospedagem compartilhada o /tmp é comum
     * a vários sites e a limpeza de outro site pode derrubar o seu login.
     */
    public static function start(bool $https, string $savePath, int $lifetime, string $cookiePath = '/'): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        if (!is_dir($savePath)) {
            mkdir($savePath, 0700, true);
        }

        session_save_path($savePath);
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.gc_maxlifetime', (string) $lifetime);
        session_name('mws_sessao');
        session_set_cookie_params([
            'lifetime' => $lifetime,
            // Em subpasta, o cookie não é enviado ao resto do site.
            'path' => $cookiePath,
            'secure' => $https,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }

    public static function regenerate(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
    }

    public static function destroy(): void
    {
        $_SESSION = [];
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return;
        }
        $p = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires' => time() - 42000,
            'path' => $p['path'],
            'domain' => $p['domain'],
            'secure' => $p['secure'],
            'httponly' => $p['httponly'],
            'samesite' => $p['samesite'],
        ]);
        session_destroy();
    }

    /** Lê e apaga (sem $value) ou grava (com $value) uma mensagem de uso único. */
    public static function flash(string $key, ?string $value = null): ?string
    {
        if ($value !== null) {
            $_SESSION['_flash'][$key] = $value;

            return $value;
        }
        $stored = $_SESSION['_flash'][$key] ?? null;
        unset($_SESSION['_flash'][$key]);

        return is_string($stored) ? $stored : null;
    }
}
