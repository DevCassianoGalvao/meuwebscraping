<?php

declare(strict_types=1);

// Cria o único usuário do sistema ou redefine a senha dele.
//   php bin/criar-usuario.php voce@dominio.com.br
//   php bin/criar-usuario.php voce@dominio.com.br --redefinir
use App\Core\Auth;
use App\Repositories\UserRepository;

if (PHP_SAPI !== 'cli') {
    exit(1);
}

/** @var App\Core\Container $container */
$container = require dirname(__DIR__) . '/app/bootstrap.php';

$email = mb_strtolower(trim((string) ($argv[1] ?? '')));
$reset = in_array('--redefinir', $argv, true);

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "Uso: php bin/criar-usuario.php voce@dominio.com.br [--redefinir]\n");
    exit(1);
}

/** @var UserRepository $users */
$users = $container->get(UserRepository::class);
$existing = $users->findByEmail($email);

if ($existing !== null && !$reset) {
    fwrite(STDERR, "Esse usuário já existe. Para trocar a senha, use --redefinir.\n");
    exit(1);
}
if ($existing === null && $users->count() > 0) {
    fwrite(STDERR, "Já existe um usuário cadastrado. O sistema é de login único.\n");
    exit(1);
}

// Checado uma vez, antes de qualquer leitura: depois do fgets o PHP perde o buffer ao testar o TTY.
$hidden = DIRECTORY_SEPARATOR === '/' && function_exists('shell_exec') && stream_isatty(STDIN);

$readSecret = static function (string $prompt) use ($hidden): string {
    if ($hidden) {
        shell_exec('stty -echo');
    }
    echo $prompt;
    $value = fgets(STDIN);
    if ($hidden) {
        shell_exec('stty echo');
        echo "\n";
    }

    return rtrim((string) $value, "\r\n");
};

$password = $readSecret('Senha (mínimo 12 caracteres): ');
if (mb_strlen($password) < 12) {
    fwrite(STDERR, "Senha curta demais.\n");
    exit(1);
}
if ($readSecret('Repita a senha: ') !== $password) {
    fwrite(STDERR, "As senhas não conferem.\n");
    exit(1);
}

if ($existing !== null) {
    $users->updatePassword((int) $existing['id'], Auth::hash($password));
    echo "Senha redefinida para {$email}.\n";
} else {
    $users->create($email, Auth::hash($password));
    echo "Usuário {$email} criado.\n";
}
