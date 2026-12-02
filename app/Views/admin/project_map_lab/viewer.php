<?= $this->extend('admin/layouts/main') ?>
<?= $this->section('content') ?>
<?= $this->include('admin/project_map_lab/_header') ?>
<link rel="stylesheet" href="<?= base_url('assets/admin/project-map-lab/viewer.css') ?>">
<div class="map-lab-back"><a href="<?= site_url('admin/project-map-lab/maps/'.$map['id']) ?>"><i class="bi bi-arrow-left"></i> <?= esc($map['title']) ?></a><span class="viewer-private-note"><i class="bi bi-lock-fill"></i> Private draft viewer</span></div>
<nav class="map-lab-tabs"><a href="<?= site_url('admin/project-map-lab/maps/'.$map['id']) ?>">Configuration</a><a href="<?= site_url('admin/project-map-lab/maps/'.$map['id'].'/assets') ?>">Assets</a><a class="active" href="<?= site_url('admin/project-map-lab/maps/'.$map['id'].'/viewer') ?>"><i class="bi bi-badge-3d"></i> 3D Viewer</a><a href="<?= site_url('admin/project-map-lab/maps/'.$map['id'].'/floors') ?>">Floors</a><a href="<?= site_url('admin/project-map-lab/maps/'.$map['id'].'/readiness') ?>">Readiness</a><a href="<?= site_url('admin/project-map-lab/maps/'.$map['id'].'/versions') ?>">Versions</a></nav>

<div class="viewer-topline"><div><p class="viewer-kicker"><?= esc($map['project_name']) ?> · <?= esc($map['scope_label'] ?? 'Whole project') ?></p><h2><?= esc($map['title']) ?> <span>3D viewer</span></h2><p>Inspect an active GLB revision. Model objects are not linked to ERP properties in this phase.</p></div><div class="viewer-model-state" id="viewerLoadedState" aria-live="polite">No model loaded in this browser session.</div></div>

