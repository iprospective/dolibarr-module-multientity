# CHANGELOG MODULE MULTIENTITY FOR [DOLIBARR ERP CRM](https://www.dolibarr.org)

## 0.1.0 (in development)

First version of the base of the module (line v18+: Dolibarr 18 and later, PHP 7.0 and later).

- NEW Entities: create, modify, enable/disable, hide, order, delete (master entity and current entity protected), company information written in the entity setup, extrafields, copy of a white list of setup constants and accounting journals at creation.
- NEW Multi-entity object `$mc` called by the core: `getEntity()` without SQL query, `setEntity()`, `setValues()`, `getInfo()`, `getEntitiesList()`, `select_entities()`, `checkRight()`, `switchEntity()`.
- NEW Sharing of data between entities: 34 families (third parties, products, stocks, invoices, projects...), numbering groups shared both ways, dictionaries (current entity, master entity, or both). An element that is not listed is never shared.
- NEW Setup page: global switch, families with their dependencies, numbering groups, dictionaries, transverse mode, defaults of a new entity.
- NEW View `llx_entity` created when missing, for the core queries that join this table.
- NEW Login: entity combo on the login and password forgotten pages (active and visible entities, forced or last entity preselected), login mode without combo (`$dolibarr_main_authentication = 'multientity,dolibarr'`, password checked by the core), last entity remembered in a cookie.
- NEW Switch of entity during the session: globe in the top right menu when several entities are accessible, core page `multicompany_page.php`, links `?action=switchentity&entity=N&token=...` (token required), entity label in the page title.
- NEW Transverse mode: groups of a user per entity on the user card, members of a group per entity on the group card (add for several entities, remove for one), list of users of the current entity, permissions modified from the master entity only.
- NEW Rights of the module on the objects of another entity (third parties, contacts, products, proposals), checked on the server for every action.
- NEW The last superadministrator can't be removed (admin flag, entity, disable, delete).
- NEW Permissions of the module declared in every entity (at activation and at the creation of an entity).
- Requires the core patch `isMultiEntity()` (Dolibarr PR from branch 18.0).
