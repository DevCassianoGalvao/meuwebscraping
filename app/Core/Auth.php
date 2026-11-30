<?php

declare(strict_types=1);

namespace App\Core;

use App\Repositories\UserRepository;

/** Login único: um usuário, sessão PHP, senha com password_hash. */
final class Auth
{
    private const SESSION_KEY = 'user_id';

    private static ?string $dummyHash = null;

    public function __construct(private readonly UserRepository $users)
    {
    }

    public function attempt(string $email, string $password): bool
    {
        $user = $this->users->findByEmail($email);

        if ($user === null) {
            // Gasta o mesmo tempo de uma senha errada, para não revelar se o e-mail existe.
            password_verify($password, self::dummyHash());

            return false;
        }

        if (!password_verify($password, $user['password_hash'])) {
            return false;
        }

        if (password_needs_rehash($user['password_hash'], self::algorithm())) {
            $this->users->updatePassword((int) $user['id'], self::hash($password));
        }

        Session::regenerate();
        Csrf::rotate();
        $_SESSION[self::SESSION_KEY] = (int) $user['id'];
        $this->users->touchLogin((int) $user['id']);

        return true;
    }

    public function logout(): void
    {
        Session::destroy();
    }

    public static function check(): bool
    {
        return isset($_SESSION[self::SESSION_KEY]) && is_int($_SESSION[self::SESSION_KEY]);
    }

    public static function id(): ?int
    {
        return self::check() ? $_SESSION[self::SESSION_KEY] : null;
    }

    public static function hash(string $password): string
    {
        return password_hash($password, self::algorithm());
    }

    public static function algorithm(): string
    {
        return defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT;
    }

    private static function dummyHash(): string
    {
        return self::$dummyHash ??= password_hash('senha-que-nao-existe', self::algorithm());
    }
}
