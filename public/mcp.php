<?php

declare(strict_types=1);

// Servidor MCP (Streamable HTTP, token Bearer). Implementado na Fase 3.
http_response_code(501);
header('Content-Type: application/json; charset=UTF-8');
echo json_encode(['erro' => 'O conector MCP entra na Fase 3.'], JSON_UNESCAPED_UNICODE);
