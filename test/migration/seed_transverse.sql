-- Ajout au jeu de test : mode transverse, agentb membre de 'Groupe MC' dans les entités 1, 2 et 3 (CA-L8-2). À passer après seed_multicompany_8.0.3.sql.
UPDATE llx_const SET value = '1' WHERE name = 'MULTICOMPANY_TRANSVERSE_MODE' AND entity = 0;
INSERT INTO llx_usergroup_user (entity, fk_user, fk_usergroup) SELECT 1, u.rowid, g.rowid FROM llx_user u, llx_usergroup g WHERE u.login = 'agentb' AND g.nom = 'Groupe MC';
INSERT INTO llx_usergroup_user (entity, fk_user, fk_usergroup) SELECT 2, u.rowid, g.rowid FROM llx_user u, llx_usergroup g WHERE u.login = 'agentb' AND g.nom = 'Groupe MC';
INSERT INTO llx_usergroup_user (entity, fk_user, fk_usergroup) SELECT 3, u.rowid, g.rowid FROM llx_user u, llx_usergroup g WHERE u.login = 'agentb' AND g.nom = 'Groupe MC';
