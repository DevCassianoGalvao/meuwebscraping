-- Chaves de API (cifradas com a APP_KEY), modelo de IA, limites, IDs dos Actors, pesos do score.
CREATE TABLE settings (
    chave VARCHAR(100) NOT NULL PRIMARY KEY,
    valor MEDIUMTEXT NULL,
    criptografado TINYINT(1) NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
