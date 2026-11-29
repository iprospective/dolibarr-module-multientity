# CHANGELOG MODULE MULTIENTITY FOR [DOLIBARR ERP CRM](https://www.dolibarr.org)

## 0.1.0 (in development)

First version of the base of the module (line v18+: Dolibarr 18 and later, PHP 7.0 and later).

- NEW Entities: create, modify, enable/disable, hide, order, delete (master entity and current entity protected), company information written in the entity setup, extrafields, copy of a white list of setup constants and accounting journals at creation.
- NEW Multi-entity object `$mc` called by the core: `getEntity()` without SQL query, `setEntity()`, `setValues()`, `getInfo()`, `getEntitiesList()`, `select_entities()`, `checkRight()`, `switchEntity()`.
- NEW Sharing of data between entities: 34 families (third parties, products, stocks, invoices, projects...), numbering groups shared both ways, dictionaries (current entity, master entity, or both). An element that is not listed is never shared.
- NEW Setup page: global switch, families with their dependencies, numbering groups, dictionaries, transverse mode, defaults of a new entity.
- NEW View `llx_entity` created when missing, for the core queries that join this table.
- Requires the core patch `isMultiEntity()` (Dolibarr PR from branch 18.0).
