<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Services\ProjectMapLabService;
use CodeIgniter\Exceptions\PageNotFoundException;
use DomainException;
use InvalidArgumentException;

final class ProjectMapLab extends \App\Controllers\BaseController
{
    protected $helpers=['url','form','admin'];
    private ?ProjectMapLabService $service=null;

    private function enabled(): void
    {
        if(!config('ProjectMapLab')->isEnabled())throw PageNotFoundException::forPageNotFound();
    }

    private function service(): ProjectMapLabService
    {
        return $this->service??=new ProjectMapLabService(db_connect());
    }

    private function requirePermission(string $permission): void
    {
        $this->enabled();if(!can('project_map_lab.'.$permission))throw new \App\Exceptions\AdminAuthorizationException('Project Map Lab access denied.');
    }

    private function requireSchema(): bool { return $this->service()->schemaReady(); }

    private function render(string $view,array $data)
    {
        return view('admin/project_map_lab/'.$view,$data+['pageTitle'=>'Project Map Lab','tab'=>'project-map-lab','mapLabEnabled'=>true]);
    }

    private function mapOr404(int $id): array
    {
        if(!$this->requireSchema())throw new \RuntimeException('Project Map Lab database tables are not installed. Execute the supplied SQL file manually, then reload.');
        $map=$this->service()->findMap($id);if(!$map)throw PageNotFoundException::forPageNotFound();return $map;
    }

    private function redirectMap(int $id,string $section=''): \CodeIgniter\HTTP\RedirectResponse
    {
        return redirect()->to(site_url('admin/project-map-lab/maps/'.$id.($section?'/'.$section:'')));
    }

    public function index()
    {
        $this->requirePermission('view');
        try{return $this->render('dashboard',$this->service()->dashboard());}
        catch(\Throwable $error){log_message('error','Project Map Lab dashboard unavailable: {type}',['type'=>get_class($error)]);return $this->render('dashboard',['initialized'=>false,'stats'=>null,'maps'=>[],'assets'=>[],'loadError'=>'Project Map Lab could not read its database state. No records were changed.']);}
    }

    public function maps()
    {
        $this->requirePermission('view');
        try{$data=$this->service()->dashboard();return $this->render('maps',$data);}
        catch(\Throwable $error){log_message('error','Project Map Lab list unavailable: {type}',['type'=>get_class($error)]);return $this->render('maps',['initialized'=>false,'maps'=>[],'loadError'=>'Project Map Lab could not read its database state.']);}
    }

    public function create()
    {
        $this->requirePermission('create');
        try{return $this->render('create',['initialized'=>$this->requireSchema(),'projects'=>$this->service()->projects(),'mappings'=>$this->service()->mappings(),'errors'=>[],'old'=>[]]);}
        catch(\Throwable $error){log_message('error','Project Map Lab create form unavailable: {type}',['type'=>get_class($error)]);return $this->render('create',['initialized'=>false,'projects'=>[],'mappings'=>[],'errors'=>['Project data is unavailable. Check the SMP database schema.'],'old'=>[]]);}
    }

    public function store()
    {
        $this->requirePermission('create');
        if(!$this->requireSchema()){session()->setFlashdata('error','Project Map Lab tables are not installed. Run the provided SQL manually first.');return redirect()->back()->withInput();}
        try{$id=$this->service()->createMap($this->request->getPost(),(int)admin_user()['id']);log_message('info','Project Map Lab draft created: map_id={id} actor_id={actor}',['id'=>$id,'actor'=>admin_user()['id']]);session()->setFlashdata('success','Draft map created. No inventory was fetched and publication is disabled.');return $this->redirectMap($id);}
        catch(InvalidArgumentException|DomainException $error){session()->setFlashdata('error',$error->getMessage());return redirect()->back()->withInput();}
        catch(\Throwable $error){log_message('error','Project Map Lab map creation failed: {type}',['type'=>get_class($error)]);session()->setFlashdata('error','The map draft could not be saved. Check the supplied schema and try again.');return redirect()->back()->withInput();}
    }

    public function show(int $id)
    {
        $this->requirePermission('view');
        try{$map=$this->mapOr404($id);return $this->render('detail',['map'=>$map,'readiness'=>$this->service()->readiness($id),'mappings'=>$this->service()->mappings(),'initialized'=>true]);}
        catch(PageNotFoundException $error){throw $error;}
        catch(\Throwable $error){log_message('error','Project Map Lab detail unavailable: map_id={id} type={type}',['id'=>$id,'type'=>get_class($error)]);return $this->render('error',['message'=>'The map configuration is unavailable. Confirm the manual SQL has been applied.']);}
    }

