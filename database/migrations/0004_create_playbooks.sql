-- Estratégia por tipo de empresa. prioridade alimenta o Encaixe do score (0 a 20).
CREATE TABLE playbooks (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    slug VARCHAR(60) NOT NULL,
    nome VARCHAR(120) NOT NULL,
    cnae_prefixos JSON NULL,
    palavras_chave JSON NULL,
    prioridade TINYINT UNSIGNED NOT NULL DEFAULT 10,
    oferta_principal VARCHAR(60) NULL,
    upsells_json JSON NULL,
    dores_json JSON NULL,
    objecoes_json JSON NULL,
    tom TEXT NULL,
    ativo TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_playbooks_slug (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
