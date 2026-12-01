-- Copyright (C) 2026 Aplose <https://www.aplose.fr>
--
-- DoliNova-owned entity registry (holding / subsidiaries) when MultiCompany is NOT used.
-- Named llx_dolinova_entity on purpose: never collide with MultiCompany's llx_entity.

CREATE TABLE IF NOT EXISTS llx_dolinova_entity (
  rowid               integer AUTO_INCREMENT PRIMARY KEY NOT NULL,
  label               varchar(255) NOT NULL,
  description         text,
  datec               datetime,
  tms                 timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  active              tinyint DEFAULT 1 NOT NULL,
  options             text
) ENGINE=innodb;
