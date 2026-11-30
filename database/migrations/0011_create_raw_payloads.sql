-- Dado bruto da Apify, para reprocessar sem pagar de novo. Apagado após 90 dias (LGPD).
CREATE TABLE raw_payloads (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    company_id INT UNSIGNED NULL,
    apify_run_id INT UNSIGNED NULL,
    fonte VARCHAR(30) NOT NULL,
    payload_json JSON NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY ix_raw_payloads_company (company_id),
    KEY ix_raw_payloads_data (created_at),
    CONSTRAINT fk_raw_payloads_company FOREIGN KEY (company_id) REFERENCES companies (id) ON DELETE CASCADE,
    CONSTRAINT fk_raw_payloads_run FOREIGN KEY (apify_run_id) REFERENCES apify_runs (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