    public function update(int $id)
    {
        $this->requirePermission('edit');$map=$this->mapOr404($id);
        try{$input=$this->request->getPost();$input['project_slug']=$map['project_slug'];$this->service()->updateMap($id,$input,(int)admin_user()['id']);session()->setFlashdata('success','Draft map configuration saved as a new version.');}
        catch(InvalidArgumentException|DomainException $error){session()->setFlashdata('error',$error->getMessage());}
        catch(\Throwable $error){log_message('error','Project Map Lab configuration save failed: map_id={id} type={type}',['id'=>$id,'type'=>get_class($error)]);session()->setFlashdata('error','Map settings could not be saved.');}
        return $this->redirectMap($id);
    }

    public function assets(int $id)
    {
        $this->requirePermission('view');
        try{$map=$this->mapOr404($id);$service=$this->service();return $this->render('assets',['map'=>$map,'assets'=>$service->assets($id),'floors'=>$service->floors($id,false),'assetStorageConfigured'=>$service->storageReady(),'initialized'=>true]);}
        catch(PageNotFoundException $error){throw$error;}catch(\Throwable $error){log_message('error','Project Map Lab assets unavailable: map_id={id} type={type}',['id'=>$id,'type'=>get_class($error)]);return $this->render('error',['message'=>'Asset records are unavailable. Confirm the manual SQL has been applied.']);}
    }

    public function upload(int $id)
    {
        $this->requirePermission('manage_assets');$this->mapOr404($id);$file=$this->request->getFile('asset');
        if(!$file){session()->setFlashdata('error','No file was received. Check PHP post_max_size and upload_max_filesize, then retry with a smaller file if needed.');return $this->redirectMap($id,'assets');}
        try{$assetId=$this->service()->uploadAsset($id,$file,$this->request->getPost(),(int)admin_user()['id']);session()->setFlashdata('success','Asset revision uploaded, validated and stored privately.');log_message('info','Project Map Lab asset uploaded: map_id={map_id} asset_id={asset_id} actor_id={actor}',['map_id'=>$id,'asset_id'=>$assetId,'actor'=>admin_user()['id']]);}
        catch(InvalidArgumentException|DomainException $error){session()->setFlashdata('error',$error->getMessage());}
        catch(\Throwable $error){log_message('error','Project Map Lab upload failed: map_id={id} type={type}',['id'=>$id,'type'=>get_class($error)]);session()->setFlashdata('error','Asset upload failed safely. The original file was preserved if it had been committed. Check server upload limits and available private storage.');}
        return $this->redirectMap($id,'assets');
    }

    public function download(int $mapId,int $assetId)
    {
        $this->requirePermission('manage_assets');$this->mapOr404($mapId);$asset=$this->service()->authorizedAsset($assetId,$mapId);
        if(!$asset||$asset['archived_at']!==null)throw PageNotFoundException::forPageNotFound();$path=$this->service()->assetPath($asset);if(!$path)throw PageNotFoundException::forPageNotFound();
        $filename=preg_replace('/[^A-Za-z0-9._-]/','_',basename((string)$asset['original_filename']))?:'asset';
        $response=$this->response->download($path,null);
        return $response->setFileName($filename)->setHeader('Cache-Control','no-store, private')->setHeader('X-Content-Type-Options','nosniff')->setHeader('Content-Security-Policy',"default-src 'none'; sandbox")->setContentType($asset['validated_mime']);
    }

    public function preview(int $mapId,int $assetId)
    {
        $this->requirePermission('manage_assets');$this->mapOr404($mapId);$asset=$this->service()->authorizedAsset($assetId,$mapId);
        if(!$asset||$asset['archived_at']!==null||$asset['asset_type']!=='image')throw PageNotFoundException::forPageNotFound();$path=$this->service()->assetPath($asset);if(!$path)throw PageNotFoundException::forPageNotFound();
        $filename=preg_replace('/[^A-Za-z0-9._-]/','_',basename((string)$asset['original_filename']))?:'preview';
        $response=$this->response->download($path,null);
        return $response->setFileName($filename)->setHeader('Content-Disposition','inline; filename="'.$filename.'"')->setHeader('Cache-Control','no-store, private')->setHeader('X-Content-Type-Options','nosniff')->setHeader('Content-Security-Policy',"default-src 'none'; img-src 'self' data:; sandbox")->setContentType($asset['validated_mime']);
    }