<section class="pml-viewer" data-project-map-viewer>
    <aside class="viewer-panel viewer-left-panel" aria-label="Model and scene hierarchy">
        <div class="viewer-panel-heading"><span>01</span><div><h3>Model & floors</h3><p>Choose a validated private revision.</p></div></div>
        <label for="viewerModel">GLB revision</label>
        <select id="viewerModel" class="form-select" <?= !$models||!$canLoad?'disabled':'' ?>>
            <?php if(!$models): ?><option value="">No active GLB revisions</option><?php else: foreach($models as $model): ?><option value="<?= (int)$model['id'] ?>"><?= esc($model['title']) ?> · Rev <?= (int)$model['revision'] ?> · <?= number_format((int)$model['file_size']/1048576,1) ?> MB</option><?php endforeach; endif ?>
        </select>
        <label for="viewerFloor">Floor visibility</label>
        <select id="viewerFloor" class="form-select" disabled><option value="">All floors</option></select>
        <small id="viewerFloorHelp" class="viewer-help">Floor isolation requires explicit matching glTF extras.floorCode metadata.</small>
        <div class="viewer-hierarchy-heading"><div><h3>Scene hierarchy</h3><span id="viewerObjectCount">Objects appear after a model loads.</span></div><button type="button" id="viewerRestoreVisibility" class="btn btn-sm btn-light" title="Restore visibility">Restore</button></div>
        <label class="visually-hidden" for="viewerSearch">Search model objects</label>
        <input id="viewerSearch" class="form-control form-control-sm" type="search" placeholder="Search objects or IDs" autocomplete="off">
        <div id="viewerHierarchy" class="viewer-hierarchy" role="tree" aria-label="Model scene hierarchy"><div class="viewer-hierarchy-empty">Load a GLB revision to inspect its objects.</div></div>
        <small id="viewerHierarchyLimit" class="viewer-help" hidden>Hierarchy list is capped for browser responsiveness; the model itself remains intact.</small>
    </aside>

    <section class="viewer-stage" aria-label="Interactive 3D model">
        <div class="viewer-toolbar" role="toolbar" aria-label="3D camera controls">
            <div class="viewer-toolbar-group">
                <button type="button" class="viewer-tool" data-viewer-action="rotate" aria-pressed="false" title="Toggle rotation"><i class="bi bi-arrow-repeat"></i><span>Rotate</span></button>
                <button type="button" class="viewer-tool" data-viewer-action="pan" aria-pressed="true" title="Toggle pan"><i class="bi bi-arrows-move"></i><span>Pan</span></button>
                <button type="button" class="viewer-tool" data-viewer-action="zoom-in" title="Zoom in"><i class="bi bi-zoom-in"></i><span>Zoom</span><b>+</b></button>
                <button type="button" class="viewer-tool viewer-tool-icon" data-viewer-action="zoom-out" title="Zoom out" aria-label="Zoom out"><i class="bi bi-zoom-out"></i></button>
            </div>
            <div class="viewer-toolbar-group viewer-presets">
                <button type="button" class="viewer-tool" data-viewer-action="fit" title="Fit model to view">Fit</button>
                <button type="button" class="viewer-tool" data-viewer-action="top">Top</button>
                <button type="button" class="viewer-tool" data-viewer-action="front">Front</button>
                <button type="button" class="viewer-tool" data-viewer-action="side">Side</button>
                <button type="button" class="viewer-tool" data-viewer-action="iso">Iso</button>
                <button type="button" class="viewer-tool" data-viewer-action="reset">Reset</button>
            </div>
            <div class="viewer-toolbar-group">
                <button type="button" class="viewer-tool" data-viewer-action="fullscreen" title="Toggle fullscreen"><i class="bi bi-fullscreen"></i><span>Full screen</span></button>
            </div>
        </div>
        <div id="viewerStatus" class="viewer-status" role="status" aria-live="polite" hidden></div>
        <div id="viewerProgress" class="viewer-progress" role="progressbar" aria-label="Model loading progress" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" hidden><div id="viewerProgressBar"></div><span id="viewerProgressLabel">Loading model…</span></div>
        <div id="projectMapViewerCanvasWrap" class="viewer-canvas-wrap">
            <canvas id="projectMapViewerCanvas" aria-label="Interactive 3D model canvas"></canvas>
            <div class="viewer-canvas-hint"><i class="bi bi-mouse"></i> Drag to orbit · scroll to zoom · right-drag or two fingers to pan</div>
        </div>
        <div class="viewer-stage-footer"><span id="viewerModelMetadata">No model loaded.</span><span>glTF model units</span></div>
    </section>

    <aside class="viewer-panel viewer-right-panel" aria-label="Object information and appearance">
        <div class="viewer-panel-heading"><span>02</span><div><h3>Object details</h3><p>Selection is local to this browser.</p></div></div>
        <div class="viewer-object-card"><div class="viewer-object-icon"><i class="bi bi-box"></i></div><div><strong id="viewerSelectedName">Select an object</strong><small id="viewerDimensions">—</small></div></div>
        <div class="viewer-detail-row"><span>Revision-scoped object ID</span><code id="viewerObjectId">—</code></div>
        <div class="viewer-detail-row"><span>glTF metadata</span><small id="viewerMetadata">Object metadata appears here.</small></div>
        <label class="viewer-check"><input id="viewerSelectedVisible" type="checkbox" checked disabled><span>Object visible</span></label>

        <div class="viewer-panel-divider"></div>
        <div class="viewer-panel-heading viewer-appearance-heading"><span>03</span><div><h3>Appearance</h3><p>Preview settings; save explicitly.</p></div></div>
        <label for="viewerDayNight">Lighting preview</label>
        <select id="viewerDayNight" class="form-select"><option value="day" <?= ($appearanceSettings['mode'] ?? 'day')==='day'?'selected':'' ?>>Day appearance</option><option value="night" <?= ($appearanceSettings['mode'] ?? 'day')==='night'?'selected':'' ?>>Night appearance</option></select>
        <label for="viewerBackground">Background</label>
        <input id="viewerBackground" class="form-control form-control-color viewer-color" type="color" value="<?= esc((string)($appearanceSettings['background'] ?? '#e8efea'),'attr') ?>" title="Choose background color">
        <label for="viewerAmbient">Ambient light <output id="viewerAmbientValue"><?= esc(number_format((float)($appearanceSettings['ambient'] ?? 1.05),1)) ?></output></label>
        <input id="viewerAmbient" type="range" min="0" max="4" step="0.1" value="<?= esc((string)($appearanceSettings['ambient'] ?? 1.05),'attr') ?>">
        <label for="viewerDirectional">Directional light <output id="viewerDirectionalValue"><?= esc(number_format((float)($appearanceSettings['directional'] ?? 1.6),1)) ?></output></label>
        <input id="viewerDirectional" type="range" min="0" max="4" step="0.1" value="<?= esc((string)($appearanceSettings['directional'] ?? 1.6),'attr') ?>">
        <label class="viewer-check"><input id="viewerShadows" type="checkbox" <?= !empty($appearanceSettings['shadows'])?'checked':'' ?>><span>Shadows</span></label>
        <label class="viewer-check"><input id="viewerGrid" type="checkbox" <?= ($appearanceSettings['grid'] ?? true)?'checked':'' ?>><span>Ground grid</span></label>
        <?php if(can('project_map_lab.edit')): ?>
        <form id="viewerSaveSettings" method="post" action="<?= site_url('admin/project-map-lab/maps/'.$map['id'].'/viewer/settings') ?>" class="viewer-save-form">
            <?= csrf_field() ?><input type="hidden" name="camera_json"><input type="hidden" name="appearance_json">
            <button type="submit" class="btn btn-primary w-100"><i class="bi bi-check2-circle"></i> Save viewer settings</button>
        </form>
        <?php else: ?><p class="viewer-help">Your account can preview appearance settings but cannot save them.</p><?php endif ?>
    </aside>
