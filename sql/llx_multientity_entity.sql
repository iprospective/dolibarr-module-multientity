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

-- One row per entity. rowid is the entity id used in the entity column of every core table.
CREATE TABLE llx_multientity_entity(
	rowid integer AUTO_INCREMENT PRIMARY KEY NOT NULL,
	label varchar(255) NOT NULL,
	description text,
	visible tinyint DEFAULT 1 NOT NULL,
	active tinyint DEFAULT 1 NOT NULL,
	position smallint DEFAULT 0 NOT NULL,
	fk_entity_referent integer,
	options text,
	datec datetime,
	tms timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
	fk_user_creat integer,
	fk_user_modif integer,
	import_key varchar(14)
) ENGINE=innodb;
