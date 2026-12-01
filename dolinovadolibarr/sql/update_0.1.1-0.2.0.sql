CREATE TABLE IF NOT EXISTS llx_dolinova_layout (
  rowid               integer AUTO_INCREMENT PRIMARY KEY NOT NULL,
  entity              integer DEFAULT 1 NOT NULL,
  element             varchar(64) NOT NULL,
  context             varchar(32) DEFAULT '' NOT NULL,
  scope               varchar(16) DEFAULT 'entity' NOT NULL,
  fk_scope            integer DEFAULT 0 NOT NULL,
  version             integer DEFAULT 1 NOT NULL,
  content             mediumtext NOT NULL,
  fk_user_modif       integer NULL,
  date_creation       datetime NOT NULL,
  tms                 timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=innodb;
ALTER TABLE llx_dolinova_layout ADD UNIQUE INDEX uk_dolinova_layout_scope (entity, element, context, scope, fk_scope);
ALTER TABLE llx_dolinova_layout ADD INDEX idx_dolinova_layout_element (entity, element);
