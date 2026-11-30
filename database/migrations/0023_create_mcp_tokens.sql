-- Tokens do conector MCP. Só o hash SHA-256 é guardado; o token aparece uma vez ao gerar.
CREATE TABLE mcp_tokens (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(80) NOT NULL,
    token_hash CHAR(64) NOT NULL,
    ultimos4 CHAR(4) NOT NULL,
    ultimo_uso_em DATETIME NULL,
    revogado_em DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_mcp_tokens_hash (token_hash)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
