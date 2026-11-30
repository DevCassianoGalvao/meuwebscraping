-- Bairros por cidade para a busca fatiada (coordenadas opcionais para busca por raio).
CREATE TABLE neighborhoods (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    cidade VARCHAR(120) NOT NULL,
    uf CHAR(2) NOT NULL,
    nome VARCHAR(120) NOT NULL,
    lat DECIMAL(10,7) NULL,
    lng DECIMAL(10,7) NULL,
    raio_m INT UNSIGNED NULL,
    ativo TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_neighborhoods (uf, cidade, nome)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
