<?php
declare(strict_types=1);

namespace App\Services;

use App\Models\ProjectMapModel;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\HTTP\Files\UploadedFile;
use DomainException;
use InvalidArgumentException;

final class ProjectMapLabService
{
    private ProjectMapModel $maps;
    private ProjectMapAssetStorage $storage;

    public function __construct(private BaseConnection $db)
    {
        $this->maps=new ProjectMapModel($db);$this->storage=new ProjectMapAssetStorage();
    }

    public function schemaReady(): bool { return $this->maps->schemaReady(); }
    public function storageReady(): bool { return $this->storage->isConfigured(); }
    public function projects(): array { return $this->maps->projects(); }
    public function mappings(): array { return $this->maps->mappings(); }

    public function dashboard(): array
    {
        if (!$this->schemaReady()) return ['initialized'=>false,'stats'=>null,'maps'=>[],'assets'=>[]];
        $db=$this->db;
        $stats=[
            'maps'=>(int)$db->table('project_maps')->countAllResults(),
            'drafts'=>(int)$db->table('project_maps')->where('status','draft')->countAllResults(),
            'with_glb'=>(int)$db->query("SELECT COUNT(*) AS total FROM project_maps m WHERE EXISTS (SELECT 1 FROM project_map_assets a WHERE a.map_id=m.id AND a.asset_type='glb' AND a.archived_at IS NULL)")->getRow('total'),
            'pending_model'=>(int)$db->query("SELECT COUNT(*) AS total FROM project_maps m WHERE NOT EXISTS (SELECT 1 FROM project_map_assets a WHERE a.map_id=m.id AND a.asset_type='glb' AND a.archived_at IS NULL)")->getRow('total'),
            'source_assets'=>(int)$db->table('project_map_assets')->where('archived_at',null)->whereIn('asset_type',['pdf','image'])->countAllResults(),
        ];
        $scope=$this->maps->scopeSchemaReady();
        $scopeFields=$scope?",m.scope_type,m.erp_source_id,m.erp_head_id,m.erp_subhead_id,h.name AS scope_head_name,sh.name AS scope_subhead_name,s.code AS scope_source_code":"";
        $scopeJoins=$scope?" LEFT JOIN erp_sources s ON s.id=m.erp_source_id LEFT JOIN erp_heads h ON h.erp_source_id=m.erp_source_id AND h.erp_head_id=m.erp_head_id LEFT JOIN erp_subheads sh ON sh.erp_source_id=m.erp_source_id AND sh.erp_head_id=m.erp_head_id AND sh.erp_subhead_id=m.erp_subhead_id":"";
        $maps=$db->query("SELECT m.id,m.project_slug,m.map_key,m.title,m.map_type,m.status,m.updated_at,p.name AS project_name{$scopeFields},(SELECT COUNT(*) FROM project_map_assets a WHERE a.map_id=m.id AND a.archived_at IS NULL AND a.asset_type='glb') AS glb_count,(SELECT COUNT(*) FROM project_map_assets a WHERE a.map_id=m.id AND a.archived_at IS NULL AND a.asset_type<>'glb') AS source_count,(SELECT COUNT(*) FROM project_map_floors f WHERE f.map_id=m.id AND f.archived_at IS NULL) AS floor_count FROM project_maps m JOIN portal_projects p ON p.slug=m.project_slug{$scopeJoins} ORDER BY m.updated_at DESC,m.id DESC")->getResultArray();
        foreach($maps as &$map)$map['scope_label']=match($map['scope_type']??'project'){'sector'=>trim(($map['scope_head_name']??'').' · '.($map['scope_source_code']??'')),'subhead'=>trim(($map['scope_subhead_name']??'').' · '.($map['scope_source_code']??'')),default=>'Whole project'};unset($map);
        return ['initialized'=>true,'stats'=>$stats,'maps'=>$maps,'assets'=>[]];
    }

    public function listMaps(): array { return $this->dashboard()['maps']; }

