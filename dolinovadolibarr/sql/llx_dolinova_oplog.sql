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
-- Table dolinova_oplog: idempotency journal of write operations (opId).

CREATE TABLE llx_dolinova_oplog (
  rowid               integer AUTO_INCREMENT PRIMARY KEY NOT NULL,
  entity              integer DEFAULT 1 NOT NULL,
  op_uuid             varchar(36) NOT NULL,
  fk_device           integer NULL,
  fk_user             integer NOT NULL,
  seq                 integer NULL,
  action              varchar(64) NOT NULL,
  element             varchar(64) NULL,
  fk_object           integer NULL,
  status              varchar(16) NOT NULL,
  response            text NULL,
  date_creation       datetime NOT NULL
) ENGINE=innodb;
