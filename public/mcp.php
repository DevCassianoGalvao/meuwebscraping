<?php

declare(strict_types=1);

use App\Core\Request;
use App\Mcp\McpEndpoint;
use GuzzleHttp\Psr7\ServerRequest;

// Servidor MCP (Streamable HTTP sem estado, token Bearer).
$root = dirname(__DIR__);
if (!is_file($root . '/vendor/autoload.php') || !is_file($root . '/.env')) {
    http_response_code(503);
    exit;
}

try {
    /** @var App\Core\Container $container */
    $container = require $root . '/app/bootstrap.php';
    ini_set('display_errors', '0');

    $request = Request::fromGlobals();
    $base = ($request->isHttps() ? 'https' : 'http') . '://' . $request->host() . $request->basePath;

    $incoming = ServerRequest::fromGlobals();
    // Em CGI/FPM o Apache pode entregar o cabeçalho com outro nome.
    $authorization = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
    if ($authorization !== '' && !$incoming->hasHeader('Authorization')) {
        $incoming = $incoming->withHeader('Authorization', $authorization);
    }

    $response = $container->get(McpEndpoint::class)->handle($incoming, $base);
} catch (Throwable $e) {
    error_log((string) $e);
    http_response_code(500);
    header('Content-Type: application/json');
    exit('{"jsonrpc":"2.0","id":null,"error":{"code":-32603,"message":"Erro interno."}}');
}

http_response_code($response->getStatusCode());
foreach ($response->getHeaders() as $name => $values) {
    foreach ($values as $value) {
        header("{$name}: {$value}", false);
    }
}
echo $response->getBody();