    public function createMap(array $input,int $actor): int
    {
        $data=$this->mapInput($input);
        if (!$this->db->table('portal_projects')->where('slug',$data['project_slug'])->countAllResults()) throw new InvalidArgumentException('Select an existing SMP project.');
        $scopeSchema=$this->maps->scopeSchemaReady();
        if(!$scopeSchema&&$data['scope_type']!=='project')throw new DomainException('Apply the Project Map Lab scope upgrade SQL before creating sector or subhead maps.');
        $this->validateScope($data);
        $slug=trim((string)$this->db->table('portal_projects')->select('slug')->where('slug',$data['project_slug'])->get()->getRow('slug'));
        if($slug==='')throw new InvalidArgumentException('Select an existing SMP project.');
        $key=$this->mapKey($data['title']);
        $this->db->transBegin();
        try {
            $row=[
                'project_slug'=>$data['project_slug'],'map_key'=>$key,'title'=>$data['title'],'description'=>$data['description'],
                'map_type'=>$data['map_type'],'default_view'=>$data['default_view'],'status'=>'draft','notes'=>$data['notes'],
                'camera_json'=>'{}','appearance_json'=>'{}','created_by'=>$actor,'updated_by'=>$actor,
                'created_at'=>date('Y-m-d H:i:s'),'updated_at'=>date('Y-m-d H:i:s'),
            ];if($scopeSchema)$row+=['scope_type'=>$data['scope_type'],'erp_source_id'=>$data['erp_source_id'],'erp_head_id'=>$data['erp_head_id'],'erp_subhead_id'=>$data['erp_subhead_id']];
            $this->db->table('project_maps')->insert($row);
            $id=(int)$this->db->insertID();$this->writeSnapshot($id,$actor);
            if(!$this->db->transStatus())throw new \RuntimeException('Project map database transaction failed.');
            $this->db->transCommit();return $id;
        } catch(\Throwable $error) { $this->db->transRollback();throw $error; }
    }

    public function updateMap(int $id,array $input,int $actor): void
    {
        if(!$this->maps->find($id))throw new DomainException('Project map not found.');
        $existing=$this->maps->find($id);$input['scope_type']=$existing['scope_type']??'project';$input['erp_source_id']=$existing['erp_source_id']??null;$input['erp_head_id']=$existing['erp_head_id']??null;$input['erp_subhead_id']=$existing['erp_subhead_id']??null;
        $data=$this->mapInput($input,true);
        $this->db->transBegin();
        try {
            $this->db->table('project_maps')->where('id',$id)->update([
                'title'=>$data['title'],'description'=>$data['description'],'map_type'=>$data['map_type'],
                'default_view'=>$data['default_view'],'notes'=>$data['notes'],'updated_by'=>$actor,'updated_at'=>date('Y-m-d H:i:s'),
            ]);
            $this->writeSnapshot($id,$actor);
            if(!$this->db->transStatus())throw new \RuntimeException('Project map database transaction failed.');
            $this->db->transCommit();
        }catch(\Throwable $error){$this->db->transRollback();throw $error;}
    }

    public function findMap(int $id): ?array
    {
        $map=$this->maps->find($id);if(!$map)return null;
        if($this->maps->scopeSchemaReady()&&($map['scope_type']??'project')!=='project'){
            $map['scope_head_name']=$this->db->table('erp_heads')->select('name')->where('erp_source_id',$map['erp_source_id'])->where('erp_head_id',$map['erp_head_id'])->get()->getRow('name')??'';
            $map['scope_subhead_name']=$this->db->table('erp_subheads')->select('name')->where('erp_source_id',$map['erp_source_id'])->where('erp_head_id',$map['erp_head_id'])->where('erp_subhead_id',$map['erp_subhead_id'])->get()->getRow('name')??'';
            $map['scope_source_code']=$this->db->table('erp_sources')->select('code')->where('id',$map['erp_source_id'])->get()->getRow('code')??'';
        }
        $map['scope_label']=match($map['scope_type']??'project'){'sector'=>trim(($map['scope_head_name']??'').' · '.($map['scope_source_code']??'')),'subhead'=>trim(($map['scope_subhead_name']??'').' · '.($map['scope_source_code']??'')),default=>'Whole project'};
        return $map;
    }

