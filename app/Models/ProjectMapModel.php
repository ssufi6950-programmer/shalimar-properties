<?php
declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Database\BaseConnection;

final class ProjectMapModel
{
    public function __construct(private BaseConnection $db) {}

    public function schemaReady(): bool
    {
        foreach (['project_maps','project_map_assets','project_map_floors','project_map_units','project_map_unit_objects','project_map_versions'] as $table) {
            if (!$this->db->tableExists($table)) return false;
        }
        return true;
    }

    public function scopeSchemaReady(): bool
    {
        return $this->db->tableExists('project_maps')
            && $this->db->fieldExists('scope_type', 'project_maps')
            && $this->db->fieldExists('erp_source_id', 'project_maps')
            && $this->db->fieldExists('erp_head_id', 'project_maps')
            && $this->db->fieldExists('erp_subhead_id', 'project_maps');
    }

    public function projects(): array
    {
        return $this->db->table('portal_projects')->select('slug,name,published')->orderBy('name')->get()->getResultArray();
    }

    public function mappings(): array
    {
        if (!$this->db->tableExists('erp_project_mappings') || !$this->db->tableExists('erp_sources') || !$this->db->tableExists('erp_heads') || !$this->db->tableExists('erp_subheads')) return [];
        return $this->db->table('erp_project_mappings m')
            ->select('m.project_slug,m.erp_source_id,s.code AS source_code,s.name AS source_name,s.is_active AS source_active,m.erp_head_id,h.name AS head_name,m.erp_subhead_id,sh.name AS subhead_name,m.is_active,h.present AS head_present,sh.present AS subhead_present,h.smp_active AS head_smp_active,sh.smp_active AS subhead_smp_active')
            ->join('erp_sources s','s.id=m.erp_source_id','left')->join('erp_heads h','h.erp_source_id=m.erp_source_id AND h.erp_head_id=m.erp_head_id','left')
            ->join('erp_subheads sh','sh.erp_source_id=m.erp_source_id AND sh.erp_head_id=m.erp_head_id AND sh.erp_subhead_id=m.erp_subhead_id','left')
            ->orderBy('m.project_slug')->orderBy('s.name')->orderBy('h.name')->orderBy('sh.name')->get()->getResultArray();
    }

    public function find(int $id): ?array
    {
        return $this->db->table('project_maps m')->select('m.*,p.name AS project_name,p.published AS project_published')
            ->join('portal_projects p','p.slug=m.project_slug')->where('m.id',$id)->get()->getRowArray() ?: null;
    }
}
