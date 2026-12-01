# Project Map Lab scopes

The map form supports three draft scopes:

- **Whole project:** map is associated with the selected SMP project only.
- **Sector / ERP head:** scope is the existing active mapping's ERP source and head.
- **Subhead:** scope is one existing active project-to-source/head/subhead mapping.

The sector label means the ERP **head** in the current mapping model. Options come only from local `erp_project_mappings` and catalog tables; the form does not call SGC or Zalmi APIs. Segment scopes are rejected if their mapping is no longer active. Existing maps remain whole-project maps.

## Already-installed Phase 2 database

Review `project-map-lab-scopes-upgrade.sql` and run it manually in phpMyAdmin only after taking a database backup. It is a one-time ALTER, is not safe to rerun, and has not been executed by the application. Do not upload the updated application expecting segment map creation to work until the new columns are installed.

Afterward, create a draft map and select its project, scope type, and matching local ERP segment. The map remains private and draft-only. This change does not add unit/plot mapping, public publishing, live inventory, or a 3D viewer.

## Fresh installation

`project-map-lab-phase2-final.sql` includes the scope columns for a fresh database installation. Do not run it against the already-installed Phase 2 database; use the one-time upgrade above instead.
