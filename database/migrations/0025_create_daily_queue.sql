-- Fila do dia. Quem não foi abordado continua 'pendente' e aparece no topo no dia seguinte.
CREATE TABLE daily_queue (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    company_id INT UNSIGNED NOT NULL,
    campaign_id INT UNSIGNED NULL,
    fila_data DATE NOT NULL,
    status VARCHAR(12) NOT NULL DEFAULT 'pendente',
    whatsapp_aberto_em DATETIME NULL,
    resolvido_em DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_daily_queue_company (company_id),
    KEY ix_daily_queue_status (status, fila_data),
    CONSTRAINT fk_daily_queue_company FOREIGN KEY (company_id) REFERENCES companies (id) ON DELETE CASCADE,
    CONSTRAINT fk_daily_queue_campaign FOREIGN KEY (campaign_id) REFERENCES campaigns (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
