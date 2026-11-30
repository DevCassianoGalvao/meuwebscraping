-- Cada contato. status: fila, enviado, aberto_wa, respondeu, bounce. destino = e-mail ou telefone usado.
CREATE TABLE outreach (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    company_id INT UNSIGNED NOT NULL,
    strategy_id INT UNSIGNED NULL,
    canal VARCHAR(20) NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'fila',
    destino VARCHAR(190) NULL,
    assunto VARCHAR(120) NULL,
    corpo TEXT NULL,
    followup_dia TINYINT UNSIGNED NULL,
    agendado_para DATETIME NULL,
    enviado_em DATETIME NULL,
    erro VARCHAR(500) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY ix_outreach_fila (status, agendado_para),
    KEY ix_outreach_canal (canal, enviado_em),
    KEY ix_outreach_company (company_id),
    CONSTRAINT fk_outreach_company FOREIGN KEY (company_id) REFERENCES companies (id) ON DELETE CASCADE,
    CONSTRAINT fk_outreach_strategy FOREIGN KEY (strategy_id) REFERENCES strategies (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
