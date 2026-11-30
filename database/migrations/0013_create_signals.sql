-- Resultado do diagnóstico: um sinal por código, com a evidência que o provou.
CREATE TABLE signals (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    company_id INT UNSIGNED NOT NULL,
    codigo VARCHAR(40) NOT NULL,
    pontos TINYINT UNSIGNED NOT NULL,
    evidencia VARCHAR(500) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_signals (company_id, codigo),
    KEY ix_signals_codigo (codigo),
    CONSTRAINT fk_signals_company FOREIGN KEY (company_id) REFERENCES companies (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
