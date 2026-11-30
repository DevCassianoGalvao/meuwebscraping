-- Rotina da manhã e rodízio de nichos. dias_semana no formato ISO 1,2,3,4,5 (1 = segunda).
CREATE TABLE campaigns (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(120) NOT NULL,
    termos_json JSON NOT NULL,
    cidade VARCHAR(120) NOT NULL,
    uf CHAR(2) NOT NULL,
    bairros_json JSON NULL,
    bairros_varridos_json JSON NULL,
    playbook_id INT UNSIGNED NULL,
    filtros_json JSON NULL,
    nota_minima TINYINT UNSIGNED NOT NULL DEFAULT 50,
    leads_por_dia SMALLINT UNSIGNED NOT NULL DEFAULT 30,
    dias_semana VARCHAR(13) NOT NULL DEFAULT '1,2,3,4,5',
    status VARCHAR(10) NOT NULL DEFAULT 'pausada',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY ix_campaigns_status (status),
    CONSTRAINT fk_campaigns_playbook FOREIGN KEY (playbook_id) REFERENCES playbooks (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
