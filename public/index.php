<?php

declare(strict_types=1);

use App\Core\Kernel;
use App\Core\Request;
use App\Core\Router;
use App\Core\Session;
use App\Core\View;
use App\Setup\Updater;

// Ainda não instalado: leva à instalação pelo navegador.
if (!is_file(dirname(__DIR__) . '/vendor/autoload.php') || !is_file(dirname(__DIR__) . '/.env')) {
    require dirname(__DIR__) . '/app/Core/Router.php';
    require dirname(__DIR__) . '/app/Core/Request.php';
    $uri = (string) (parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/');
    [$prefix] = Request::splitBase($uri, (string) ($_SERVER['SCRIPT_NAME'] ?? '/index.php'));
    header('Location: ' . $prefix . '/instalar.php', true, 302);
    exit;
}

// Depois de um "Update from Remote": dependências e tabelas entram sozinhas.
require dirname(__DIR__) . '/app/Setup/Dependencies.php';
require dirname(__DIR__) . '/app/Setup/Updater.php';
Updater::dependencies(dirname(__DIR__));

/** @var App\Core\Container $container */
$container = require dirname(__DIR__) . '/app/bootstrap.php';
try {
    Updater::database(BASE_PATH, static fn () => $container->get(PDO::class));
} catch (Throwable $e) {
    error_log('Atualização do banco falhou: ' . $e);
}
$config = $container->get('config');

$request = Request::fromGlobals();
View::configure(BASE_PATH . '/app/Views', $request->basePath);
Session::start($request->isHttps(), BASE_PATH . '/storage/sessions', $config['sessao_duracao_segundos'], $request->basePath . '/');

$router = new Router();
(require BASE_PATH . '/config/routes.php')($router);

(new Kernel($container, $router))->handle($request)->send();
