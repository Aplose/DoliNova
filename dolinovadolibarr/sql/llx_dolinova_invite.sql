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
-- Table dolinova_invite: pairing invitations (link token + 6 digit code, both stored hashed only).

CREATE TABLE llx_dolinova_invite (
  rowid               integer AUTO_INCREMENT PRIMARY KEY NOT NULL,
  entity              integer DEFAULT 1 NOT NULL,
  fk_user             integer NOT NULL,
  token_hash          varchar(128) NOT NULL,
  pairing_code_hash   varchar(128) NOT NULL,
  date_expire         datetime NOT NULL,
  date_used           datetime NULL,
  status              varchar(16) DEFAULT 'active' NOT NULL,
  fk_user_creat       integer NOT NULL,
  date_creation       datetime NOT NULL,
  tms                 timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=innodb;
