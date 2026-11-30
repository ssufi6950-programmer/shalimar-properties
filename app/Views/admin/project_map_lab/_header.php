<div class="map-lab-heading">
    <div><p class="map-lab-eyebrow">ADMIN · PROJECT CONTENT</p><h1><?= esc($pageTitle ?? 'Project Map Lab') ?></h1><p>Manage private architectural source assets and draft map configuration.</p></div>
    <span class="map-lab-draft"><i class="bi bi-lock-fill"></i> Draft workspace · private</span>
</div>
<?php if($message=session()->getFlashdata('success')): ?><div class="alert alert-success"><?= esc($message) ?></div><?php endif ?>
<?php if($message=session()->getFlashdata('error')): ?><div class="alert alert-danger"><?= esc($message) ?></div><?php endif ?>
<link rel="stylesheet" href="<?= base_url('assets/admin/css/project-map-lab.css') ?>">
