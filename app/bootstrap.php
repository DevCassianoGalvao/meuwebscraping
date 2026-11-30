<?php

declare(strict_types=1);

use App\Core\Auth;
use App\Core\Container;
use App\Core\Database;
use App\Core\Env;
use App\Repositories\LoginAttemptRepository;
use App\Repositories\PdoSettingsRepository;
use App\Repositories\SettingsRepository;
use App\Repositories\UserRepository;
use App\Services\Crypto;
use App\Services\LoginThrottle;
use App\Services\Settings;

define('BASE_PATH', dirname(__DIR__));

require BASE_PATH . '/vendor/autoload.php';

Env::load(BASE_PATH);

$config = require BASE_PATH . '/config/app.php';
$debug = Env::get('APP_ENV') === 'local';

date_default_timezone_set($config['timezone']);
error_reporting(E_ALL);
ini_set('display_errors', $debug ? '1' : '0');
ini_set('log_errors', '1');
ini_set('error_log', BASE_PATH . '/storage/logs/php-error.log');

$c = new Container();

$c->set('config', static fn () => $config);
$c->set('debug', static fn () => $debug);
$c->set(PDO::class, static fn () => Database::connect());
$c->set(Crypto::class, static fn () => Crypto::fromAppKey(Env::required('APP_KEY')));

$c->set(SettingsRepository::class, static fn (Container $c) => new PdoSettingsRepository($c->get(PDO::class)));
$c->set(Settings::class, static fn (Container $c) => new Settings($c->get(SettingsRepository::class), $c->get(Crypto::class)));

$c->set(UserRepository::class, static fn (Container $c) => new UserRepository($c->get(PDO::class)));
$c->set(Auth::class, static fn (Container $c) => new Auth($c->get(UserRepository::class)));
$c->set(LoginThrottle::class, static fn (Container $c) => new LoginThrottle(
    new LoginAttemptRepository($c->get(PDO::class)),
    $config['login_max_falhas'],
    $config['login_janela_minutos'],
));

return $c;
