# CHANGELOG MODULE MULTIENTITY FOR [DOLIBARR ERP CRM](https://www.dolibarr.org)

## 0.1.0 (in development)

First version of the base of the module, for Dolibarr 25 (develop) and later, PHP 7.2 and later.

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
- NEW Column and filter "Entity" in the lists of third parties, contacts, products and proposals when their data are shared (sortable, no query per row, filter limited to the shared entities).
- NEW Entity of the object in the banner of the cards of shared objects, and of users and groups for the superadmin.
- NEW Linked objects of an entity not visible from the current one are hidden.
- NEW Options: entity in the exports of shared data, export of the accounting documents of all the accessible entities; the list of entities of a user who is not superadmin is limited to his entities.
- NEW Referent entity: its codification setup (customer, supplier, product and member codes, barcodes) applies to the entities that refer to it, without being saved there.
- NEW Document directories of the shared entities available from the current one (documents of shared objects open).
- NEW Weighted average price per entity (option, with the sharing of products) and its initialisation from the current price.
- NEW Change of the entity of a third party (not used) or a contact (not linked to a third party), with its documents.
- NEW REST API (read only): GET /multientity/entities (sort, pagination, sqlfilters on the columns of the entities) and GET /multientity/entities/{id}; a user who is not superadmin only gets his entities; 3 queries whatever the number of entities.
- NEW Transverse mode: entity tabs on the permission pages of users and groups (a tab switches to its entity).
- NEW Style sheet of the module (entity badge, login combo, top right menu, entity tabs).
- NEW Migration from multicompany (schema 8.0.3): entities with the same ids, options, referent, sharings (old keys included), extrafields, links user-thirdparty-entity, constants, rights of users and groups; analysis without writing, can be replayed, data of multicompany kept (llx_entity renamed and replaced by a view). Command line script and setup tab.
- PERF Access checks cached per request (the current user is never read again): at most 3 queries of the module per page.
- QUAL Only the used module parts are declared.
- QUAL Compatibility with Dolibarr 18 dropped: one line of the module, for Dolibarr 25 (develop) and later (rights loaded by `loadRights()`, types of extrafields by `ExtraFields::getListOfTypesLabels()`).
- Validated on Dolibarr develop (25) with the core patch, PHP 8.5: PHPUnit tests and the web scenarios of the login, users, sharings and display.
- Requires the core patch `isMultiEntity()` (Dolibarr PR #43678, on develop).
