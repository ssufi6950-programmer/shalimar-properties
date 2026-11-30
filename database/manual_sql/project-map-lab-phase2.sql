-- SUPERSEDED: do not execute this file. Use project-map-lab-phase2-final.sql only
-- after reviewing project-map-lab-phase2-preflight.sql and the final-install notes.
-- This historical draft is retained for traceability and is not installation-safe.
-- Project Map Lab Phase 2 foundation (superseded).
-- MANUAL EXECUTION ONLY: this file has not been run by the application.
-- Run project-map-lab-phase2-preflight.sql first. Stop on any permission conflict,
-- incompatible parent metadata, pre-existing mismatched Map Lab schema, or unsupported CHECK constraints.
-- MariaDB/MySQL DDL may implicitly commit: this installation is NOT atomic.
-- CREATE TABLE IF NOT EXISTS does not repair an already existing table definition.
-- Tables are additive; do not use DROP/REPLACE when applying this file.

CREATE TABLE IF NOT EXISTS project_maps (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    project_slug VARCHAR(160) NOT NULL,
    map_key VARCHAR(100) NOT NULL,
    title VARCHAR(150) NOT NULL,
    description TEXT NULL,
    map_type VARCHAR(24) NOT NULL DEFAULT '2d',
    default_view VARCHAR(24) NOT NULL DEFAULT 'overview',
    status VARCHAR(24) NOT NULL DEFAULT 'draft',
    notes TEXT NULL,
    camera_json LONGTEXT NOT NULL,
    appearance_json LONGTEXT NOT NULL,
    draft_version_id BIGINT UNSIGNED NULL,
    published_version_id BIGINT UNSIGNED NULL,
    created_by INT UNSIGNED NOT NULL,
    updated_by INT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_pml_project_map_key (project_slug, map_key),
    KEY ix_pml_project_status (project_slug, status, updated_at),
    KEY ix_pml_draft_version (draft_version_id),
    KEY ix_pml_published_version (published_version_id),
    CONSTRAINT fk_pml_maps_project FOREIGN KEY (project_slug) REFERENCES portal_projects (slug) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_pml_maps_created_by FOREIGN KEY (created_by) REFERENCES admin_users (id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_pml_maps_updated_by FOREIGN KEY (updated_by) REFERENCES admin_users (id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT chk_pml_maps_status CHECK (status IN ('draft','published','unpublished'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS project_map_floors (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    map_id BIGINT UNSIGNED NOT NULL,
    name VARCHAR(120) NOT NULL,
    code VARCHAR(30) NOT NULL,
    display_order INT UNSIGNED NOT NULL DEFAULT 0,
    height DECIMAL(12,3) NULL,
    elevation DECIMAL(12,3) NULL,
    block_reference VARCHAR(100) NULL,
    sector_reference VARCHAR(100) NULL,
    notes TEXT NULL,
    archived_at DATETIME NULL,
    created_by INT UNSIGNED NOT NULL,
    updated_by INT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_pml_floor_code (map_id, code),
    UNIQUE KEY uq_pml_floor_map_ref (map_id, id),
    KEY ix_pml_floor_order (map_id, archived_at, display_order, id),
    CONSTRAINT fk_pml_floors_map FOREIGN KEY (map_id) REFERENCES project_maps (id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_pml_floors_created_by FOREIGN KEY (created_by) REFERENCES admin_users (id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_pml_floors_updated_by FOREIGN KEY (updated_by) REFERENCES admin_users (id) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS project_map_units (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    map_id BIGINT UNSIGNED NOT NULL,
    floor_id BIGINT UNSIGNED NULL,
    unit_key VARCHAR(120) NOT NULL,
    display_label VARCHAR(160) NULL,
    block_reference VARCHAR(100) NULL,
    sector_reference VARCHAR(100) NULL,
    subhead_reference BIGINT UNSIGNED NULL,
    erp_source_id INT UNSIGNED NULL,
    erp_company_id BIGINT UNSIGNED NULL,
    erp_property_id BIGINT UNSIGNED NULL,
    erp_head_id BIGINT UNSIGNED NULL,
    erp_subhead_id BIGINT UNSIGNED NULL,
    erp_mapping_verified TINYINT UNSIGNED NOT NULL DEFAULT 0,
    geometry_2d_json LONGTEXT NULL,
    marker_position_json LONGTEXT NULL,
    appearance_json LONGTEXT NULL,
    created_by INT UNSIGNED NOT NULL,
    updated_by INT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_pml_unit_key (map_id, unit_key),
    UNIQUE KEY uq_pml_logical_erp_property (map_id, erp_source_id, erp_company_id, erp_property_id),
    UNIQUE KEY uq_pml_unit_map_ref (map_id, id),
    KEY ix_pml_unit_floor (map_id, floor_id),
    KEY ix_pml_unit_head_subhead (erp_source_id, erp_head_id, erp_subhead_id),
    CONSTRAINT fk_pml_units_map FOREIGN KEY (map_id) REFERENCES project_maps (id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_pml_units_floor FOREIGN KEY (map_id, floor_id) REFERENCES project_map_floors (map_id, id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_pml_units_source FOREIGN KEY (erp_source_id) REFERENCES erp_sources (id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_pml_units_created_by FOREIGN KEY (created_by) REFERENCES admin_users (id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_pml_units_updated_by FOREIGN KEY (updated_by) REFERENCES admin_users (id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT chk_pml_unit_erp_identity CHECK (
        erp_mapping_verified IN (0,1)
        AND (
            (erp_source_id IS NULL AND erp_company_id IS NULL AND erp_property_id IS NULL AND erp_mapping_verified = 0)
            OR (erp_source_id IS NOT NULL AND erp_source_id > 0
                AND erp_company_id IS NOT NULL AND erp_company_id > 0
                AND erp_property_id IS NOT NULL AND erp_property_id > 0)
        )
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS project_map_assets (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    map_id BIGINT UNSIGNED NOT NULL,
    floor_id BIGINT UNSIGNED NULL,
    asset_group_key CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    revision INT UNSIGNED NOT NULL DEFAULT 1,
    original_filename VARCHAR(255) NOT NULL,
    storage_key VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    asset_type VARCHAR(16) NOT NULL,
    asset_role VARCHAR(32) NOT NULL,
    validated_mime VARCHAR(100) NOT NULL,
    file_size BIGINT UNSIGNED NOT NULL,
    sha256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    title VARCHAR(150) NOT NULL,
    description VARCHAR(1000) NOT NULL DEFAULT '',
    uploaded_by INT UNSIGNED NOT NULL,
    archived_at DATETIME NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_pml_asset_storage_key (storage_key),
    UNIQUE KEY uq_pml_asset_revision (asset_group_key, revision),
    UNIQUE KEY uq_pml_asset_map_ref (map_id, id),
    KEY ix_pml_asset_map_type (map_id, asset_type, archived_at),
    KEY ix_pml_asset_floor (map_id, floor_id),
    KEY ix_pml_asset_checksum (map_id, sha256),
    CONSTRAINT fk_pml_assets_map FOREIGN KEY (map_id) REFERENCES project_maps (id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_pml_assets_floor FOREIGN KEY (map_id, floor_id) REFERENCES project_map_floors (map_id, id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_pml_assets_uploaded_by FOREIGN KEY (uploaded_by) REFERENCES admin_users (id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT chk_pml_asset_type CHECK (asset_type IN ('pdf','image','glb')),
    CONSTRAINT chk_pml_asset_role CHECK ((asset_type='pdf' AND asset_role IN ('floor_plan','supporting_pdf')) OR (asset_type='image' AND asset_role IN ('architectural_render','reference_image')) OR (asset_type='glb' AND asset_role='realistic_model'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS project_map_unit_objects (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    map_id BIGINT UNSIGNED NOT NULL,
    unit_id BIGINT UNSIGNED NOT NULL,
    floor_id BIGINT UNSIGNED NULL,
    object_identifier VARCHAR(180) NOT NULL,
    transform_json LONGTEXT NULL,
    marker_position_json LONGTEXT NULL,
    created_by INT UNSIGNED NOT NULL,
    updated_by INT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_pml_object_identifier (map_id, object_identifier),
    KEY ix_pml_object_unit (map_id, unit_id),
    KEY ix_pml_object_floor (map_id, floor_id),
    CONSTRAINT fk_pml_objects_unit FOREIGN KEY (map_id, unit_id) REFERENCES project_map_units (map_id, id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_pml_objects_floor FOREIGN KEY (map_id, floor_id) REFERENCES project_map_floors (map_id, id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_pml_objects_created_by FOREIGN KEY (created_by) REFERENCES admin_users (id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_pml_objects_updated_by FOREIGN KEY (updated_by) REFERENCES admin_users (id) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS project_map_versions (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    map_id BIGINT UNSIGNED NOT NULL,
    version_number INT UNSIGNED NOT NULL,
    version_state VARCHAR(20) NOT NULL DEFAULT 'draft',
    snapshot_json LONGTEXT NOT NULL,
    created_by INT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_pml_version_number (map_id, version_number),
    UNIQUE KEY uq_pml_version_map_ref (map_id, id),
    KEY ix_pml_version_history (map_id, created_at),
    CONSTRAINT fk_pml_versions_map FOREIGN KEY (map_id) REFERENCES project_maps (id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_pml_versions_created_by FOREIGN KEY (created_by) REFERENCES admin_users (id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT chk_pml_version_state CHECK (version_state IN ('draft','published','superseded'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Nullable version pointers allow the map row to be created before its first snapshot.
-- Composite references enforce that a pointer can only select a version of the same map.
-- Conditional ALTER statements below make a retry skip constraints already installed.
SET @pml_draft_fk_sql = IF(
    (SELECT COUNT(*) FROM information_schema.REFERENTIAL_CONSTRAINTS
     WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'project_maps'
       AND CONSTRAINT_NAME = 'fk_pml_maps_draft_version') = 0,
    'ALTER TABLE project_maps ADD CONSTRAINT fk_pml_maps_draft_version FOREIGN KEY (id, draft_version_id) REFERENCES project_map_versions (map_id, id) ON DELETE RESTRICT ON UPDATE RESTRICT',
    'SELECT ''fk_pml_maps_draft_version already exists'' AS installation_status'
);
PREPARE pml_draft_fk_stmt FROM @pml_draft_fk_sql;
EXECUTE pml_draft_fk_stmt;
DEALLOCATE PREPARE pml_draft_fk_stmt;

SET @pml_published_fk_sql = IF(
    (SELECT COUNT(*) FROM information_schema.REFERENTIAL_CONSTRAINTS
     WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'project_maps'
       AND CONSTRAINT_NAME = 'fk_pml_maps_published_version') = 0,
    'ALTER TABLE project_maps ADD CONSTRAINT fk_pml_maps_published_version FOREIGN KEY (id, published_version_id) REFERENCES project_map_versions (map_id, id) ON DELETE RESTRICT ON UPDATE RESTRICT',
    'SELECT ''fk_pml_maps_published_version already exists'' AS installation_status'
);
PREPARE pml_published_fk_stmt FROM @pml_published_fk_sql;
EXECUTE pml_published_fk_stmt;
DEALLOCATE PREPARE pml_published_fk_stmt;

-- Preflight must show no CONFLICT before this statement is run. Exact definitions
-- are left untouched; missing keys are inserted. A conflicting key raises a visible
-- duplicate-key error rather than being ignored or overwritten.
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
LEFT JOIN admin_permissions AS existing ON existing.permission_key = expected.permission_key
WHERE existing.permission_key IS NULL;

-- Post-install verification: each expected key should appear exactly once with the
-- expected definition. No roles are granted these permissions by this script.
SELECT permission_key, module, action, description
FROM admin_permissions
WHERE permission_key IN (
    'project_map_lab.view','project_map_lab.create','project_map_lab.edit',
    'project_map_lab.manage_assets','project_map_lab.manage_floors','project_map_lab.publish'
)
ORDER BY permission_key;
