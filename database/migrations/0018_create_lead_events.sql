-- Histórico do lead: whatsapp_aberto, enviei, dm_aberta, etapa_alterada, nota. Base dos contadores diários.
CREATE TABLE lead_events (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    company_id INT UNSIGNED NOT NULL,
    tipo VARCHAR(40) NOT NULL,
    dados_json JSON NULL,
    origem VARCHAR(10) NOT NULL DEFAULT 'painel',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY ix_lead_events_company (company_id, created_at),
    KEY ix_lead_events_tipo (tipo, created_at),
    CONSTRAINT fk_lead_events_company FOREIGN KEY (company_id) REFERENCES companies (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
