<?php

declare(strict_types=1);

/*
 * Instalação pelo navegador, para hospedagem sem Terminal.
 * Proteções: exige o código gravado em storage/install.key (só quem acessa os arquivos lê) e
 * deixa de existir (404) assim que houver um usuário cadastrado.
 */

use App\Core\Auth;
use App\Core\Database;
use App\Core\Env;
use App\Repositories\UserRepository;
use App\Setup\Dependencies;
use App\Setup\EnvFile;
use App\Setup\Migrator;

$base = dirname(__DIR__);
require $base . '/app/Setup/Dependencies.php';

error_reporting(E_ALL);
ini_set('display_errors', '0');
header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store');
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header("Content-Security-Policy: default-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'self'");

$h = static fn (string $v) => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$input = static fn (string $k, string $default = '') => is_string($_POST[$k] ?? null) ? $_POST[$k] : $default;

$problems = [];
if (PHP_VERSION_ID < 80200) {
    $problems[] = 'O PHP é ' . PHP_VERSION . '. Escolha 8.2 ou maior no cPanel (MultiPHP Manager ou Select PHP Version).';
}
$missing = array_filter(['curl', 'dom', 'json', 'mbstring', 'pdo_mysql', 'sodium', 'zip'], static fn (string $e) => !extension_loaded($e));
if ($missing !== []) {
    $problems[] = 'Ative estas extensões do PHP no cPanel: ' . implode(', ', $missing) . '.';
}
foreach (['storage', 'storage/logs', 'storage/sessions', 'storage/locks'] as $dir) {
    if (!is_dir("{$base}/{$dir}")) {
        @mkdir("{$base}/{$dir}", 0700, true);
    }
}
if (!is_writable("{$base}/storage")) {
    $problems[] = 'A pasta storage precisa de permissão de escrita (755 e dona a sua conta).';
}

$hasEnv = is_file("{$base}/.env");
$errors = [];
$done = false;

if ($problems === []) {
    try {
        if (!Dependencies::ready($base)) {
            Dependencies::install($base);
        }
        require $base . '/vendor/autoload.php';

        // Instalado = .env presente e ao menos um usuário. Daí em diante a página não existe.
        if ($hasEnv) {
            Env::load($base);
            try {
                $pdo = Database::connect();
                $table = $pdo->query("SHOW TABLES LIKE 'users'")->fetchColumn();
                if ($table !== false && (new UserRepository($pdo))->count() > 0) {
                    http_response_code(404);
                    exit('Página não encontrada.');
                }
            } catch (PDOException $e) {
                error_log((string) $e);
                $problems[] = 'O arquivo .env existe, mas a conexão com o banco falhou. Corrija os dados dele (ou apague o arquivo, se a instalação nunca terminou) e recarregue.';
            }
        }
    } catch (RuntimeException $e) {
        $problems[] = $e->getMessage();
    }
}

$keyFile = "{$base}/storage/install.key";
if ($problems === [] && !is_file($keyFile)) {
    if (file_put_contents($keyFile, bin2hex(random_bytes(12)) . "\n") === false) {
        $problems[] = 'Não consegui criar storage/install.key. Confira as permissões.';
    }
}

$db = [
    'DB_HOST' => trim($input('db_host', 'localhost')),
    'DB_PORT' => trim($input('db_port', '3306')),
    'DB_DATABASE' => trim($input('db_name')),
    'DB_USERNAME' => trim($input('db_user')),
    'DB_PASSWORD' => $input('db_pass'),
];
$email = mb_strtolower(trim($input('email')));

if ($problems === [] && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $code = trim((string) file_get_contents($keyFile));
    if (!hash_equals($code, trim($input('codigo')))) {
        $errors[] = 'Código de instalação incorreto. Abra o arquivo storage/install.key e copie o conteúdo.';
        sleep(1);
    } else {
        if (!$hasEnv && ($db['DB_DATABASE'] === '' || $db['DB_USERNAME'] === '')) {
            $errors[] = 'Informe o nome e o usuário do banco.';
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Informe um e-mail válido.';
        }
        $password = $input('senha');
        if (mb_strlen($password) < 12) {
            $errors[] = 'A senha de acesso precisa de pelo menos 12 caracteres.';
        } elseif ($password !== $input('senha2')) {
            $errors[] = 'As duas senhas de acesso não conferem.';
        }
        if ($errors === [] && !$hasEnv && ($error = EnvFile::connectionError($db)) !== null) {
            $errors[] = 'Não consegui conectar ao banco. Confira nome, usuário (com o prefixo da conta), senha e se o usuário foi adicionado ao banco. Detalhe: ' . $error;
        }
        if ($errors === []) {
            try {
                if (!$hasEnv) {
                    EnvFile::write($base, $db);
                    Env::load($base);
                    $hasEnv = true;
                }
                $pdo = Database::connect();
                Migrator::run($pdo, "{$base}/database/migrations");
                $users = new UserRepository($pdo);
                if ($users->count() === 0) {
                    $users->create($email, Auth::hash($password));
                }
                unlink($keyFile);
                $done = true;
            } catch (Throwable $e) {
                error_log((string) $e);
                $errors[] = 'A instalação parou: ' . $e->getMessage();
            }
        }
    }
}

// Caminho do PHP de linha de comando para o cron (no cPanel, o do mesmo número de versão).
$cpanelPhp = '/opt/cpanel/ea-php' . PHP_MAJOR_VERSION . PHP_MINOR_VERSION . '/root/usr/bin/php';
$cronPhp = @is_file($cpanelPhp) ? $cpanelPhp : '/usr/local/bin/php';
$css = 'assets/css/app.css';
?>
<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#07060B">
    <meta name="robots" content="noindex, nofollow">
    <title>Instalação · Meu Web Scraping</title>
    <link rel="icon" href="assets/favicon.svg">
    <link rel="stylesheet" href="<?= $css ?>?v=<?= (int) @filemtime(__DIR__ . '/' . $css) ?>">
