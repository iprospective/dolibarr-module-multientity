-- Jeu de test de la migration (RM3969) : simule une base sous multicompany 8.0.3 sur une COPIE de base de test MySQL/MariaDB où multientity a été activé. Ne jamais lancer sur une base réelle : supprime les tables de multientity.
-- Simule une base sous multicompany 8.0.3 : retire multientity, recrée les tables et données de multicompany
DROP VIEW IF EXISTS llx_entity;
DROP TABLE IF EXISTS llx_entity_multicompany, llx_multientity_sharing, llx_multientity_thirdparty, llx_multientity_entity_extrafields, llx_multientity_entity;
DELETE FROM llx_const WHERE name LIKE 'MAIN_MODULE_MULTIENTITY%' OR name LIKE 'MULTIENTITY\_%' OR name LIKE 'MULTICOMPANY\_%';
DELETE FROM llx_rights_def WHERE module = 'multientity';
DELETE FROM llx_user_rights WHERE fk_id BETWEEN 43782900 AND 43782999;
DELETE FROM llx_usergroup_rights WHERE fk_id BETWEEN 43782900 AND 43782999;
DELETE FROM llx_menu WHERE module = 'multientity';
DELETE FROM llx_extrafields WHERE elementtype IN ('multientity_entity', 'entity');

CREATE TABLE llx_entity (rowid integer AUTO_INCREMENT PRIMARY KEY, label varchar(255) NOT NULL, description text, tms timestamp, datec datetime, fk_user_creat integer, options text, visible tinyint DEFAULT 1 NOT NULL, active tinyint DEFAULT 1 NOT NULL, rang smallint DEFAULT 0 NOT NULL) ENGINE=innodb;
CREATE TABLE llx_entity_extrafields (rowid integer AUTO_INCREMENT PRIMARY KEY, tms timestamp, fk_object integer NOT NULL, import_key varchar(14), siret_groupe varchar(32)) ENGINE=innodb;
CREATE TABLE llx_entity_thirdparty (rowid integer AUTO_INCREMENT PRIMARY KEY, entity integer DEFAULT 1 NOT NULL, fk_entity integer NOT NULL, fk_soc integer NOT NULL) ENGINE=innodb;

INSERT INTO llx_entity (rowid, label, description, datec, fk_user_creat, options, visible, active, rang) VALUES
(1, 'Siège MC', 'Entité principale', '2020-01-01 10:00:00', 1, '{"sharings":{"societe":["2","3"],"product":["2"],"invoicenumber":["3"],"stock":["2","9"]},"logo":"siege.png"}', 1, 1, 0),
(2, 'Filiale MC B', NULL, '2021-02-02 10:00:00', 1, '{"referent":"1","sharings":{"thirdparty":["1"],"bank_account":["1"],"weirdfamily":["1"]},"foo":"bar"}', 1, 1, 1),
(3, 'Filiale MC C', 'Fermée', '2022-03-03 10:00:00', NULL, '{"sharings":{"referent":"1","product":["1","3"]}}', 0, 0, 2),
(5, 'Filiale MC E', NULL, NULL, NULL, 'pas du json', 1, 1, 3);

INSERT INTO llx_extrafields (name, entity, elementtype, label, type, size, pos, fieldunique, fieldrequired, list, alwayseditable, perms, enabled, printable, totalizable) VALUES ('siret_groupe', 0, 'entity', 'SIRET du groupe', 'varchar', '32', 10, 0, 0, '1', 1, NULL, '1', 0, 0);
INSERT INTO llx_entity_extrafields (fk_object, siret_groupe) VALUES (1, '11111111100011'), (2, '22222222200022');

INSERT INTO llx_entity_thirdparty (entity, fk_entity, fk_soc) SELECT 1, 2, MIN(rowid) FROM llx_societe;
INSERT INTO llx_entity_thirdparty (entity, fk_entity, fk_soc) SELECT 2, 1, MAX(rowid) FROM llx_societe;

INSERT INTO llx_const (name, entity, value, type, visible) VALUES
('MAIN_MODULE_MULTICOMPANY', 0, '1', 'chaine', 0),
('MAIN_MODULE_MULTICOMPANY_TRIGGERS', 0, '1', 'chaine', 0),
('MULTICOMPANY_SHARINGS_ENABLED', 0, '1', 'chaine', 0),
('MULTICOMPANY_SOCIETE_SHARING_ENABLED', 0, '1', 'chaine', 0),
('MULTICOMPANY_PRODUCT_SHARING_ENABLED', 0, '1', 'chaine', 0),
('MULTICOMPANY_TRANSVERSE_MODE', 0, '0', 'chaine', 0),
('MULTICOMPANY_HIDE_LOGIN_COMBOBOX', 0, '1', 'chaine', 0),
('MULTICOMPANY_INVOICENUMBER_SHARING_ENABLED', 0, '1', 'chaine', 0),
('MULTICOMPANY_SHMOP_ENABLED', 0, '0', 'chaine', 0),
('MULTICOMPANY_MAIN_VERSION', 0, '8.0.3', 'chaine', 0),
('MULTICOMPANY_FOO_BAR', 1, '1', 'chaine', 0);

INSERT INTO llx_rights_def (id, libelle, module, entity, perms, subperms, type, bydefault) VALUES
(5001, 'Read entities', 'multicompany', 1, 'read', NULL, 'r', 0),
(5002, 'Create entities', 'multicompany', 1, 'write', NULL, 'w', 0),
(5011, 'Read thirdparties', 'multicompany', 1, 'thirdparty', 'read', 'r', 0),
(5001, 'Read entities', 'multicompany', 2, 'read', NULL, 'r', 0);
INSERT INTO llx_user_rights (entity, fk_user, fk_id) SELECT 1, rowid, 5001 FROM llx_user WHERE login = 'agentb';
INSERT INTO llx_user_rights (entity, fk_user, fk_id) SELECT 1, rowid, 5011 FROM llx_user WHERE login = 'agentb';
INSERT INTO llx_user_rights (entity, fk_user, fk_id) SELECT 2, rowid, 5001 FROM llx_user WHERE login = 'agentb';
INSERT INTO llx_usergroup (nom, entity) VALUES ('Groupe MC', 1);
INSERT INTO llx_usergroup_rights (entity, fk_usergroup, fk_id) SELECT 1, rowid, 5002 FROM llx_usergroup WHERE nom = 'Groupe MC';
