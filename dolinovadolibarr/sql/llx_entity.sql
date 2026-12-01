-- Copyright (C) 2026 Aplose <https://www.aplose.fr>
--
-- Registry of Dolibarr entities (holding / subsidiaries).
-- Compatible with the classical MultiCompany expectation of table llx_entity.
-- Entity 1 is the main company that created the Dolibarr instance.

CREATE TABLE IF NOT EXISTS llx_entity (
  rowid               integer AUTO_INCREMENT PRIMARY KEY NOT NULL,
  label               varchar(255) NOT NULL,
  description         text,
  datec               datetime,
  tms                 timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  active              tinyint DEFAULT 1 NOT NULL,
  options             text
) ENGINE=innodb;
