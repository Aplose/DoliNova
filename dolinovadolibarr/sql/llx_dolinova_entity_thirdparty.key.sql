-- Copyright (C) 2026 Aplose <https://www.aplose.fr>

ALTER TABLE llx_dolinova_entity_thirdparty ADD UNIQUE INDEX idx_dolinova_entity_thirdparty_fk_soc (entity, fk_entity, fk_soc);
