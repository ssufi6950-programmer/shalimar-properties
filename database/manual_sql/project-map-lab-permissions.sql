-- Project Map Lab permission definitions for an already-installed SMP database.
-- MANUAL EXECUTION ONLY. Select the intended SMP database in phpMyAdmin first.
-- This file does not assign permissions to any role and does not enable Map Lab.
-- Review the preflight result. Stop if any row says CONFLICT.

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
LEFT JOIN admin_permissions AS existing
       ON existing.permission_key = expected.permission_key
ORDER BY expected.permission_key;

-- Run only after every preflight row is MISSING or EXACT and none is CONFLICT.
-- Ordinary INSERT is intentional. A race/duplicate or other SQL error must be visible.
INSERT INTO admin_permissions (module, action, permission_key, description, created_at, updated_at)
SELECT expected.module, expected.action, expected.permission_key, expected.description, NOW(), NOW()
FROM (
    SELECT 'project_map_lab' AS module, 'view' AS action, 'project_map_lab.view' AS permission_key, 'Project Map Lab view' AS description
    UNION ALL SELECT 'project_map_lab','create','project_map_lab.create','Project Map Lab create maps'
    UNION ALL SELECT 'project_map_lab','edit','project_map_lab.edit','Project Map Lab edit configuration'
    UNION ALL SELECT 'project_map_lab','manage_assets','project_map_lab.manage_assets','Project Map Lab manage private assets'
    UNION ALL SELECT 'project_map_lab','manage_floors','project_map_lab.manage_floors','Project Map Lab manage floors'
    UNION ALL SELECT 'project_map_lab','publish','project_map_lab.publish','Project Map Lab publish maps (reserved)'
) AS expected
LEFT JOIN admin_permissions AS existing
       ON existing.permission_key = expected.permission_key
WHERE existing.permission_key IS NULL;

-- Verify expected definitions after the INSERT.
SELECT permission_key, module, action, description
FROM admin_permissions
WHERE permission_key IN (
    'project_map_lab.view','project_map_lab.create','project_map_lab.edit',
    'project_map_lab.manage_assets','project_map_lab.manage_floors','project_map_lab.publish'
)
ORDER BY permission_key;