    public function assets(int $mapId,bool $includeArchived=true): array
    {
        $query=$this->db->table('project_map_assets')->where('map_id',$mapId)->orderBy('asset_group_key')->orderBy('revision','DESC');
        if(!$includeArchived)$query->where('archived_at',null);
        return $query->get()->getResultArray();
    }

    public function viewerModels(int $mapId): array
    {
        return array_values(array_filter($this->assets($mapId,false),static fn(array $asset):bool=>$asset['asset_type']==='glb'&&$asset['asset_role']==='realistic_model'));
    }

    public function saveViewerSettings(int $mapId,array $input,int $actor): void
    {
        $map=$this->maps->find($mapId);if(!$map)throw new DomainException('Project map not found.');
        if(($map['status']??'')!=='draft')throw new DomainException('Viewer settings can only be saved on a draft map.');
        $camera=$this->decodeViewerJson($input['camera_json']??null,'camera');
        $appearance=$this->decodeViewerJson($input['appearance_json']??null,'appearance');
        $position=$camera['position']??null;$target=$camera['target']??null;$fov=$camera['fov']??45;
        foreach([$position,$target]as$vector){if(!is_array($vector)||array_keys($vector)!==[0,1,2])throw new InvalidArgumentException('Camera position and target must each contain three coordinates.');foreach($vector as$value)if(!is_numeric($value)||!is_finite((float)$value)||(float)$value < -100000||(float)$value > 100000)throw new InvalidArgumentException('Camera coordinates must be finite numbers in the accepted range.');}
        if(!is_numeric($fov)||!is_finite((float)$fov)||(float)$fov<20||(float)$fov>80)throw new InvalidArgumentException('Camera field of view must be between 20 and 80 degrees.');
        $background=$appearance['background']??'#e8efea';$mode=$appearance['mode']??'day';$ambient=$appearance['ambient']??1.05;$directional=$appearance['directional']??1.6;
        if(!is_string($background)||!preg_match('/\A#[a-fA-F0-9]{6}\z/D',$background)||!in_array($mode,['day','night'],true))throw new InvalidArgumentException('Choose a supported background color and day/night appearance.');
        foreach(['ambient'=>$ambient,'directional'=>$directional]as$label=>$value)if(!is_numeric($value)||!is_finite((float)$value)||(float)$value<0||(float)$value>4)throw new InvalidArgumentException('The '.$label.' light intensity must be between 0 and 4.');
        foreach(['shadows','grid']as$key)if(!is_bool($appearance[$key]??null))throw new InvalidArgumentException('Shadow and grid settings must be true or false.');

        $cameraJson=$this->decodeStoredObject((string)($map['camera_json']??'{}'),'camera');
        $appearanceJson=$this->decodeStoredObject((string)($map['appearance_json']??'{}'),'appearance');
        $cameraJson['viewer']=['position'=>array_map('floatval',$position),'target'=>array_map('floatval',$target),'fov'=>(float)$fov];
        $appearanceJson['viewer']=['background'=>strtolower($background),'mode'=>$mode,'ambient'=>(float)$ambient,'directional'=>(float)$directional,'shadows'=>$appearance['shadows'],'grid'=>$appearance['grid']];

        $this->db->transBegin();
        try{
            $this->db->table('project_maps')->where('id',$mapId)->update([
                'camera_json'=>json_encode($cameraJson,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES),
                'appearance_json'=>json_encode($appearanceJson,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES),
                'updated_by'=>$actor,'updated_at'=>date('Y-m-d H:i:s'),
            ]);
            $this->writeSnapshot($mapId,$actor);
            if(!$this->db->transStatus())throw new \RuntimeException('Viewer settings could not be saved.');
            $this->db->transCommit();
        }catch(\Throwable $error){$this->db->transRollback();throw$error;}
    }

