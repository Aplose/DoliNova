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
-- Indexes of dolinova_layout.

ALTER TABLE llx_dolinova_layout ADD UNIQUE INDEX uk_dolinova_layout_scope (entity, element, context, scope, fk_scope);
ALTER TABLE llx_dolinova_layout ADD INDEX idx_dolinova_layout_element (entity, element);
