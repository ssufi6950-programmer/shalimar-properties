<?php
declare(strict_types=1);

// Standalone checks for the pure upload validation and route-permission rules.
// This script does not bootstrap a DB connection or call an API.
if (!function_exists('env')) { function env($key,$default=null) { return $default; } }
require dirname(__DIR__,2).'/vendor/autoload.php';

use App\Filters\AdminPermission;
use App\Services\ProjectMapAssetStorage;
use App\Services\ProjectMapAssetValidator;
use App\Services\ProjectMapLabService;
use CodeIgniter\HTTP\Files\UploadedFile;

$settings=(new ReflectionClass(Config\ProjectMapLab::class))->newInstanceWithoutConstructor();
$validator=new ProjectMapAssetValidator($settings);
$temporary=[];
$check=static function(bool $condition,string $label):void { if(!$condition)throw new RuntimeException('FAIL: '.$label);echo "PASS: {$label}\n"; };
$upload=static function(string $bytes,string $name)use(&$temporary):UploadedFile {
    $path=tempnam(sys_get_temp_dir(),'pml_');if($path===false)throw new RuntimeException('Could not create test file.');
    file_put_contents($path,$bytes);$temporary[]=$path;
    return new class($path,$name,null,strlen($bytes),UPLOAD_ERR_OK) extends UploadedFile {
        public function isValid(): bool { return is_file($this->getTempName()); }
    };
};
$glb=static function(array $json,bool $invalidLength=false):string {
    $chunk=json_encode($json,JSON_UNESCAPED_SLASHES);$chunk.=str_repeat(' ',(4-(strlen($chunk)%4))%4);
    $chunkHeader=pack('V2',strlen($chunk),0x4E4F534A);
    if($invalidLength)$chunkHeader=pack('V2',strlen($chunk)+20,0x4E4F534A);
    $body=$chunkHeader.$chunk;
    return 'glTF'.pack('V2',2,12+strlen($body)).$body;
};

