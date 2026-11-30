# Project Map Lab Phase 2 — Installation Review

This is an admin-only Phase 2 foundation. It adds no public publishing, live inventory, ERP calls, geometry editor, or 3D viewer. The feature flag remains off by default.

## Database compatibility

The final fresh-install SQL targets the manually verified SMP database metadata:

- Database: `propertys_db`
- Server: MariaDB `10.4.32`
- `portal_projects.slug`: `VARCHAR(160) NOT NULL`, InnoDB, `utf8mb4_general_ci`
- `admin_users.id` and `erp_sources.id`: `INT UNSIGNED`
- `admin_permissions`: verified column types and unique `permission_key`
- No existing `project_map_*` tables or `project_map_lab.*` permission definitions were present when metadata was checked.
- MariaDB 10.4.32 enforces the `CHECK` constraints used by the final script.

The old `database/manual_sql/project-map-lab-phase2.sql` is superseded and must not be run. Use the final file below.

## Manual installation steps

1. Back up the SMP database using phpMyAdmin or the normal database backup process.
2. Select `propertys_db` in phpMyAdmin.
3. Open and run `database/manual_sql/project-map-lab-phase2-preflight.sql`. It is read-only. Confirm the expected database/version, parent table metadata, zero existing Map Lab tables, and six permission results marked `MISSING`. Stop if a permission is `CONFLICT`, any parent metadata differs, or any Map Lab object already exists.
4. After reviewing the results, run `database/manual_sql/project-map-lab-phase2-final.sql` once. This file uses ordinary `CREATE TABLE` and `ALTER TABLE`, so pre-existing tables or named constraints cause a visible error. It does not overwrite tables or permission definitions.
5. Run `database/manual_sql/project-map-lab-phase2-verify.sql` and review every result.

The installation is not atomic. MariaDB may implicitly commit DDL. If any statement fails, stop. Do not rerun the whole script. Capture the error and inspect `SHOW CREATE TABLE` for every table already created, plus the existing foreign keys and permission rows. Compare those definitions with the final SQL before continuing with individually reviewed missing statements. Do not drop tables, truncate records, replace permissions, disable foreign key checks, or assume `CREATE TABLE IF NOT EXISTS` repairs partial work.

The final SQL creates six tables in dependency order. It creates `project_maps` with nullable version pointers, then creates `project_map_versions`, then installs composite same-map foreign keys. The application creates the map row with null pointers, inserts its first version, and updates the draft pointer in the same database transaction. A failure rolls back the application transaction.

## Permissions

The preflight checks all six permission keys and conflicting definitions (including a conflicting module/action pair). Resolve any conflict manually and rerun the read-only preflight before installation. The final SQL inserts only missing definitions using ordinary `INSERT`; conflicts are not ignored or overwritten. It never grants permissions to a role or user.

After installation, assign only the needed `project_map_lab.*` permissions through the existing Admin Roles & Permissions screen. `project_map_lab.publish` is reserved; no publishing action exists in Phase 2.

## Private asset storage

The local Apache document root is `F:/xampp/htdocs`. Create this directory manually outside it:

`F:/xampp/private-storage/shalimar-properties/project-map-lab/`

Grant the Apache/PHP service account only the filesystem permissions it needs to create, read, and remove files in this directory. Do not move existing files automatically. The application rejects relative paths, traversal segments, paths inside the resolved document root, and roots that resolve through a symlink into the document root. Downloads and previews remain behind authenticated, permission-checked controllers.

Set this in the SMP `.env` only when configuring the local private directory:

```ini
projectMapLab.storagePath = 'F:/xampp/private-storage/shalimar-properties/project-map-lab'
```

The upload screen stays disabled until the configured path is valid and outside the current document root. To check direct HTTP exposure, confirm the directory has no Apache `Alias`, then request a URL corresponding to a test file under the private directory; it must not be retrievable (normally 404). Verify that only the authenticated asset controller can serve an authorized asset. This is a local setup procedure; production storage security has not been verified.

## Feature flag

`ProjectMapLab::isEnabled()` defaults to `false`. Do not enable it as part of this SQL review. When separately approved and after the database and storage setup are complete, the setting is:

```ini
projectMapLab.enabled = true
```

Upload limits may be configured independently. Defaults are 15 MB per image, 30 MB per PDF, 100 MB per GLB, 20 million image pixels, and a 4 MB GLB JSON chunk. PHP `upload_max_filesize`, `post_max_size`, and available memory also apply; this module does not change `php.ini`.

## Phase 2 data model notes

- One logical ERP property is unique per map/source/company/property tuple.
- `project_map_unit_objects` permits multiple physical object identifiers for one logical unit.
- ERP verification flags are constrained to `0` or `1`. ERP identity values must be all null with flag `0`, or all positive and present. Phase 2 does not verify any mapping.
- Published version pointers exist for future use but are not written by Phase 2.

Future work, not implemented here: multiple floor-specific 2D polygons for one logical property; GLB asset-revision-specific object identifiers; invalidating mappings when a model is replaced; immutable published snapshots tied to exact asset revisions; public publishing; and live ERP inventory.
