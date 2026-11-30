<?php
declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

final class ProjectMapVersionModel extends Model
{
    protected $table = 'project_map_versions';
    protected $primaryKey = 'id';
    protected $returnType = 'array';
    protected $allowedFields = ['map_id','version_number','version_state','snapshot_json','created_by','created_at'];
    protected $useTimestamps = false;
}
