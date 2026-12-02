<?= $this->extend('customer/layouts/main') ?><?= $this->section('content') ?>
<main id="main-content" class="portal-main portal-container app-dashboard" data-live-portfolio>
    <div class="app-home-greeting"><div><span class="app-kicker">YOUR SHALIMAR PROPERTY ACCOUNT</span><h1 class="app-dashboard-title">Welcome back, <?= esc(explode(' ',$customer['name'])[0]) ?>.</h1></div><span class="app-secure-note"><i class="bi bi-shield-check"></i> Secure owner access</span></div>
    <section class="app-stats" aria-label="Your portfolio summary">
        <a href="<?= url_to('customer.properties') ?>" class="app-stat"><span class="app-icon-tile"><i class="bi bi-buildings"></i></span><span><small>My Properties</small><strong data-stat="owned">&mdash;</strong><span>Current ERP ownership</span></span><i class="bi bi-arrow-up-right"></i></a>
        <?php foreach([['Active Resales','active','arrow-left-right','resale','Your active listings'],['Resale History','history','clock-history','history','Your inactive listings'],['Sold Listings','sold','check2-circle','history','Preserved in your history']]as[$label,$key,$icon,$route,$hint]): ?>
        <a href="<?= url_to('customer.'.$route) ?><?= $key==='sold'?'?status=sold':'' ?>" class="app-stat"><span class="app-icon-tile"><i class="bi bi-<?= $icon ?>"></i></span><span><small><?= $label ?></small><strong data-listing-stat="<?= $key ?>"><?= number_format($listingCounts[$key]) ?></strong><span><?= $hint ?></span></span><i class="bi bi-arrow-up-right"></i></a><?php endforeach ?>
    </section>
    <section class="app-launcher-section" aria-labelledby="appOptionsTitle"><div class="app-section-title"><div><span class="app-kicker">MAKE YOUR NEXT MOVE</span><h2 id="appOptionsTitle">What would you like to do?</h2></div><span>Everything you need. Right here.</span></div>
        <div class="app-launcher-grid">
        <?php foreach([
            ['properties','buildings','My Properties','Your current plots, homes and units.','View your portfolio'],
            ['resale','arrow-left-right','My Resale Listings','Keep your active offers moving forward.','Manage listings'],
            ['properties','house-add','Sell My Property','Start with a property you currently own.','Start a resale'],
            ['history','clock-history','Resale History','A clear record of your past listings.','View history'],
            ['profile','person-circle','My Profile','Your account and verified ERP connections.','View your profile'],
            ['support','headset','Help & Support','A real person when you need a hand.','Get in touch']
        ]as[$route,$icon,$label,$description,$cta]): ?><a class="app-launcher" href="<?= url_to('customer.'.$route) ?>" data-app-option="<?= esc($label,'attr') ?>"><span class="app-icon-tile"><i class="bi bi-<?= $icon ?>"></i></span><h3><?= $label ?></h3><p><?= $description ?></p><span class="app-launcher-cta"><?= $cta ?><i class="bi bi-arrow-right"></i></span></a><?php endforeach ?>
        </div>
    </section>
    <section class="app-source-section"><div class="app-section-title"><div><h2>Your connected portfolios</h2><p>Properties are checked with your verified ERP sources.</p></div><button class="btn btn-outline" type="button" data-refresh-properties><i class="bi bi-arrow-clockwise"></i> Refresh</button></div><div data-source-status aria-live="polite"></div></section>
</main><?= $this->endSection() ?>