</head>
<body>
<main class="mx-auto max-w-xl px-4 py-8">
    <img src="assets/favicon.svg" alt="" class="size-10 rounded-lg">
    <h1 class="mt-4 text-2xl font-semibold">Instalação</h1>

<?php if ($problems !== []): ?>
    <div class="mt-5 space-y-2 rounded-lg border border-danger/30 bg-danger/10 p-4 text-sm" role="alert">
        <?php foreach ($problems as $problem): ?><p><?= $h($problem) ?></p><?php endforeach; ?>
    </div>
    <p class="mt-4"><a class="btn btn-primary" href="instalar.php">Verificar de novo</a></p>

<?php elseif ($done): ?>
    <p class="mt-5 rounded-lg border border-ok/30 bg-ok/10 p-4">Pronto: banco configurado e usuário criado.</p>
    <section class="card mt-5 p-4">
        <h2 class="font-semibold">Falta só o cron</h2>
        <p class="mt-1 text-sm text-muted">No cPanel, abra <b>Cron Jobs</b> e cadastre os dois comandos. Sem eles, a coleta e a rotina da manhã não rodam.</p>
        <p class="mt-4 text-sm">1. A cada minuto <code>(* * * * *)</code></p>
        <textarea class="input mt-1 font-mono !text-xs" rows="3" readonly aria-label="Comando do worker"><?= $h("{$cronPhp} {$base}/cron/worker.php >> {$base}/storage/logs/cron.log 2>&1") ?></textarea>
        <p class="mt-4 text-sm">2. A cada 5 minutos <code>(*/5 * * * *)</code></p>
        <textarea class="input mt-1 font-mono !text-xs" rows="3" readonly aria-label="Comando da rotina"><?= $h("{$cronPhp} {$base}/cron/schedule.php >> {$base}/storage/logs/cron.log 2>&1") ?></textarea>
    </section>
    <p class="mt-4 text-sm text-warn">Guarde uma cópia do arquivo <code>.env</code> da pasta do projeto: sem ele, as chaves salvas no sistema se perdem.</p>
    <p class="mt-5"><a class="btn btn-primary w-full" href="./">Entrar no sistema</a></p>

<?php else: ?>
    <?php if ($errors !== []): ?>
        <div class="mt-5 space-y-2 rounded-lg border border-danger/30 bg-danger/10 p-4 text-sm break-words" role="alert">
            <?php foreach ($errors as $error): ?><p><?= $h($error) ?></p><?php endforeach; ?>
        </div>
    <?php endif; ?>

    <form method="post" action="instalar.php" class="mt-5 space-y-5">
        <section class="card grid gap-3 p-4">
            <h2 class="font-semibold">1. Código de segurança</h2>
            <p class="text-sm text-muted">No <b>Gerenciador de Arquivos</b> do cPanel, abra o arquivo abaixo e cole o conteúdo aqui. Assim só você consegue instalar.</p>
            <p class="font-mono text-xs break-all"><?= $h("{$base}/storage/install.key") ?></p>
            <label class="label">Código<input class="input font-mono" name="codigo" value="<?= $h($input('codigo')) ?>" required autocomplete="off" spellcheck="false"></label>
        </section>

        <?php if ($hasEnv): ?>
            <p class="card p-4 text-sm text-muted">O banco já está configurado no arquivo <code>.env</code>. Falta criar as tabelas e o seu usuário.</p>
        <?php else: ?>
            <section class="card grid gap-3 p-4">
                <h2 class="font-semibold">2. Banco de dados</h2>
                <p class="text-sm text-muted">Criados em <b>Bancos de Dados MySQL</b>. Nome e usuário aparecem com o prefixo da conta.</p>
                <label class="label">Nome do banco<input class="input" name="db_name" value="<?= $h($db['DB_DATABASE']) ?>" placeholder="conta_scrap" required autocomplete="off"></label>
                <label class="label">Usuário do banco<input class="input" name="db_user" value="<?= $h($db['DB_USERNAME']) ?>" placeholder="conta_usuario" required autocomplete="off"></label>
                <label class="label">Senha do banco<input class="input" type="password" name="db_pass" autocomplete="off"></label>
                <details>
                    <summary class="flex min-h-11 items-center text-sm text-muted">Servidor e porta (normalmente não precisa mudar)</summary>
                    <div class="grid grid-cols-[1fr_6rem] gap-3">
                        <label class="label">Servidor<input class="input" name="db_host" value="<?= $h($db['DB_HOST']) ?>"></label>
                        <label class="label">Porta<input class="input" name="db_port" value="<?= $h($db['DB_PORT']) ?>" inputmode="numeric"></label>
                    </div>
                </details>
            </section>
        <?php endif; ?>

        <section class="card grid gap-3 p-4">
            <h2 class="font-semibold"><?= $hasEnv ? '2' : '3' ?>. Seu acesso ao sistema</h2>
            <label class="label">E-mail<input class="input" type="email" name="email" value="<?= $h($email) ?>" required autocomplete="username"></label>
            <label class="label">Senha (mínimo 12 caracteres)<input class="input" type="password" name="senha" minlength="12" required autocomplete="new-password"></label>
            <label class="label">Repita a senha<input class="input" type="password" name="senha2" minlength="12" required autocomplete="new-password"></label>
        </section>

        <button type="submit" class="btn btn-primary w-full">Instalar</button>
    </form>
<?php endif; ?>
</main>
</body>
</html>
