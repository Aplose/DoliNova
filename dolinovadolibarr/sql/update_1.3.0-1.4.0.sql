-- Copyright (C) 2026 Aplose <https://www.aplose.fr>
-- DoliNova 1.3.0 → 1.4.0 : entity registry owned by DoliNova (llx_dolinova_entity).
-- Legacy llx_entity → llx_dolinova_entity copy/drop is done in PHP (EntityService::migrateLegacyEntityTable)
-- so MultiCompany's llx_entity is never destroyed.

CREATE TABLE IF NOT EXISTS llx_dolinova_entity (
  rowid               integer AUTO_INCREMENT PRIMARY KEY NOT NULL,
  label               varchar(255) NOT NULL,
  description         text,
  datec               datetime,
  tms                 timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  active              tinyint DEFAULT 1 NOT NULL,
  options             text
) ENGINE=innodb;
