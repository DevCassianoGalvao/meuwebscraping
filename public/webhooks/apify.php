<?php

declare(strict_types=1);

use App\Services\ApifyWebhook;

// Webhook da Apify (fim de run). Responde rápido: o trabalho fica para o worker.
header('Content-Type: application/json; charset=UTF-8');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit;
}

try {
    /** @var App\Core\Container $container */
    $container = require dirname(__DIR__, 2) . '/app/bootstrap.php';

    $token = $_GET['token'] ?? '';
    $status = $container->get(ApifyWebhook::class)->receive(
        is_string($token) ? $token : '',
        (string) file_get_contents('php://input', false, null, 0, 1_048_576),
    );
} catch (Throwable $e) {
    error_log((string) $e);
    $status = 500; // a Apify tenta de novo
}

http_response_code($status);
echo json_encode(['ok' => $status === 200]);