</section>

<div class="viewer-phase-note"><i class="bi bi-shield-check"></i><span>Private draft only. Model delivery requires asset permission. External model resources, public URLs, ERP object mapping and publishing are disabled.</span></div>
<script type="application/json" id="projectMapViewerConfig"><?= json_encode([
    'models'=>$models,'floors'=>$floors,'camera'=>$cameraSettings,'appearance'=>$appearanceSettings,
    'selectedAssetId'=>$selectedAssetId,'canLoad'=>$canLoad,
    'maxModelBytes'=>config('ProjectMapLab')->glbMaxBytes,'maxNodes'=>config('ProjectMapLab')->glbMaxNodes,
    'maxMeshes'=>config('ProjectMapLab')->glbMaxMeshes,'maxAccessors'=>config('ProjectMapLab')->glbMaxAccessors,
    'maxVertices'=>config('ProjectMapLab')->glbMaxVertices,'maxTextureBytes'=>config('ProjectMapLab')->glbMaxTextureBytes,
    'maxTexturePixels'=>config('ProjectMapLab')->glbMaxTexturePixels,'maxSingleTexturePixels'=>config('ProjectMapLab')->glbMaxSingleTexturePixels,
    'maxHierarchyRows'=>1000,'supportedExtensions'=>['KHR_lights_punctual','KHR_materials_anisotropy','KHR_materials_clearcoat','KHR_materials_dispersion','KHR_materials_emissive_strength','KHR_materials_ior','KHR_materials_iridescence','KHR_materials_unlit','KHR_materials_volume','KHR_materials_specular','KHR_materials_transmission','KHR_mesh_quantization','KHR_texture_transform','EXT_mesh_gpu_instancing'],
],JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_AMP|JSON_HEX_QUOT|JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES) ?></script>
<script defer src="<?= base_url('assets/admin/project-map-lab/viewer.bundle.js') ?>"></script>
<?= $this->endSection() ?>
