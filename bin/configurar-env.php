<?php

declare(strict_types=1);

// Cria o .env perguntando os dados do banco, testa a conexão e gera a APP_KEY.
// Se o .env já existe, só confere a conexão (a APP_KEY nunca é trocada).
use App\Setup\EnvFile;

if (PHP_SAPI !== 'cli') {
    exit(1);
}

$base = dirname(__DIR__);
require $base . '/vendor/autoload.php';
$file = $base . '/.env';

if (is_file($file)) {
    $values = Dotenv\Dotenv::createArrayBacked($base)->load() + ['DB_HOST' => 'localhost', 'DB_PORT' => '3306', 'DB_PASSWORD' => ''];
    $error = EnvFile::connectionError($values);
    if ($error !== null || empty($values['APP_KEY'])) {
        fwrite(STDERR, 'O .env existe, mas ' . ($error !== null ? "a conexão falhou: {$error}" : 'está sem APP_KEY (rode bin/gerar-app-key.php).') . "\n");
        fwrite(STDERR, "Corrija o arquivo .env e rode de novo.\n");
        exit(1);
    }
    echo ".env já existe e a conexão com o banco funciona.\n";
    exit(0);
}

$hidden = DIRECTORY_SEPARATOR === '/' && function_exists('shell_exec') && stream_isatty(STDIN);
$ask = static function (string $prompt, string $default = '', bool $secret = false) use ($hidden): string {
    if ($secret && $hidden) {
        shell_exec('stty -echo');
    }
    echo $prompt . ($default !== '' ? " [{$default}]" : '') . ': ';
    $line = fgets(STDIN);
    if ($secret && $hidden) {
        shell_exec('stty echo');
        echo "\n";
    }
    if ($line === false) {
        fwrite(STDERR, "\nEntrada encerrada.\n");
        exit(1);
    }
    $line = rtrim($line, "\r\n");

    return $line === '' ? $default : $line;
};

echo "Use os dados criados em cPanel > Banco de Dados MySQL (nome e usuário têm o prefixo da conta).\n";
for ($attempt = 1; ; $attempt++) {
    $values = [
        'DB_HOST' => trim($ask('Servidor do banco', 'localhost')),
        'DB_PORT' => trim($ask('Porta', '3306')),
        'DB_DATABASE' => trim($ask('Nome do banco')),
        'DB_USERNAME' => trim($ask('Usuário do banco')),
        'DB_PASSWORD' => $ask('Senha do banco (não aparece na tela)', '', true),
    ];
    $error = EnvFile::connectionError($values);
    if ($error === null) {
        break;
    }
    fwrite(STDERR, "Não conectou: {$error}\n");
    if ($attempt >= 3) {
        exit(1);
    }
}

try {
    EnvFile::write($base, $values);
} catch (RuntimeException $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}
echo ".env criado, com APP_KEY nova.\n";
