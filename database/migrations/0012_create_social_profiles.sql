-- Instagram e TikTok. fonte: meta, apify.
CREATE TABLE social_profiles (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    company_id INT UNSIGNED NOT NULL,
    rede VARCHAR(20) NOT NULL,
    handle VARCHAR(100) NOT NULL,
    seguidores INT UNSIGNED NULL,
    posts INT UNSIGNED NULL,
    ultimo_post_em DATETIME NULL,
    bio TEXT NULL,
    bio_link VARCHAR(500) NULL,
    categoria VARCHAR(120) NULL,
    is_seller TINYINT(1) NOT NULL DEFAULT 0,
    fonte VARCHAR(20) NULL,
    coletado_em DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_social_profiles (rede, handle),
    KEY ix_social_profiles_company (company_id),
    CONSTRAINT fk_social_profiles_company FOREIGN KEY (company_id) REFERENCES companies (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
