-- Tudo o que o MCP, o painel e o cron alteraram. origem: mcp, painel, cron.
CREATE TABLE audit_log (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    origem VARCHAR(10) NOT NULL,
    ferramenta VARCHAR(80) NOT NULL,
    parametros_json JSON NULL,
    resultado TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY ix_audit_log_data (created_at),
    KEY ix_audit_log_origem (origem, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
