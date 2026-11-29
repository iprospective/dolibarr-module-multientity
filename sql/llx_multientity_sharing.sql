-- Copyright (C) 2026 iProspective <contact@iprospective.fr>
--
-- This program is free software: you can redistribute it and/or modify
-- it under the terms of the GNU General Public License as published by
-- the Free Software Foundation, either version 3 of the License, or
-- (at your option) any later version.
--
-- This program is distributed in the hope that it will be useful,
-- but WITHOUT ANY WARRANTY; without even the implied warranty of
-- MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
-- GNU General Public License for more details.
--
-- You should have received a copy of the GNU General Public License
-- along with this program.  If not, see https://www.gnu.org/licenses/.

-- Sharing matrix: from entity fk_entity, the objects of family "family" of entity fk_entity_shared are visible.
-- The relation is not symmetric, except for numbering groups (written both ways by the module).
CREATE TABLE llx_multientity_sharing(
	rowid integer AUTO_INCREMENT PRIMARY KEY NOT NULL,
	fk_entity integer NOT NULL,
	family varchar(64) NOT NULL,
	fk_entity_shared integer NOT NULL,
	datec datetime,
	fk_user_creat integer
) ENGINE=innodb;
