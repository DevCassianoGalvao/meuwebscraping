-- Funil: novo, abordado, respondeu, reuniao, proposta, ganho, perdido.
CREATE TABLE pipeline (
    company_id INT UNSIGNED NOT NULL PRIMARY KEY,
    etapa VARCHAR(20) NOT NULL DEFAULT 'novo',
    valor_estimado DECIMAL(10,2) NULL,
    notas TEXT NULL,
    proxima_acao_em DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY ix_pipeline_etapa (etapa),
    KEY ix_pipeline_proxima (proxima_acao_em),
    CONSTRAINT fk_pipeline_company FOREIGN KEY (company_id) REFERENCES companies (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
