# MultiCompany - Multi-entity management module for Dolibarr

This module allows you to manage multiple companies (entities) within a single
Dolibarr installation: each user logs into one entity, and data (third parties,
products, invoices, ...) are isolated per entity, with the ability to share
some elements between entities.

It is a free, community-maintained rewrite of the historical *multicompany*
module originally written by Régis Houssin, designed to stay **fully
compatible** with it:

- Same module directory name: `multicompany` (Dolibarr core has specific code
  for this module: the global `$mc` object, the entity switch page
  `core/multicompany_page.php`, per-entity documents directories ...).
- Same technical module id: **500000**.
- Same main classes and their API: `ActionsMulticompany` (the `$mc` object
  instanciated by Dolibarr core), `DaoMulticompany`, `Multicompany` (REST API).
- Same database tables: `llx_entity`, `llx_entity_element_sharing`.
- Same constants (`MULTICOMPANY_*`), same rights family.

## Main features

- Create, edit, activate/deactivate, reorder and delete entities.
- Entity selector on the login page and in the top-right menu, and the core
  "switch entity" page (`/core/multicompany_page.php`).
- Transverse mode: users managed once on the master entity (entity 0) and
  shared across entities.
- Cross-entity sharing of elements (third parties, contacts, products,
  categories, proposals, orders, invoices, projects, ...), configurable per
  element type and per entity pair.
- Fine-grained "sharing by element": share an individual record
  (third party / contact / product / category) with selected entities.
- Per-entity configuration of company identity (name, address, currency,
  language, ...).
- REST API (explorer: `/api/index.php/explorer`), superadmin-only for entity
  management, with dry-run modes for destructive operations.
- Optional cache layer (Memcached or Redis) for entity objects and constants,
  configurable from the module "Caches" tab.
- Migration helper script from the historical module:
  `scripts/migrate_from_historical.php` (idempotent, `--dryrun` supported).
- Template entities: create a new entity seeded from a template entity
  (constants and boxes definitions copied, source template recorded).
- Fine-grained "sharing by element" widget on the third party, contact,
  product and category cards.
- Customizable dictionaries: per dictionary, each entity uses the master
  dictionary, its own, or the master one extended by its own rows.
- Per-entity LDAP authentication (login mode `ldapmc`), each entity against its
  own LDAP server.
- Experimental import tool: import a standalone Dolibarr database into a new
  entity (features level > 1).

## Requirements

- Dolibarr >= 20.0.0 (tested against the 24.x / 25.x core APIs)
- PHP >= 7.4
- MySQL/MariaDB or PostgreSQL

## Installation

1. Copy (or clone, or symlink) this repository into your Dolibarr
   `htdocs/custom/` directory so that you get `htdocs/custom/multicompany/`.
2. Go to *Home → Setup → Modules*, and activate **MultiCompany** (family
   *base*). The activation creates the tables and sets up the first
   (master) entity.
3. Log out and log back in: the login page now shows the entity selector,
   and the module setup page (*Setup → Modules → MultiCompany → Settings*)
   lets you create your entities.

> **Warning**: activating a multi-entity module on an existing installation
> changes the meaning of the data directory (`DOL_DATA_ROOT/<entity_id>/...`)
> and of the entity filtering of most Dolibarr pages. Always test on a copy
> and make a full backup first.

## Upgrade from the historical module

The module is installed in place of the historical one (same directory name,
same tables, same constants): no data has to be converted, only the files
differ. Steps:

1. Back up your database and documents directory.
2. Replace the old `htdocs/custom/multicompany` directory with this one.
3. Run the migration helper (optional but recommended, also usable as a pure
   compatibility checker):

   ```
   php htdocs/custom/multicompany/scripts/migrate_from_historical.php --dryrun
   php htdocs/custom/multicompany/scripts/migrate_from_historical.php
   ```

   It is idempotent (safe to run twice), completes the database structures the
   rewrite expects (missing columns, `llx_entity_element_sharing` table and
   index), backfills the absent `MULTICOMPANY_*` constants with their default
   values (existing values are never touched), and updates
   `MULTICOMPANY_MAIN_VERSION`.
4. Disable then re-enable the module from the master entity, with the
   superadmin account, so the core refreshes its module registration.

## License

This program is free software: you can redistribute it and/or modify it under
the terms of the GNU General Public License as published by the Free Software
Foundation, either version 3 of the License, or (at your option) any later
version. See [LICENSE](LICENSE).

It is based on the design of the historical multicompany module by Régis
Houssin (GPL-3.0), re-implemented from its public GPL sources and from the
integration points present in the Dolibarr core.

## Contributing

Bug reports, fixes and feature proposals are welcome via GitHub issues and
pull requests. Please follow the coding style of the Dolibarr project (tabs,
`$db` abstraction layer, `GETPOST()`, translations keys in PascalCase ...).
