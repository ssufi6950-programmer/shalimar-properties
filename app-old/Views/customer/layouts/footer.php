<footer class="app-footer portal-container"><span>&copy; <?= date('Y') ?> Shalimar Properties</span><a href="<?= url_to('customer.support') ?>"><i class="bi bi-headset" aria-hidden="true"></i> Here when you need us</a><a href="<?= customer_public_url() ?>">Visit website <i class="bi bi-arrow-up-right" aria-hidden="true"></i></a></footer>
<?php $mobileActive=$activeNav==='history'?'resale':$activeNav; ?>
<nav class="app-bottom-nav" aria-label="Mobile customer navigation">
<?php foreach(['dashboard'=>['Home','grid-1x2'],'properties'=>['Properties','buildings'],'resale'=>['Resales','arrow-left-right'],'profile'=>['Profile','person-circle']]as$key=>[$label,$icon]): ?><a href="<?= url_to('customer.'.$key) ?>" class="<?= $mobileActive===$key?'active':'' ?>" <?= $mobileActive===$key?'aria-current="page"':'' ?>><i class="bi bi-<?= $icon ?>" aria-hidden="true"></i><span><?= $label ?></span></a><?php endforeach ?>
</nav>
