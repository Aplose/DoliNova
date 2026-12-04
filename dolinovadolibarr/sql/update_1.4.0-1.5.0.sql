-- Copyright (C) 2026 Aplose <https://www.aplose.fr>
-- DoliNova 1.4.x → 1.5.0 : enrich entity registry + preserve MultiCompany sharing maps.

ALTER TABLE llx_dolinova_entity ADD COLUMN url varchar(255) AFTER description;
ALTER TABLE llx_dolinova_entity ADD COLUMN fk_user_creat integer AFTER datec;
ALTER TABLE llx_dolinova_entity ADD COLUMN visible tinyint DEFAULT 1 NOT NULL AFTER active;
ALTER TABLE llx_dolinova_entity ADD COLUMN rang smallint DEFAULT 0 NOT NULL AFTER visible;

CREATE TABLE IF NOT EXISTS llx_dolinova_entity_element_sharing (
  rowid               integer AUTO_INCREMENT PRIMARY KEY NOT NULL,
  entity              integer DEFAULT 1 NOT NULL,
  element             varchar(64) NOT NULL,
  fk_element          integer NOT NULL
) ENGINE=innodb;

ALTER TABLE llx_dolinova_entity_element_sharing ADD UNIQUE INDEX idx_dolinova_entity_element_sharing_id (entity, fk_element, element);

CREATE TABLE IF NOT EXISTS llx_dolinova_entity_thirdparty (
  rowid               integer AUTO_INCREMENT PRIMARY KEY NOT NULL,
  entity              integer DEFAULT 1 NOT NULL,
  fk_entity           integer NOT NULL,
  fk_soc              integer NOT NULL
) ENGINE=innodb;

ALTER TABLE llx_dolinova_entity_thirdparty ADD UNIQUE INDEX idx_dolinova_entity_thirdparty_fk_soc (entity, fk_entity, fk_soc);
