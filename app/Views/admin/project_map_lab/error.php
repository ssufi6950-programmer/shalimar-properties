<?= $this->extend('admin/layouts/main') ?>
<?= $this->section('content') ?>
<?= $this->include('admin/project_map_lab/_header') ?>
<div class="alert alert-warning"><?= esc($message ?? 'Project Map Lab data could not be loaded.') ?></div><a class="btn btn-outline-secondary" href="<?= site_url('admin/project-map-lab') ?>">Return to dashboard</a>
<?= $this->endSection() ?>
