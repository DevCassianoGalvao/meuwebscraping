-- Lead score A/B/C. playbook_id guarda o playbook escolhido no diagnóstico.
CREATE TABLE scores (
    company_id INT UNSIGNED NOT NULL PRIMARY KEY,
    playbook_id INT UNSIGNED NULL,
    necessidade TINYINT UNSIGNED NOT NULL DEFAULT 0,
    capacidade TINYINT UNSIGNED NOT NULL DEFAULT 0,
    encaixe TINYINT UNSIGNED NOT NULL DEFAULT 0,
    contato TINYINT UNSIGNED NOT NULL DEFAULT 0,
    total TINYINT UNSIGNED NOT NULL DEFAULT 0,
    faixa CHAR(1) NOT NULL DEFAULT 'C',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY ix_scores_faixa (faixa, total),
    CONSTRAINT fk_scores_company FOREIGN KEY (company_id) REFERENCES companies (id) ON DELETE CASCADE,
    CONSTRAINT fk_scores_playbook FOREIGN KEY (playbook_id) REFERENCES playbooks (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
