-- CNAE (ou prefixo) para o radar de empresas novas da campanha.
ALTER TABLE campaigns ADD COLUMN cnae VARCHAR(20) NULL AFTER uf;