try {
    $check(!$settings->isEnabled(),'feature flag defaults off');
    $sqlPath=dirname(__DIR__,2).'/database/manual_sql/project-map-lab-phase2-final.sql';
    $sql=file_get_contents($sqlPath);
    $check(is_string($sql)&&strpos($sql,'COLLATE utf8mb4_general_ci')!==false,'final SQL matches verified portal project slug collation');
    $check(is_string($sql)&&strpos($sql,'INSERT IGNORE')===false&&strpos($sql,'CREATE TABLE IF NOT EXISTS')===false,'final SQL exposes conflicts and requires a fresh installation');
    $check(is_string($sql)&&strpos($sql,'FOREIGN KEY (id, draft_version_id)')!==false&&strpos($sql,'FOREIGN KEY (id, published_version_id)')!==false,'version pointers have same-map composite foreign keys');
    $check(is_string($sql)&&strpos($sql,'COALESCE(')!==false&&strpos($sql,'erp_mapping_verified IN (0,1)')!==false,'ERP mapping CHECK explicitly rejects NULL/invalid flag expressions');
    $check(AdminPermission::permissionFor('admin/project-map-lab/maps/new','GET')==='project_map_lab.create','create page requires create permission');
    $check(AdminPermission::permissionFor('admin/project-map-lab/maps/4/assets/9/download','GET')==='project_map_lab.manage_assets','private asset download requires asset permission');
    $check(AdminPermission::permissionFor('admin/project-map-lab/maps/4/assets/9/archive','POST')==='project_map_lab.manage_assets','asset archive is permission-gated');
    $check(AdminPermission::permissionFor('admin/project-map-lab/maps/4/viewer','GET')==='project_map_lab.view','private viewer page requires view permission');
    $check(AdminPermission::permissionFor('admin/project-map-lab/maps/4/viewer/models/9','GET')==='project_map_lab.manage_assets','private GLB delivery requires asset permission');
    $check(AdminPermission::permissionFor('admin/project-map-lab/maps/4/viewer/settings','POST')==='project_map_lab.edit','viewer settings save requires edit permission');
    $check(AdminPermission::permissionFor('admin/project-map-lab/maps/4/floors','POST')==='project_map_lab.manage_floors','floor changes are permission-gated');
    $filters=(new ReflectionClass(Config\Filters::class))->newInstanceWithoutConstructor();
    $check(in_array('admin/*',$filters->filters['csrf']['before'],true),'Admin state-changing routes retain the existing CSRF filter');
    $service=(new ReflectionClass(ProjectMapLabService::class))->newInstanceWithoutConstructor();
    $mapInput=(new ReflectionClass(ProjectMapLabService::class))->getMethod('mapInput');
    $mapInput->setAccessible(true);
    $validMap=$mapInput->invoke($service,['project_slug'=>'existing-smp-project','title'=>'Draft Map','map_type'=>'2d','default_view'=>'overview','scope_type'=>'sector','erp_source_id'=>1,'erp_head_id'=>1]);
    $check($validMap['project_slug']==='existing-smp-project','map configuration retains the selected existing project identity');
    try{$mapInput->invoke($service,['project_slug'=>'','title'=>'Draft Map']);throw new RuntimeException('An empty project identity was accepted.');}catch(ReflectionException $error){throw $error;}catch(Throwable $error){if($error instanceof RuntimeException&&$error->getMessage()==='An empty project identity was accepted.')throw $error;echo "PASS: empty project identity rejected\n";}
    $webRoot=sys_get_temp_dir().DIRECTORY_SEPARATOR.'pml-webroot-'.bin2hex(random_bytes(5));
    $privateRoot=sys_get_temp_dir().DIRECTORY_SEPARATOR.'pml-private-'.bin2hex(random_bytes(5));
    if(!mkdir($webRoot,0700,true))throw new RuntimeException('Could not create storage test web root.');
    $storage=new ProjectMapAssetStorage($privateRoot,$webRoot);
    $check($storage->isConfigured(),'absolute storage outside document root is accepted without creating it');
    $insideWebRoot=new ProjectMapAssetStorage($webRoot.DIRECTORY_SEPARATOR.'uploads',$webRoot);
    $check(!$insideWebRoot->isConfigured(),'storage inside document root is rejected');
    $check($storage->path('../../outside.pdf')===null,'storage rejects path traversal');
    $storageSource=tempnam(sys_get_temp_dir(),'pml_storage_');if($storageSource===false)throw new RuntimeException('Could not create storage test source.');
    $temporary[]=$storageSource;file_put_contents($storageSource,'storage test bytes');
    $stored=$storage->save($storageSource,'pdf');
    $check(is_file($stored['path'])&&$storage->path($stored['storage_key'])===$stored['path'],'private storage saves and resolves generated asset keys');
    $storage->removeNew($stored['storage_key']);
    if(is_dir($privateRoot))rmdir($privateRoot);
    if(is_dir($webRoot))rmdir($webRoot);

    $canvas=imagecreatetruecolor(1,1);ob_start();imagepng($canvas);$png=ob_get_clean();imagedestroy($canvas);
    $image=$validator->validate($upload((string)$png,'test.png'));
    $check($image['asset_type']==='image'&&$image['mime']==='image/png','valid PNG signature, MIME and decode pass');

    $validGlb=$validator->validate($upload($glb(['asset'=>['version'=>'2.0'],'scene'=>0,'scenes'=>[['nodes'=>[]]]]),'model.glb'));
    $check($validGlb['asset_type']==='glb','well-formed self-contained GLB v2 passes');

    $rejected=0;
    foreach([
        ['malformed GLB chunk bounds',$glb(['asset'=>['version'=>'2.0']],true)],
        ['external GLB URI',$glb(['asset'=>['version'=>'2.0'],'buffers'=>[['uri'=>'https://example.invalid/model.bin','byteLength'=>0]]])],
    ] as [$label,$bytes]) {
        try{$validator->validate($upload($bytes,'test.glb'));}catch(InvalidArgumentException){$rejected++;echo "PASS: {$label} rejected\n";}
    }
    $check($rejected===2,'malformed and external-resource GLBs are both rejected');

    try{$validator->validate($upload('not a PDF','spoofed.pdf'));throw new RuntimeException('Spoofed PDF was accepted.');}catch(InvalidArgumentException){echo "PASS: spoofed PDF rejected\n";}
    try{$validator->validate($upload($glb(['asset'=>['version'=>'2.0']]),'external.gltf'));throw new RuntimeException('External glTF was accepted.');}catch(InvalidArgumentException){echo "PASS: external glTF bundle rejected\n";}

    $small=(new ReflectionClass(Config\ProjectMapLab::class))->newInstanceWithoutConstructor();$small->glbMaxBytes=16;$limited=new ProjectMapAssetValidator($small);
    try{$limited->validate($upload($glb(['asset'=>['version'=>'2.0']]),'large.glb'));throw new RuntimeException('Oversized GLB was accepted.');}catch(InvalidArgumentException){echo "PASS: configured upload limit enforced\n";}
} finally {
    foreach($temporary as $path)if(is_file($path))unlink($path);
}
