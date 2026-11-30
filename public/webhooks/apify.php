<?php

declare(strict_types=1);

// Webhook da Apify (fim de run, validado por segredo na URL). Implementado no prompt 4 do plano.
http_response_code(501);
header('Content-Type: application/json; charset=UTF-8');
echo json_encode(['erro' => 'Webhook da Apify ainda não implementado.'], JSON_UNESCAPED_UNICODE);
