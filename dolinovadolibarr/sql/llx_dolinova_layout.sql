-- Copyright (C) 2026 Aplose <https://www.aplose.fr>
--
-- This program is free software; you can redistribute it and/or modify
-- it under the terms of the GNU General Public License as published by
-- the Free Software Foundation; either version 3 of the License, or
-- (at your option) any later version.
--
-- This program is distributed in the hope that it will be useful,
-- but WITHOUT ANY WARRANTY; without even the implied warranty of
-- MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
-- GNU General Public License for more details.
--
-- You should have received a copy of the GNU General Public License
-- along with this program.  If not, see <https://www.gnu.org/licenses/>.
--
-- Table dolinova_layout: screen field layouts (entity/group/user scopes).

CREATE TABLE llx_dolinova_layout (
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
