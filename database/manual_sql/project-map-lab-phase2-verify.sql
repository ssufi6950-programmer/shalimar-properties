-- Read-only post-install checks for the Project Map Lab Phase 2 schema.
-- Run after project-map-lab-phase2-final.sql completes successfully.

SELECT VERSION() AS database_version, DATABASE() AS selected_database;

-- Expect exactly six InnoDB project_map_* tables.
SELECT TABLE_NAME, ENGINE, TABLE_COLLATION
FROM information_schema.TABLES
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME IN (
      'project_maps','project_map_floors','project_map_units',
      'project_map_assets','project_map_unit_objects','project_map_versions'
  )
ORDER BY TABLE_NAME;

-- Confirm the referenced project slug has the verified matching character metadata.
SELECT TABLE_NAME, COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE,
       CHARACTER_SET_NAME, COLLATION_NAME
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME = 'project_maps' AND COLUMN_NAME = 'project_slug';

-- Confirm all expected foreign-key column pairs, including same-map version pointers.
SELECT CONSTRAINT_NAME, TABLE_NAME, COLUMN_NAME, ORDINAL_POSITION,
       REFERENCED_TABLE_NAME, REFERENCED_COLUMN_NAME
FROM information_schema.KEY_COLUMN_USAGE
WHERE CONSTRAINT_SCHEMA = DATABASE()
  AND TABLE_NAME IN (
      'project_maps','project_map_floors','project_map_units',
      'project_map_assets','project_map_unit_objects','project_map_versions'
  )
  AND REFERENCED_TABLE_NAME IS NOT NULL
ORDER BY TABLE_NAME, CONSTRAINT_NAME, ORDINAL_POSITION;

-- Confirm expected CHECK constraints exist on the new tables.
SELECT TABLE_NAME, CONSTRAINT_NAME, CONSTRAINT_TYPE
FROM information_schema.TABLE_CONSTRAINTS
WHERE CONSTRAINT_SCHEMA = DATABASE()
  AND CONSTRAINT_TYPE = 'CHECK'
  AND TABLE_NAME IN (
      'project_maps','project_map_units','project_map_assets','project_map_versions'
  )
ORDER BY TABLE_NAME, CONSTRAINT_NAME;

-- Confirm each of the six permission definitions appears exactly once and matches.
SELECT expected.permission_key,
       COUNT(actual.id) AS matching_key_count,
       SUM(CASE WHEN actual.module = expected.module
                 AND actual.action = expected.action
                 AND actual.description = expected.description THEN 1 ELSE 0 END) AS exact_definition_count
FROM (
    SELECT 'project_map_lab' AS module, 'view' AS action, 'project_map_lab.view' AS permission_key, 'Project Map Lab view' AS description
    UNION ALL SELECT 'project_map_lab','create','project_map_lab.create','Project Map Lab create maps'
    UNION ALL SELECT 'project_map_lab','edit','project_map_lab.edit','Project Map Lab edit configuration'
    UNION ALL SELECT 'project_map_lab','manage_assets','project_map_lab.manage_assets','Project Map Lab manage private assets'
    UNION ALL SELECT 'project_map_lab','manage_floors','project_map_lab.manage_floors','Project Map Lab manage floors'
    UNION ALL SELECT 'project_map_lab','publish','project_map_lab.publish','Project Map Lab publish maps (reserved)'
) AS expected
LEFT JOIN propertys_db.admin_permissions AS actual ON actual.permission_key = expected.permission_key
GROUP BY expected.permission_key
ORDER BY expected.permission_key;

-- Phase 2 does not create or verify ERP property mappings; these counts should be zero.
SELECT COUNT(*) AS unit_mapping_rows,
       COALESCE(SUM(erp_mapping_verified = 1), 0) AS verified_mapping_rows
FROM propertys_db.project_map_units;
