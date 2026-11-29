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

ALTER TABLE llx_multientity_sharing ADD UNIQUE INDEX uk_multientity_sharing (fk_entity, family, fk_entity_shared);
ALTER TABLE llx_multientity_sharing ADD INDEX idx_multientity_sharing_family (family);
ALTER TABLE llx_multientity_sharing ADD CONSTRAINT fk_multientity_sharing_entity FOREIGN KEY (fk_entity) REFERENCES llx_multientity_entity (rowid) ON DELETE CASCADE;
ALTER TABLE llx_multientity_sharing ADD CONSTRAINT fk_multientity_sharing_shared FOREIGN KEY (fk_entity_shared) REFERENCES llx_multientity_entity (rowid) ON DELETE CASCADE;
