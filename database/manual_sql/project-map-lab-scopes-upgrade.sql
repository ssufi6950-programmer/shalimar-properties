-- Project Map Lab scope extension for an already-installed Phase 2 schema.
-- MANUAL EXECUTION ONLY. Do not rerun after successful completion.
-- Adds draft map scope identity: whole project, ERP head/sector, or ERP subhead.
-- Existing maps remain whole-project maps through the column default.
-- DDL can implicitly commit; this upgrade is not atomic.

ALTER TABLE project_maps
    ADD COLUMN scope_type VARCHAR(16) NOT NULL DEFAULT 'project' AFTER map_key,
    ADD COLUMN erp_source_id INT UNSIGNED NULL AFTER scope_type,
    ADD COLUMN erp_head_id BIGINT UNSIGNED NULL AFTER erp_source_id,
    ADD COLUMN erp_subhead_id BIGINT UNSIGNED NULL AFTER erp_head_id,
    ADD KEY ix_pml_scope (project_slug, scope_type, erp_source_id, erp_head_id, erp_subhead_id),
    ADD CONSTRAINT fk_pml_maps_scope_source FOREIGN KEY (erp_source_id)
        REFERENCES erp_sources (id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    ADD CONSTRAINT chk_pml_maps_scope CHECK (COALESCE(
        (scope_type='project' AND erp_source_id IS NULL AND erp_head_id IS NULL AND erp_subhead_id IS NULL)
        OR (scope_type='sector' AND erp_source_id IS NOT NULL AND erp_source_id>0 AND erp_head_id IS NOT NULL AND erp_head_id>0 AND erp_subhead_id IS NULL)
        OR (scope_type='subhead' AND erp_source_id IS NOT NULL AND erp_source_id>0 AND erp_head_id IS NOT NULL AND erp_head_id>0 AND erp_subhead_id IS NOT NULL AND erp_subhead_id>0), 0
    )=1);

-- Read-only verification: existing maps should be project scoped and have no segment IDs.
SELECT scope_type, COUNT(*) AS map_count,
       SUM(erp_source_id IS NOT NULL OR erp_head_id IS NOT NULL OR erp_subhead_id IS NOT NULL) AS rows_with_segment_ids
FROM project_maps
GROUP BY scope_type;
