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
-- along with this program.  If not, see <https://www.gnu.org/licenses/>.


-- delete from llx_multientity_entity;
--INSERT INTO llx_multientity_entity VALUES (1, 1, 'mydata');


-- delete from llx_c_mydictionarytabme;
--INSERT INTO llx_c_mydictionarytabme (code,label,active) VALUES ('ABC', 'Label ABC',   1);
--INSERT INTO llx_c_mydictionarytabme (code,label,active) VALUES ('DEF', 'Label DEF', 1);


-- new types of automatic events to record in agenda
-- 'code' must be the TRIGGER_PREFIX of the class followed by the action, like 'MULTIENTITY_ENTITY_ACTION'
-- 'elementtype' must be value 'multientity' ('entity@multientity' may be possible but should not be required)

--insert into llx_c_action_trigger (code,label,description,elementtype,rang) values ('MULTIENTITY_ENTITY_CREATE','Entity created','Executed when entity is created', 'entity@multientity', 1000);
--insert into llx_c_action_trigger (code,label,description,elementtype,rang) values ('MULTIENTITY_ENTITY_MODIFY','Entity modified','Executed when entity is modified', 'entity@multientity', 1001);
--insert into llx_c_action_trigger (code,label,description,elementtype,rang) values ('MULTIENTITY_ENTITY_VALIDATE','Entity validated','Executed when entity is validated', 'entity@multientity', 1002);
--insert into llx_c_action_trigger (code,label,description,elementtype,rang) values ('MULTIENTITY_ENTITY_UNVALIDATE','Entity unvalidated','Executed when entity is unvalidated', 'entity@multientity', 1003);
--insert into llx_c_action_trigger (code,label,description,elementtype,rang) values ('MULTIENTITY_ENTITY_DELETE','Entity deleted','Executed when entity deleted', 'entity@multientity', 1004);
