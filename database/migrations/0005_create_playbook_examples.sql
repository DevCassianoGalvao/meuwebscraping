-- Mensagens aprovadas usadas como exemplo no prompt (ferramenta MCP adicionar_exemplo).
CREATE TABLE playbook_examples (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    playbook_id INT UNSIGNED NOT NULL,
    canal VARCHAR(20) NOT NULL,
    assunto VARCHAR(120) NULL,
    texto TEXT NOT NULL,
    origem VARCHAR(20) NOT NULL DEFAULT 'painel',
    ativo TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY ix_playbook_examples_playbook (playbook_id, canal),
    CONSTRAINT fk_playbook_examples_playbook FOREIGN KEY (playbook_id) REFERENCES playbooks (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
