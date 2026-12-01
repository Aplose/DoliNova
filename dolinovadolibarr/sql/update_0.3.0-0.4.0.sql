-- Copyright (C) 2026 Aplose <https://www.aplose.fr>
-- DoliNova 0.3.0 → 0.4.0 : multi-entity registry (llx_entity)

CREATE TABLE IF NOT EXISTS llx_entity (
  rowid               integer AUTO_INCREMENT PRIMARY KEY NOT NULL,
  label               varchar(255) NOT NULL,
  description         text,
  datec               datetime,
  tms                 timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  active              tinyint DEFAULT 1 NOT NULL,
  options             text
) ENGINE=innodb;

-- NOTE (1.4.0): llx_entity was renamed to llx_dolinova_entity; do not recreate llx_entity on new installs.
