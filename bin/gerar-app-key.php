<?php

declare(strict_types=1);

// Gera a APP_KEY e grava no .env (se a linha estiver vazia).
//   php bin/gerar-app-key.php            grava se APP_KEY estiver vazia
//   php bin/gerar-app-key.php --force    troca a chave existente (as chaves salvas ficam ilegíveis!)
use App\Services\Crypto;

if (PHP_SAPI !== 'cli') {
    exit(1);
}

require dirname(__DIR__) . '/vendor/autoload.php';

$key = Crypto::generateAppKey();
$envFile = dirname(__DIR__) . '/.env';
$force = in_array('--force', $argv, true);

if (!is_file($envFile)) {
    echo "APP_KEY={$key}\n";
    fwrite(STDERR, "O .env não existe. Copie .env.example para .env e rode de novo, ou cole a linha acima nele.\n");
    exit(0);
}

$env = (string) file_get_contents($envFile);

if (preg_match('/^APP_KEY=(.*)$/m', $env, $m) && trim($m[1]) !== '' && !$force) {
    fwrite(STDERR, "A APP_KEY já está definida. Trocar deixa ilegíveis as chaves salvas em Configurações.\n");
    fwrite(STDERR, "Use --force só se tiver certeza.\n");
    exit(1);
}

$env = preg_match('/^APP_KEY=.*$/m', $env)
    ? (string) preg_replace('/^APP_KEY=.*$/m', 'APP_KEY=' . $key, $env)
    : rtrim($env) . "\nAPP_KEY={$key}\n";

file_put_contents($envFile, $env);
echo "APP_KEY gravada no .env.\n";