    private function decodeViewerJson($value,string $label): array
    {
        if(!is_string($value)||strlen($value)>8192)throw new InvalidArgumentException('Viewer '.$label.' settings are missing or too large.');
        try{$decoded=json_decode($value,true,8,JSON_THROW_ON_ERROR);}catch(\JsonException $error){throw new InvalidArgumentException('Viewer '.$label.' settings contain invalid JSON.',0,$error);}
        if(!is_array($decoded))throw new InvalidArgumentException('Viewer '.$label.' settings must be a JSON object.');
        return $decoded;
    }

    private function decodeStoredObject(string $value,string $label): array
    {
        if(trim($value)==='')return[];
        try{$decoded=json_decode($value,true,32,JSON_THROW_ON_ERROR);}catch(\JsonException $error){throw new DomainException('Existing '.$label.' settings are invalid JSON; nothing was changed.',0,$error);}
        if(!is_array($decoded))throw new DomainException('Existing '.$label.' settings are not a JSON object; nothing was changed.');
        return $decoded;
    }

    public function floors(int $mapId,bool $includeArchived=true): array
    {
        $query=$this->db->table('project_map_floors')->where('map_id',$mapId)->orderBy('display_order')->orderBy('id');
        if(!$includeArchived)$query->where('archived_at',null);
        return $query->get()->getResultArray();
    }

    public function versions(int $mapId): array
    {
        return $this->db->table('project_map_versions')->where('map_id',$mapId)->orderBy('version_number','DESC')->get()->getResultArray();
    }

    public function readiness(int $mapId): array
    {
        $map=$this->maps->find($mapId);if(!$map)throw new DomainException('Project map not found.');
        $assets=$this->assets($mapId,false);$floors=$this->floors($mapId,false);
        $roles=array_column($assets,'asset_role');
        return [
            ['label'=>'Existing SMP project selected','state'=>'ready','detail'=>$map['project_name']],
            ['label'=>'PDF floor plan uploaded','state'=>in_array('floor_plan',$roles,true)?'ready':'missing','detail'=>in_array('floor_plan',$roles,true)?'A validated floor plan PDF is stored privately.':'Upload the approved floor plan PDF.'],
            ['label'=>'Architectural reference images uploaded','state'=>array_intersect($roles,['architectural_render','reference_image'])?'ready':'missing','detail'=>array_intersect($roles,['architectural_render','reference_image'])?'Validated image assets are stored privately.':'Upload one or more approved reference renders.'],
            ['label'=>'GLB model uploaded','state'=>in_array('realistic_model',$roles,true)?'ready':'pending','detail'=>in_array('realistic_model',$roles,true)?'A self-contained GLB has passed structural checks.':'Model upload is pending.'],
            ['label'=>'Interactive viewer implemented','state'=>'ready','detail'=>'The private draft viewer supports GLB revision selection, inspection and camera controls.'],
            ['label'=>'Validated GLB revision available','state'=>in_array('realistic_model',$roles,true)?'ready':'pending','detail'=>in_array('realistic_model',$roles,true)?'At least one active GLB revision is available to the private viewer.':'Upload a self-contained GLB revision; the demonstration fixture is not attached to this map.'],
            ['label'=>'Model loaded in browser','state'=>'pending','detail'=>'Browser load status is session-local and is shown inside the Viewer tab; it is not saved as map readiness.'],
            ['label'=>'Floor configuration present','state'=>$floors?'ready':'pending','detail'=>$floors?count($floors).' active floor(s) configured.':'Add generic floor labels when available.'],
            ['label'=>'ERP property mapping','state'=>'pending','detail'=>'Mapping validation is reserved for a later phase; no live inventory was fetched.'],
            ['label'=>'Publication','state'=>'unavailable','detail'=>'Public map access and public asset delivery remain disabled.'],
        ];
    }

