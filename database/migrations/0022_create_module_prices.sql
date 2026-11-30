-- Faixas internas de preço por módulo. Só priorizam leads; nunca vão em mensagem.
CREATE TABLE module_prices (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    modulo VARCHAR(40) NOT NULL,
    nome VARCHAR(120) NOT NULL,
    valor_min DECIMAL(10,2) NULL,
    valor_max DECIMAL(10,2) NULL,
    recorrente TINYINT(1) NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_module_prices_modulo (modulo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
