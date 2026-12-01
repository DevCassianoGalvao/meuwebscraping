-- Fontes ligadas em cada campanha (maps, instagram_busca, instagram). NULL = todas.
ALTER TABLE campaigns ADD COLUMN fontes_json JSON NULL AFTER filtros_json;
