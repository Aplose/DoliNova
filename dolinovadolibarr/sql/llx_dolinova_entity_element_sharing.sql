-- Copyright (C) 2026 Aplose <https://www.aplose.fr>
--
-- Fine-grained element sharing imported from MultiCompany's llx_entity_element_sharing.
-- Stored for a future native sharing implementation (not applied at runtime yet).
-- entity = entity id that may see the element (same semantics as MultiCompany).

CREATE TABLE IF NOT EXISTS llx_dolinova_entity_element_sharing (
  rowid               integer AUTO_INCREMENT PRIMARY KEY NOT NULL,
  entity              integer DEFAULT 1 NOT NULL,
  element             varchar(64) NOT NULL,
  fk_element          integer NOT NULL
) ENGINE=innodb;
