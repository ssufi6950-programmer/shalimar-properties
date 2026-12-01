<?= $this->extend('admin/layouts/main') ?>
<?= $this->section('content') ?>
<?= $this->include('admin/project_map_lab/_header') ?>
<section class="map-lab-actions"><div><h2>Map workspace</h2><p>Start from an existing SMP project. Every new map stays private and in draft.</p></div><div class="map-lab-action-links"><a class="btn btn-outline-secondary" href="<?= site_url('admin/project-map-lab/maps') ?>">All Project Maps</a><?php if(can('project_map_lab.create')): ?><a class="btn btn-primary" href="<?= site_url('admin/project-map-lab/maps/new') ?>"><i class="bi bi-plus-lg"></i> Create Project Map</a><?php endif ?></div></section>
<?php if(!empty($loadError)): ?><div class="alert alert-warning"><?= esc($loadError) ?></div><?php endif ?>
<?php if(empty($initialized)): ?><div class="card map-lab-card"><div class="card-body"><h2 class="h5">Database setup required</h2><p class="mb-0">The Map Lab tables are not installed. Apply <code>database/manual_sql/project-map-lab-phase2.sql</code> manually in phpMyAdmin. No map counts are shown until then.</p></div></div>
<?php else: ?>
<div class="map-lab-stat-grid">
<?php foreach(['maps'=>'Total Maps','drafts'=>'Draft Maps','with_glb'=>'Maps with GLB Assets','pending_model'=>'Maps Pending Model','source_assets'=>'Total Source Assets'] as $key=>$label): ?><article class="map-lab-stat"><span><?= esc($label) ?></span><strong><?= number_format((int)($stats[$key]??0)) ?></strong></article><?php endforeach ?>
</div>
<section class="card map-lab-card"><div class="card-header"><div><h2 class="h5 mb-1">Recent maps</h2><p class="text-muted mb-0">Counts reflect saved Map Lab records.</p></div><a href="<?= site_url('admin/project-map-lab/maps') ?>">View all</a></div>
<?php if(empty($maps)): ?><div class="map-lab-empty"><i class="bi bi-map"></i><strong>No maps created yet</strong><span>Create a draft using an existing SMP project.</span></div>
<?php else: ?><div class="table-responsive"><table class="table align-middle mb-0"><thead><tr><th>Map</th><th>Project</th><th>Scope</th><th>Type</th><th>Floors</th><th>Assets</th><th>Status</th><th></th></tr></thead><tbody><?php foreach(array_slice($maps,0,8) as $map): ?><tr><td><strong><?= esc($map['title']) ?></strong></td><td><?= esc($map['project_name']) ?></td><td><?= esc($map['scope_label']??'Whole project') ?></td><td><?= esc(str_replace('_',' ',ucfirst($map['map_type']))) ?></td><td><?= (int)$map['floor_count'] ?></td><td><?= (int)$map['source_count'] ?> source · <?= (int)$map['glb_count'] ?> GLB</td><td><span class="map-lab-status"><?= esc(ucfirst($map['status'])) ?></span></td><td><a class="btn btn-sm btn-outline-secondary" href="<?= site_url('admin/project-map-lab/maps/'.$map['id']) ?>">Open</a></td></tr><?php endforeach ?></tbody></table></div><?php endif ?></section>
<?php endif ?>
<?= $this->endSection() ?>
