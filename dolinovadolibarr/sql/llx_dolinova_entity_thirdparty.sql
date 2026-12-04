-- Copyright (C) 2026 Aplose <https://www.aplose.fr>
--
-- Third-party ↔ entity mapping imported from MultiCompany's llx_entity_thirdparty.
-- Preserved for a future native multi-entity sharing / mapping feature.

CREATE TABLE IF NOT EXISTS llx_dolinova_entity_thirdparty (
  rowid               integer AUTO_INCREMENT PRIMARY KEY NOT NULL,
  entity              integer DEFAULT 1 NOT NULL,
  fk_entity           integer NOT NULL,
  fk_soc              integer NOT NULL
) ENGINE=innodb;
