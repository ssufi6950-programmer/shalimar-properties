-- READ-ONLY preflight for project-map-lab-phase2-final.sql.
-- Run against the selected SMP database and review every result before installation.
-- Any missing/unexpected parent metadata, permission conflict, pre-existing Map Lab
-- schema, or version other than the verified MariaDB 10.4.32 means STOP and investigate.

SELECT VERSION() AS database_version, DATABASE() AS selected_database;

-- Parent table engines, defaults, and collations.
SELECT TABLE_NAME, ENGINE, TABLE_COLLATION
FROM information_schema.TABLES
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME IN ('portal_projects','admin_users','erp_sources','admin_permissions');

-- Referenced parent columns: precise type, nullability, charset, and collation.
SELECT TABLE_NAME, COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE,
       CHARACTER_MAXIMUM_LENGTH, CHARACTER_SET_NAME, COLLATION_NAME
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE()
  AND ((TABLE_NAME = 'portal_projects' AND COLUMN_NAME = 'slug')
    OR (TABLE_NAME = 'admin_users' AND COLUMN_NAME = 'id')
    OR (TABLE_NAME = 'erp_sources' AND COLUMN_NAME = 'id')
    OR (TABLE_NAME = 'admin_permissions' AND COLUMN_NAME IN
        ('id','module','action','permission_key','description','created_at','updated_at')))
ORDER BY TABLE_NAME, ORDINAL_POSITION;

-- Parent indexes and uniqueness relevant to foreign keys and permission registration.
SELECT TABLE_NAME, INDEX_NAME, NON_UNIQUE, SEQ_IN_INDEX, COLUMN_NAME, SUB_PART
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME IN ('portal_projects','admin_users','erp_sources','admin_permissions')
ORDER BY TABLE_NAME, INDEX_NAME, SEQ_IN_INDEX;

-- The final installer is fresh-install only and intentionally errors if any exist.
SELECT TABLE_NAME, ENGINE, TABLE_COLLATION
FROM information_schema.TABLES
WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME LIKE 'project\_map\_%';

-- Review expected permission definitions. Continue only when every result is MISSING
-- or EXACT; any CONFLICT requires stopping before running the installation SQL.
SELECT expected.permission_key,
       existing.module AS current_module,
       existing.action AS current_action,
       existing.description AS current_description,
       CASE
         WHEN existing.permission_key IS NULL THEN 'MISSING'
         WHEN existing.module <=> expected.module
          AND existing.action <=> expected.action
          AND existing.description <=> expected.description THEN 'EXACT'
         ELSE 'CONFLICT'
       END AS definition_check
FROM (
    SELECT 'project_map_lab' AS module, 'view' AS action, 'project_map_lab.view' AS permission_key, 'Project Map Lab view' AS description
    UNION ALL SELECT 'project_map_lab','create','project_map_lab.create','Project Map Lab create maps'
    UNION ALL SELECT 'project_map_lab','edit','project_map_lab.edit','Project Map Lab edit configuration'
    UNION ALL SELECT 'project_map_lab','manage_assets','project_map_lab.manage_assets','Project Map Lab manage private assets'
    UNION ALL SELECT 'project_map_lab','manage_floors','project_map_lab.manage_floors','Project Map Lab manage floors'
    UNION ALL SELECT 'project_map_lab','publish','project_map_lab.publish','Project Map Lab publish maps (reserved)'
) AS expected
LEFT JOIN propertys_db.admin_permissions AS existing ON existing.permission_key = expected.permission_key
ORDER BY expected.permission_key;

-- Detect unique-key conflicts on module/action even where the permission_key differs.
SELECT expected.permission_key AS expected_key,
       conflicting.permission_key AS conflicting_key,
       conflicting.module, conflicting.action, conflicting.description
FROM (
    SELECT 'project_map_lab' AS module, 'view' AS action, 'project_map_lab.view' AS permission_key
    UNION ALL SELECT 'project_map_lab','create','project_map_lab.create'
    UNION ALL SELECT 'project_map_lab','edit','project_map_lab.edit'
    UNION ALL SELECT 'project_map_lab','manage_assets','project_map_lab.manage_assets'
    UNION ALL SELECT 'project_map_lab','manage_floors','project_map_lab.manage_floors'
    UNION ALL SELECT 'project_map_lab','publish','project_map_lab.publish'
) AS expected
JOIN propertys_db.admin_permissions AS conflicting
  ON conflicting.module = expected.module AND conflicting.action = expected.action
 AND conflicting.permission_key <> expected.permission_key
ORDER BY expected.permission_key;

-- Existing version-pointer constraints, if any. Check names and ordered column pairs;
-- an existing constraint with the desired name but different columns is a blocker.
SELECT k.CONSTRAINT_NAME, k.TABLE_NAME, k.COLUMN_NAME, k.ORDINAL_POSITION,
       k.REFERENCED_TABLE_NAME, k.REFERENCED_COLUMN_NAME
FROM information_schema.KEY_COLUMN_USAGE AS k
WHERE k.CONSTRAINT_SCHEMA = DATABASE()
  AND k.TABLE_NAME = 'project_maps'
  AND (k.CONSTRAINT_NAME IN ('fk_pml_maps_draft_version','fk_pml_maps_published_version')
       OR k.COLUMN_NAME IN ('draft_version_id','published_version_id'))
ORDER BY k.CONSTRAINT_NAME, k.ORDINAL_POSITION;

-- The project owner verified that MariaDB 10.4.32 enforces CHECK constraints.
-- Do not proceed if SELECT VERSION() above reports a different server version.