    public function uploadAsset(int $mapId,UploadedFile $file,array $input,int $actor): int
    {
        $map=$this->maps->find($mapId);if(!$map)throw new DomainException('Project map not found.');
        $title=trim((string)($input['title']??''));$description=trim((string)($input['description']??''));
        if($title===''||mb_strlen($title)>150)throw new InvalidArgumentException('Asset title is required and must be 150 characters or fewer.');
        if(mb_strlen($description)>1000)throw new InvalidArgumentException('Asset description must be 1,000 characters or fewer.');
        $assetRole=(string)($input['asset_role']??'');
        $floorId=isset($input['floor_id'])&&$input['floor_id']!==''?(int)$input['floor_id']:null;
        if($floorId!==null&&!$this->db->table('project_map_floors')->where('id',$floorId)->where('map_id',$mapId)->where('archived_at',null)->countAllResults())throw new InvalidArgumentException('Choose an active floor belonging to this map.');
        $revisionOf=isset($input['revision_of'])?(int)$input['revision_of']:0;
        $group=bin2hex(random_bytes(32));$revision=1;
        if($revisionOf>0){$previous=$this->db->table('project_map_assets')->where('id',$revisionOf)->where('map_id',$mapId)->where('archived_at',null)->get()->getRowArray();if(!$previous)throw new InvalidArgumentException('The asset revision target is not active or does not belong to this map.');$group=$previous['asset_group_key'];$revision=(int)$this->db->table('project_map_assets')->selectMax('revision')->where('asset_group_key',$group)->get()->getRow('revision')+1;}
        $validated=(new ProjectMapAssetValidator())->validate($file);
        $allowedRoles=['pdf'=>['floor_plan','supporting_pdf'],'image'=>['architectural_render','reference_image'],'glb'=>['realistic_model']];
        if(!in_array($assetRole,$allowedRoles[$validated['asset_type']],true))throw new InvalidArgumentException('Choose an asset role that matches the validated file type.');
        if($revisionOf>0&&($validated['asset_type']!==$previous['asset_type']||$assetRole!==$previous['asset_role']))throw new InvalidArgumentException('A new revision must keep the same validated asset type and role.');
        $stored=$this->storage->save($file->getTempName(),$validated['extension']);
        try {
            $this->db->transBegin();
            $now=date('Y-m-d H:i:s');
            $this->db->table('project_map_assets')->insert([
                'map_id'=>$mapId,'floor_id'=>$floorId,'asset_group_key'=>$group,'revision'=>$revision,
                'original_filename'=>mb_substr(basename(str_replace('\\','/',$file->getClientName())),0,255),
                'storage_key'=>$stored['storage_key'],'asset_type'=>$validated['asset_type'],'asset_role'=>$assetRole,'validated_mime'=>$validated['mime'],
                'file_size'=>$validated['size'],'sha256'=>$validated['sha256'],'title'=>$title,'description'=>$description,
                'uploaded_by'=>$actor,'archived_at'=>null,'created_at'=>$now,'updated_at'=>$now,
            ]);
            $assetId=(int)$this->db->insertID();$this->writeSnapshot($mapId,$actor);
            if(!$this->db->transStatus())throw new \RuntimeException('Asset metadata could not be committed.');
            $this->db->transCommit();return $assetId;
        }catch(\Throwable $error){$this->db->transRollback();$this->storage->removeNew($stored['storage_key']);throw $error;}
    }

