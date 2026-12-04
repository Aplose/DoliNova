-- Copyright (C) 2026 Aplose <https://www.aplose.fr>
--
-- DoliNova-owned entity registry (holding / subsidiaries) when MultiCompany is NOT used.
-- Named llx_dolinova_entity on purpose: never collide with MultiCompany's llx_entity.
-- Extra columns (url, visible, rang, fk_user_creat, options) preserve MultiCompany
-- metadata when importing from llx_entity for a later native migration.

CREATE TABLE IF NOT EXISTS llx_dolinova_entity (
  rowid               integer AUTO_INCREMENT PRIMARY KEY NOT NULL,
  label               varchar(255) NOT NULL,
  description         text,
  url                 varchar(255),
  datec               datetime,
  tms                 timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  fk_user_creat       integer,
  active              tinyint DEFAULT 1 NOT NULL,
  visible             tinyint DEFAULT 1 NOT NULL,
  rang                smallint DEFAULT 0 NOT NULL,
  options             text
) ENGINE=innodb;
