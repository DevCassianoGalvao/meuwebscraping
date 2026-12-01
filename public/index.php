<?php

declare(strict_types=1);

use App\Core\Kernel;
use App\Core\Request;
use App\Core\Router;
use App\Core\Session;
use App\Core\View;

/** @var App\Core\Container $container */
$container = require dirname(__DIR__) . '/app/bootstrap.php';
$config = $container->get('config');

$request = Request::fromGlobals();
View::configure(BASE_PATH . '/app/Views', $request->basePath);
Session::start($request->isHttps(), BASE_PATH . '/storage/sessions', $config['sessao_duracao_segundos'], $request->basePath . '/');

$router = new Router();
(require BASE_PATH . '/config/routes.php')($router);

(new Kernel($container, $router))->handle($request)->send();