    public function archiveAsset(int $assetId,int $mapId,int $actor): void
    {
        $asset=$this->db->table('project_map_assets')->where('id',$assetId)->where('map_id',$mapId)->get()->getRowArray();
        if(!$asset)throw new DomainException('Asset not found for this map.');
        if($asset['archived_at']!==null)return;
        $this->db->transBegin();try{$this->db->table('project_map_assets')->where('id',$assetId)->update(['archived_at'=>date('Y-m-d H:i:s'),'updated_at'=>date('Y-m-d H:i:s')]);$this->writeSnapshot($mapId,$actor);if(!$this->db->transStatus())throw new \RuntimeException('Asset could not be archived.');$this->db->transCommit();}catch(\Throwable $e){$this->db->transRollback();throw $e;}
    }

    public function saveFloor(int $mapId,array $input,int $actor): void
    {
        if(!$this->maps->find($mapId))throw new DomainException('Project map not found.');
        $name=trim((string)($input['name']??''));$code=strtoupper(trim((string)($input['code']??'')));$notes=trim((string)($input['notes']??''));
        if($name===''||mb_strlen($name)>120)throw new InvalidArgumentException('Floor name is required and must be 120 characters or fewer.');
        if($code===''||!preg_match('/\A[A-Z0-9][A-Z0-9_-]{0,29}\z/D',$code))throw new InvalidArgumentException('Use a floor code with 1 to 30 letters, numbers, underscores or hyphens.');
        if(mb_strlen($notes)>1000)throw new InvalidArgumentException('Floor notes must be 1,000 characters or fewer.');
        $height=$this->optionalMeasurement($input['height']??'','height');$elevation=$this->optionalMeasurement($input['elevation']??'','elevation');
        $id=(int)($input['id']??0);$row=['name'=>$name,'code'=>$code,'display_order'=>max(0,min(9999,(int)($input['display_order']??0))),'height'=>$height,'elevation'=>$elevation,'block_reference'=>mb_substr(trim((string)($input['block_reference']??'')),0,100),'sector_reference'=>mb_substr(trim((string)($input['sector_reference']??'')),0,100),'notes'=>$notes,'updated_by'=>$actor,'updated_at'=>date('Y-m-d H:i:s')];
        $this->db->transBegin();
        try {
            if($id){if(!$this->db->table('project_map_floors')->where('id',$id)->where('map_id',$mapId)->where('archived_at',null)->countAllResults())throw new InvalidArgumentException('The active floor does not belong to this map.');$this->db->table('project_map_floors')->where('id',$id)->update($row);}else{$row+=['map_id'=>$mapId,'archived_at'=>null,'created_by'=>$actor,'created_at'=>date('Y-m-d H:i:s')];$this->db->table('project_map_floors')->insert($row);}
            $this->writeSnapshot($mapId,$actor);if(!$this->db->transStatus())throw new \RuntimeException('Floor details could not be saved.');$this->db->transCommit();
        }catch(\Throwable $error){$this->db->transRollback();throw $error;}
    }

    public function archiveFloor(int $floorId,int $actor): int
    {
        $floor=$this->db->table('project_map_floors')->where('id',$floorId)->where('archived_at',null)->get()->getRowArray();if(!$floor)throw new DomainException('Active floor not found.');
        if($this->db->table('project_map_assets')->where('floor_id',$floorId)->where('archived_at',null)->countAllResults())throw new DomainException('Move or archive the floor assets before archiving this floor.');
        $this->db->transBegin();try{$this->db->table('project_map_floors')->where('id',$floorId)->update(['archived_at'=>date('Y-m-d H:i:s'),'updated_by'=>$actor,'updated_at'=>date('Y-m-d H:i:s')]);$this->writeSnapshot((int)$floor['map_id'],$actor);if(!$this->db->transStatus())throw new \RuntimeException('Floor could not be archived.');$this->db->transCommit();return(int)$floor['map_id'];}catch(\Throwable $error){$this->db->transRollback();throw $error;}
    }

