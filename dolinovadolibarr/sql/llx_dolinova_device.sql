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
-- Table dolinova_device: paired devices (device token stored hashed only).

CREATE TABLE llx_dolinova_device (
  rowid               integer AUTO_INCREMENT PRIMARY KEY NOT NULL,
  entity              integer DEFAULT 1 NOT NULL,
  device_uid          varchar(16) NOT NULL,
  fk_user             integer NOT NULL,
  fk_invite           integer NULL,
  label               varchar(128) NOT NULL,
  platform            varchar(64) NULL,
  user_agent          varchar(255) NULL,
  token_hash          varchar(128) NOT NULL,
  app_version         varchar(32) NULL,
  last_ip             varchar(64) NULL,
  date_pairing        datetime NOT NULL,
  date_last_seen      datetime NULL,
  date_last_sync      datetime NULL,
  status              varchar(16) DEFAULT 'active' NOT NULL,
  date_revoked        datetime NULL,
  fk_user_revoke      integer NULL,
  wipe_pending        smallint DEFAULT 0 NOT NULL,
  tms                 timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=innodb;
