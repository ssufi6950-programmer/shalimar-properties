<?php
declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

final class ProjectMapFloorModel extends Model
{
    protected $table = 'project_map_floors';
    protected $primaryKey = 'id';
    protected $returnType = 'array';
    protected $allowedFields = ['map_id','name','code','display_order','height','elevation','block_reference','sector_reference','notes','archived_at','created_by','updated_by'];
    protected $useTimestamps = true;
}