    public function reorderFloor(int $floorId,array $input,int $actor): int
    {
        $floor=$this->db->table('project_map_floors')->where('id',$floorId)->where('archived_at',null)->get()->getRowArray();if(!$floor)throw new DomainException('Active floor not found.');
        $order=filter_var($input['display_order']??null,FILTER_VALIDATE_INT);if($order===false||$order<0||$order>9999)throw new InvalidArgumentException('Display order must be from 0 to 9,999.');
        $this->db->transBegin();try{$this->db->table('project_map_floors')->where('id',$floorId)->update(['display_order'=>$order,'updated_by'=>$actor,'updated_at'=>date('Y-m-d H:i:s')]);$this->writeSnapshot((int)$floor['map_id'],$actor);if(!$this->db->transStatus())throw new \RuntimeException('Floor order could not be saved.');$this->db->transCommit();return(int)$floor['map_id'];}catch(\Throwable $error){$this->db->transRollback();throw $error;}
    }

    public function authorizedAsset(int $assetId,int $mapId): ?array
    {
        return $this->db->table('project_map_assets')->where('id',$assetId)->where('map_id',$mapId)->get()->getRowArray()?:null;
    }

    public function assetPath(array $asset): ?string { return $this->storage->path((string)$asset['storage_key']); }

    private function mapInput(array $input,bool $allowProjectScope=false): array
    {
        $slug=trim((string)($input['project_slug']??''));$title=trim((string)($input['title']??''));$description=trim((string)($input['description']??''));$notes=trim((string)($input['notes']??''));
        $types=['2d','basic_3d','realistic_3d','hybrid'];$views=['overview','2d','3d','floorplan'];
        $type=(string)($input['map_type']??'2d');$view=(string)($input['default_view']??'overview');
        if($slug===''||mb_strlen($slug)>160)throw new InvalidArgumentException('Select an existing SMP project.');
        if($title===''||mb_strlen($title)>150)throw new InvalidArgumentException('Map title is required and must be 150 characters or fewer.');
        if(mb_strlen($description)>2000||mb_strlen($notes)>2000)throw new InvalidArgumentException('Description and notes must be 2,000 characters or fewer.');
        if(!in_array($type,$types,true)||!in_array($view,$views,true))throw new InvalidArgumentException('Choose a supported map type and default view.');
        $scope=(string)($input['scope_type']??'');if($allowProjectScope&&$scope==='')$scope='project';$validScopes=$allowProjectScope?['project','sector','subhead']:['sector','subhead'];if(!in_array($scope,$validScopes,true))throw new InvalidArgumentException('Choose a sector/head or subhead scope for this map.');
        $source=isset($input['erp_source_id'])&&$input['erp_source_id']!==''?(int)$input['erp_source_id']:null;$head=isset($input['erp_head_id'])&&$input['erp_head_id']!==''?(int)$input['erp_head_id']:null;$subhead=isset($input['erp_subhead_id'])&&$input['erp_subhead_id']!==''?(int)$input['erp_subhead_id']:null;
        if($scope==='project'){$source=$head=$subhead=null;}elseif($scope==='sector'){$subhead=null;if(!$source||!$head)throw new InvalidArgumentException('Choose an ERP source and sector/head for this map.');}elseif(!$source||!$head||!$subhead)throw new InvalidArgumentException('Choose an ERP source, sector/head and subhead for this map.');
        return ['project_slug'=>$slug,'title'=>$title,'description'=>$description,'notes'=>$notes,'map_type'=>$type,'default_view'=>$view,'scope_type'=>$scope,'erp_source_id'=>$source,'erp_head_id'=>$head,'erp_subhead_id'=>$subhead];
    }

