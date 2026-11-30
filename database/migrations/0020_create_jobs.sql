-- Fila do worker. status: pendente, executando, concluido, falhou.
CREATE TABLE jobs (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    tipo VARCHAR(40) NOT NULL,
    payload_json JSON NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'pendente',
    prioridade TINYINT UNSIGNED NOT NULL DEFAULT 5,
    tentativas TINYINT UNSIGNED NOT NULL DEFAULT 0,
    max_tentativas TINYINT UNSIGNED NOT NULL DEFAULT 3,
    ultimo_erro TEXT NULL,
    executar_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    travado_em DATETIME NULL,
    travado_por VARCHAR(64) NULL,
    concluido_em DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY ix_jobs_fila (status, executar_em, prioridade),
    KEY ix_jobs_tipo (tipo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
