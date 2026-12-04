-- Copyright (C) 2026 Aplose <https://www.aplose.fr>

ALTER TABLE llx_dolinova_entity_element_sharing ADD UNIQUE INDEX idx_dolinova_entity_element_sharing_id (entity, fk_element, element);
