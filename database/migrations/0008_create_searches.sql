-- Cada busca disparada (manual ou pela campanha). tipo: maps, cnpj, tiktok, instagram.
CREATE TABLE searches (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    campaign_id INT UNSIGNED NULL,
    tipo VARCHAR(20) NOT NULL,
    termo VARCHAR(190) NULL,
    cidade VARCHAR(120) NULL,
    uf CHAR(2) NULL,
    bairro VARCHAR(120) NULL,
    cnae VARCHAR(20) NULL,
    params_json JSON NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'pendente',
    itens INT UNSIGNED NOT NULL DEFAULT 0,
    custo_estimado_usd DECIMAL(10,4) NULL,
    custo_usd DECIMAL(10,4) NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY ix_searches_status (status),
    KEY ix_searches_campaign (campaign_id),
    CONSTRAINT fk_searches_campaign FOREIGN KEY (campaign_id) REFERENCES campaigns (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
