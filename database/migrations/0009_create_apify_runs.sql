-- Runs da Apify com custo real (base do teto mensal de US$ 4,50).
CREATE TABLE apify_runs (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    search_id INT UNSIGNED NULL,
    actor_id VARCHAR(120) NOT NULL,
    run_id VARCHAR(40) NOT NULL,
    dataset_id VARCHAR(40) NULL,
    status VARCHAR(20) NOT NULL,
    itens INT UNSIGNED NOT NULL DEFAULT 0,
    custo_usd DECIMAL(10,4) NOT NULL DEFAULT 0,
    iniciado_em DATETIME NULL,
    finalizado_em DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_apify_runs_run (run_id),
    KEY ix_apify_runs_status (status),
    KEY ix_apify_runs_data (created_at),
    CONSTRAINT fk_apify_runs_search FOREIGN KEY (search_id) REFERENCES searches (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