    private function validateScope(array $data): void
    {
        if($data['scope_type']==='project')return;
        if(!$this->db->tableExists('erp_project_mappings'))throw new InvalidArgumentException('ERP project mappings are unavailable; only project-wide maps can be created.');
        $sql='SELECT m.id FROM erp_project_mappings m JOIN erp_sources s ON s.id=m.erp_source_id JOIN erp_heads h ON h.erp_source_id=m.erp_source_id AND h.erp_head_id=m.erp_head_id JOIN erp_subheads sh ON sh.erp_source_id=m.erp_source_id AND sh.erp_head_id=m.erp_head_id AND sh.erp_subhead_id=m.erp_subhead_id WHERE m.project_slug=? AND m.erp_source_id=? AND m.erp_head_id=? AND m.is_active=1 AND s.is_active=1 AND h.present=1 AND sh.present=1 AND BINARY h.smp_active=BINARY \'yes\' AND BINARY sh.smp_active=BINARY \'yes\'';
        $params=[$data['project_slug'],$data['erp_source_id'],$data['erp_head_id']];if($data['scope_type']==='subhead'){$sql.=' AND m.erp_subhead_id=?';$params[]=$data['erp_subhead_id'];}
        if(!$this->db->query($sql.' LIMIT 1',$params)->getRowArray())throw new InvalidArgumentException('The selected sector/subhead is not actively mapped to this SMP project.');
    }

    private function mapKey(string $title): string
    {
        $base=strtolower(trim(preg_replace('/[^A-Za-z0-9]+/','-',iconv('UTF-8','ASCII//TRANSLIT//IGNORE',$title)?:$title),'-'));
        $base=substr($base?:'map',0,70);
        return $base.'-'.bin2hex(random_bytes(4));
    }

    private function optionalMeasurement($value,string $label): ?string
    {
        if($value===null||trim((string)$value)==='')return null;
        if(!is_numeric($value)||!is_finite((float)$value)||($label==='height'&&(float)$value<0)||(float)$value < -10000||(float)$value > 100000)throw new InvalidArgumentException(ucfirst($label).' must be a number within the accepted range.');
        return number_format((float)$value,3,'.','');
    }

    private function writeSnapshot(int $mapId,int $actor): void
    {
        // createMap inserts the parent map with nullable version pointers first.
        // Keep version insertion and pointer update in the caller's transaction so
        // the same-map composite FKs are satisfied without exposing a partial map.
        $map=$this->db->table('project_maps')->where('id',$mapId)->get()->getRowArray();if(!$map)throw new DomainException('Project map not found.');
        $floors=$this->floors($mapId);$assets=$this->assets($mapId);$units=$this->db->table('project_map_units')->where('map_id',$mapId)->get()->getResultArray();$objects=$this->db->table('project_map_unit_objects')->where('map_id',$mapId)->get()->getResultArray();
        $mapSnapshot=['project_slug'=>$map['project_slug'],'map_key'=>$map['map_key'],'title'=>$map['title'],'description'=>$map['description'],'map_type'=>$map['map_type'],'default_view'=>$map['default_view'],'status'=>'draft','camera_json'=>$map['camera_json'],'appearance_json'=>$map['appearance_json'],'notes'=>$map['notes']];
        if($this->maps->scopeSchemaReady())$mapSnapshot+=['scope_type'=>$map['scope_type'],'erp_source_id'=>$map['erp_source_id'],'erp_head_id'=>$map['erp_head_id'],'erp_subhead_id'=>$map['erp_subhead_id']];
        $snapshot=['map'=>$mapSnapshot,'floors'=>$floors,'units'=>$units,'objects'=>$objects,'assets'=>array_map(static function(array $asset):array{unset($asset['id'],$asset['map_id'],$asset['created_at'],$asset['updated_at']);return $asset;},$assets)];
        $version=(int)$this->db->table('project_map_versions')->selectMax('version_number')->where('map_id',$mapId)->get()->getRow('version_number')+1;
        $this->db->table('project_map_versions')->insert(['map_id'=>$mapId,'version_number'=>$version,'version_state'=>'draft','snapshot_json'=>json_encode($snapshot,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE),'created_by'=>$actor,'created_at'=>date('Y-m-d H:i:s')]);
        $this->db->table('project_maps')->where('id',$mapId)->update(['draft_version_id'=>(int)$this->db->insertID(),'updated_by'=>$actor,'updated_at'=>date('Y-m-d H:i:s')]);
    }
}
