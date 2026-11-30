-- Estratégia e mensagens com histórico. provider: mcp, api, template. status: rascunho, aprovada, descartada.
CREATE TABLE strategies (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    company_id INT UNSIGNED NOT NULL,
    playbook_id INT UNSIGNED NULL,
    versao SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    json_ia JSON NULL,
    oferta_principal VARCHAR(60) NULL,
    whatsapp TEXT NULL,
    email_assunto VARCHAR(120) NULL,
    email_corpo TEXT NULL,
    dm TEXT NULL,
    confianca DECIMAL(3,2) NULL,
    provider VARCHAR(20) NOT NULL,
    modelo VARCHAR(60) NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'rascunho',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_strategies_versao (company_id, versao),
    KEY ix_strategies_status (status),
    CONSTRAINT fk_strategies_company FOREIGN KEY (company_id) REFERENCES companies (id) ON DELETE CASCADE,
    CONSTRAINT fk_strategies_playbook FOREIGN KEY (playbook_id) REFERENCES playbooks (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