    public function archiveAsset(int $mapId,int $assetId)
    {
        $this->requirePermission('manage_assets');$this->mapOr404($mapId);
        try{$this->service()->archiveAsset($assetId,$mapId,(int)admin_user()['id']);session()->setFlashdata('success','Asset archived. Its private file and revision history were retained.');}
        catch(\Throwable $error){log_message('error','Project Map Lab asset archive failed: map_id={map_id} asset_id={asset_id} type={type}',['map_id'=>$mapId,'asset_id'=>$assetId,'type'=>get_class($error)]);session()->setFlashdata('error',$error instanceof DomainException?$error->getMessage():'Asset could not be archived.');}
        return $this->redirectMap($mapId,'assets');
    }

    public function floors(int $id)
    {
        $this->requirePermission('view');
        try{$map=$this->mapOr404($id);return $this->render('floors',['map'=>$map,'floors'=>$this->service()->floors($id),'initialized'=>true]);}
        catch(PageNotFoundException $error){throw$error;}catch(\Throwable $error){log_message('error','Project Map Lab floors unavailable: map_id={id} type={type}',['id'=>$id,'type'=>get_class($error)]);return $this->render('error',['message'=>'Floor records are unavailable. Confirm the manual SQL has been applied.']);}
    }

    public function saveFloor(int $mapId)
    {
        $this->requirePermission('manage_floors');$this->mapOr404($mapId);
        try{$this->service()->saveFloor($mapId,$this->request->getPost(),(int)admin_user()['id']);session()->setFlashdata('success','Floor details saved as a draft version.');}
        catch(InvalidArgumentException|DomainException $error){session()->setFlashdata('error',$error->getMessage());}
        catch(\Throwable $error){log_message('error','Project Map Lab floor save failed: map_id={id} type={type}',['id'=>$mapId,'type'=>get_class($error)]);session()->setFlashdata('error','Floor details could not be saved.');}
        return $this->redirectMap($mapId,'floors');
    }

    public function archiveFloor(int $floorId)
    {
        $this->requirePermission('manage_floors');
        try{$mapId=$this->service()->archiveFloor($floorId,(int)admin_user()['id']);session()->setFlashdata('success','Floor archived.');return $this->redirectMap($mapId,'floors');}
        catch(\Throwable $error){log_message('error','Project Map Lab floor archive failed: floor_id={id} type={type}',['id'=>$floorId,'type'=>get_class($error)]);session()->setFlashdata('error',$error instanceof DomainException?$error->getMessage():'Floor could not be archived.');return redirect()->to(site_url('admin/project-map-lab/maps'));}
    }

    public function reorderFloor(int $floorId)
    {
        $this->requirePermission('manage_floors');
        try{$mapId=$this->service()->reorderFloor($floorId,$this->request->getPost(),(int)admin_user()['id']);session()->setFlashdata('success','Floor display order saved.');return $this->redirectMap($mapId,'floors');}
        catch(\Throwable $error){log_message('error','Project Map Lab floor reorder failed: floor_id={id} type={type}',['id'=>$floorId,'type'=>get_class($error)]);session()->setFlashdata('error',$error instanceof DomainException?$error->getMessage():'Floor order could not be saved.');return redirect()->to(site_url('admin/project-map-lab/maps'));}
    }

    public function readiness(int $id)
    {
        $this->requirePermission('view');
        try{$map=$this->mapOr404($id);return $this->render('readiness',['map'=>$map,'readiness'=>$this->service()->readiness($id),'initialized'=>true]);}
        catch(PageNotFoundException $error){throw$error;}catch(\Throwable $error){log_message('error','Project Map Lab readiness unavailable: map_id={id} type={type}',['id'=>$id,'type'=>get_class($error)]);return $this->render('error',['message'=>'Readiness data is unavailable. Confirm the manual SQL has been applied.']);}
    }

    public function versions(int $id)
    {
        $this->requirePermission('view');
        try{$map=$this->mapOr404($id);return $this->render('versions',['map'=>$map,'versions'=>$this->service()->versions($id),'initialized'=>true]);}
        catch(PageNotFoundException $error){throw$error;}catch(\Throwable $error){log_message('error','Project Map Lab versions unavailable: map_id={id} type={type}',['id'=>$id,'type'=>get_class($error)]);return $this->render('error',['message'=>'Version records are unavailable. Confirm the manual SQL has been applied.']);}
    }
}
