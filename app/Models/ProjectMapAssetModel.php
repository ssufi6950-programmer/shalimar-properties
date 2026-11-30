<?php
declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

final class ProjectMapAssetModel extends Model
{
    protected $table = 'project_map_assets';
    protected $primaryKey = 'id';
    protected $returnType = 'array';
    protected $allowedFields = ['map_id','floor_id','asset_group_key','revision','original_filename','storage_key','asset_type','asset_role','validated_mime','file_size','sha256','title','description','uploaded_by','archived_at'];
    protected $useTimestamps = true;
}
