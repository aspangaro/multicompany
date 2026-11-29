# CHANGELOG MULTICOMPANY

## 1.0.0

First release of the community rewrite of the historical multicompany module
(same module name, same tables and constants, technical id 500000).

NEW free community rewrite of the module, published under GPL-3.0-or-later
NEW entity management: create, edit, activate/visible toggles, display order
(rang), deletion with dry-run preview and cascade cleanup discovered from the
live database schema (covers custom module tables)
NEW promote an entity to master (swap identities with entity 1), with dry-run
preview, from the entity card
NEW cross-entity sharing of elements per entity pair (coarse sharing lists
stored in llx_entity.options)
NEW sharing by element (fine granularity) for thirdparties, contacts, products
and categories, with "share all by default" mode support (stored as exclusion
lists)
NEW entity selector on the login page and integration with the core entity
switch page (core/multicompany_page.php)
NEW transverse mode (users managed on entity 0 and shared across entities)
NEW per-entity company identity configuration (name, address, town, zip, state,
country, currency, default language)
NEW REST API for entities (list, get, create, update, delete with dry-run,
reorder, promote to master) and for fine-grained sharings, all entity
management endpoints restricted to the superadmin account on top of module
rights
NEW admin pages rewritten with a reduced dependency surface: Entities, Options
and About tabs
NEW migration helper script scripts/migrate_from_historical.php: idempotent, never drops data, completes the database structures expected by the rewrite (llx_entity columns, llx_entity_element_sharing table and index), backfills the absent MULTICOMPANY_* constants with their defaults, updates MULTICOMPANY_MAIN_VERSION, and prints a full report (--dryrun supported, closes #1)
NEW cache layer (Memcached / Redis) for entity objects and constants: lib functions getCache()/setCache()/clearCache()/mcFlushCache(), DAO cache reads and invalidation, and a "Caches" admin tab to configure the engine, its server, and flush the module entries (closes #2)
COMPAT same module directory name (multicompany), same $mc object API
(ActionsMulticompany), same DAO class (DaoMulticompany), same REST API class
name (Multicompany), same llx_entity / llx_entity_element_sharing tables,
same MULTICOMPANY_* constants - designed as a drop-in replacement of the
historical module
