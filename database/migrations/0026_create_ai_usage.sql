-- Gasto real com a API da Anthropic, base do limite mensal. uso: estrategia, regerar, dm.
CREATE TABLE ai_usage (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    company_id INT UNSIGNED NULL,
    uso VARCHAR(20) NOT NULL,
    modelo VARCHAR(60) NOT NULL,
    tokens_entrada INT UNSIGNED NOT NULL DEFAULT 0,
    tokens_saida INT UNSIGNED NOT NULL DEFAULT 0,
    tokens_cache_escrita INT UNSIGNED NOT NULL DEFAULT 0,
    tokens_cache_leitura INT UNSIGNED NOT NULL DEFAULT 0,
    custo_usd DECIMAL(10,6) NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY ix_ai_usage_data (created_at),
    CONSTRAINT fk_ai_usage_company FOREIGN KEY (company_id) REFERENCES companies (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
