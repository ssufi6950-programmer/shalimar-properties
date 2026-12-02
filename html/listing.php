<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/market.php';
require_once __DIR__ . '/includes/property-location-view.php';

$rawId = get_str('id',20);
$id = preg_match('/\A[1-9][0-9]{0,17}\z/D',$rawId) ? (int)$rawId : 0;
$rawReference = get_str('ref', 40);
$reference = preg_match('/\ASP-[0-9]{1,20}\z/D', $rawReference) ? strtoupper($rawReference) : '';
$l = $reference !== '' ? find_listing_by_reference($reference) : ($id ? find_listing($id) : null);
$prettyRoute = preg_match('~(?:^|/)property/SP-[0-9]+(?:-[a-z0-9-]+)?/?(?:\?.*)?$~i', (string)($_SERVER['REQUEST_URI'] ?? '')) === 1;
$displayTitle = $l ? listing_display_title($l) : '';
if ($l && !in_array($l['status'], ['live','approved','active'], true) && !is_admin()) $l = null;
if (!$l) {http_response_code(404);header('X-Robots-Tag: noindex, nofollow');}
$robots=(!$l||is_admin())?'noindex,nofollow':'index,follow';
if($l&&!is_admin()){
 $canonical=listing_seo_url($l);
 $metaDesc=mb_substr(trim(preg_replace('/\s+/u',' ',strip_tags($l['description']??$displayTitle))),0,160);
 $social=['title'=>$displayTitle.' ? '.($l['purpose']==='rent'?'For Rent':'For Sale'),'description'=>$metaDesc,'url'=>$canonical,'image'=>listing_image($l)];
 $seo=['@context'=>'https://schema.org','@type'=>'RealEstateListing','name'=>$social['title'],'url'=>$canonical,'description'=>$metaDesc,'offers'=>['@type'=>'Offer','price'=>(string)$l['price'],'priceCurrency'=>'PKR','url'=>$canonical]];
 if($l['purpose']==='rent')$seo['offers']['priceSpecification']=['@type'=>'UnitPriceSpecification','price'=>(string)$l['price'],'priceCurrency'=>'PKR','unitText'=>'month'];
}


$active = $l ? ($l['purpose'] === 'rent' ? 'rent' : ($l['purpose'] === 'project' ? 'projects' : 'buy')) : '';
$pageTitle = $l ? $displayTitle . ' — Shalimar Properties' : 'Listing not found — Shalimar Properties';
$extraCss = ['assets/css/gallery-slider.css?v=' . filemtime(__DIR__ . '/assets/css/gallery-slider.css')];
require __DIR__ . '/includes/header.php';

if (!$l): ?>
<main id="main"><section class="page-hero"><div class="wrap">
  <div class="empty-note"><i class="fa-solid fa-house-circle-xmark"></i>This listing is not available. It may be awaiting review or has been removed.<br><br><a class="btn btn-solid" href="buy">Browse listings</a></div>
</div></section></main>
<?php require __DIR__ . '/includes/footer.php'; ?></body></html>
<?php exit; endif;

$proj = project($l['project'] ?? null);
$listingType = strtolower(trim((string)($l['category'] ?? '')));
$sectorTypes = subproject_types((string)($l['project'] ?? ''), (string)($l['sector'] ?? ''));
$commercialTypes = ['commercial', 'office', 'shop', 'plaza', 'tower'];
$residentialTypes = ['house', 'apartment', 'plot', 'farmhouse'];
$sectorCommercial = (bool)array_intersect($sectorTypes, $commercialTypes);
$sectorResidential = (bool)array_intersect($sectorTypes, $residentialTypes);
if ($sectorCommercial && !$sectorResidential) {
    $propertyCategory = 'Commercial';
} elseif ($sectorResidential && !$sectorCommercial) {
    $propertyCategory = 'Residential';
} elseif (in_array($listingType, $commercialTypes, true) || (($l['project'] ?? '') === 'zalmi-x' && $listingType === 'apartment')) {
    $propertyCategory = 'Commercial';
} elseif (in_array($listingType, $residentialTypes, true)) {
    $propertyCategory = 'Residential';
} else {
    $propertyCategory = '—';
}
$deal = $l['deal'] ?? 'available';
$images = listing_gallery($l);
$back = ['rent' => 'rent', 'project' => 'projects'][$l['purpose']] ?? 'buy';
$waIntent = $l['purpose'] === 'rent' ? 'renting' : 'buying';
$waText = 'Assalam o Alaikum, I am interested in ' . $waIntent . ' this property listed on Shalimar Properties: '
    . $displayTitle . ' (Ref ' . $l['ref'] . ').';
$publicContact = \App\Libraries\PortalCatalogStore::connect()->publicContact((int)$l['id']);
$showRoomFacts = $propertyCategory !== 'Commercial'
  && \App\Libraries\PortalCatalogStore::connect()->publicListingConstructed((int)$l['id']);
$isAvailable = in_array($deal,['available','active'],true) && in_array($l['status'],['live','approved','active'],true);
$displayDeal = $l['status']==='sold'||$deal==='sold'?'sold':($isAvailable?'available':($deal==='available'?'unavailable':$deal));
$sellerSubtitle = $publicContact['subtitle'];
$sellerName = $publicContact['method']==='self_sell' ? 'Owner' : $publicContact['name'];
$sellerRepresentative = '';

// Official reporting is separate from asking prices and monthly rents.
$similar = array_slice(array_filter(filter_listings([$l['purpose']], ['project' => $l['project'] ?? '', 'available' => 1]), fn($x) => $x['id'] !== $l['id']), 0, 6);
?>
<main id="main">
<section class="page-hero" style="padding-bottom:10px">
  <div class="wrap">
    <div class="crumbs"><a href="home">Home</a><span>/</span><a href="<?= $back ?>"><?= e(purpose_label($l['purpose'])) ?></a><span>/</span><span><?= e($l['ref']) ?></span></div>
    <?php if (!in_array($l['status'], ['live','approved','active'], true)): ?><div class="alert alert-info" style="margin-top:12px"><i class="fa-solid fa-user-shield"></i> Admin preview — this listing is <b><?= e($l['status']) ?></b> and not visible to the public.</div><?php endif; ?>
  </div>
</section>

<section class="sec-tight" style="padding-top:6px">
  <div class="wrap ld-grid">
    <div class="rv">
      <div class="gallery" data-gallery-open title="Click to open interactive photo slider">
        <img width="900" height="600" decoding="async" id="gMain" src="<?= e(img_url($images[0])) ?>" alt="<?= e($displayTitle) ?>">
        <div class="gallery-hover-overlay"><span class="gallery-hover-circle"><i class="fa-solid fa-expand"></i></span></div>
        <button type="button" class="gallery-expand-badge" data-gallery-open aria-label="Open interactive photo slider"><i class="fa-solid fa-images"></i> <span>View all <?= count($images) ?> photos</span></button>
        <span class="chip<?= $l['purpose'] === 'rent' ? ' rent' : ($l['purpose'] === 'project' ? ' proj' : '') ?>"><?= e(purpose_label($l['purpose'])) ?></span>
        <?php if ($deal !== 'available'): ?><span class="ribbon ribbon-<?= e($deal) ?>"><?= e(deal_label($deal)) ?></span><?php endif; ?>
      </div>
      <?php if (!images_public($l)||empty($l['images'])||is_placeholder((string)($l['images'][0]??''))): ?><p class="public-photo-placeholder">Property photo not provided. Illustration shown.</p><?php endif ?>
      <?php if (count($images) > 1): ?>
      <div class="gthumbs">
        <?php foreach ($images as $i => $img): ?><button type="button" class="<?= $i ? '' : 'on' ?>" data-src="<?= e(img_url($img)) ?>" aria-label="Photo <?= $i + 1 ?>" title="Click to view · Double-click to open slider"><img src="<?= e(img_url($img)) ?>" alt="" loading="lazy" width="120" height="80"></button><?php endforeach; ?>
      </div>
      <?php endif; ?>

      <?php $videoEmbed=\App\Services\ListingVideo::embed($l['youtube_video_id']??'');if($videoEmbed!==''): ?>
      <section style="margin-top:16px"><h2 style="font-size:20px">Property video</h2><iframe src="<?= e($videoEmbed) ?>" title="Property video" loading="lazy" referrerpolicy="strict-origin-when-cross-origin" allowfullscreen style="display:block;width:100%;aspect-ratio:16/9;border:0;border-radius:12px"></iframe></section>
      <?php endif ?>

      <h1 style="font-size:clamp(22px,2.8vw,32px);margin:16px 0 4px"><?= e($displayTitle) ?></h1>
      <p class="addr" style="font-size:14px"><i class="fa-solid fa-location-dot"></i> <?= e(property_location_view($l, true)) ?></p>

      <div class="spec-grid">
        <div class="spec"><small>Size</small><b><?= e(size_text($l['size'], $l['unit'])) ?></b></div>
        <div class="spec"><small>Type</small><b><?= e(category_label($l['category'], $l['_erp_source_code']??'')) ?></b></div>
        <?php if($showRoomFacts): ?>
        <div class="spec"><small>Bedrooms</small><b><?= $l['beds'] ? (int)$l['beds'] : '—' ?></b></div>
        <div class="spec"><small>Bathrooms</small><b><?= $l['baths'] ? (int)$l['baths'] : '—' ?></b></div>
        <?php endif ?>
        <?php if ($proj): ?>
        <div class="spec"><small>Project</small><b><?= e($proj['name']) ?></b></div>
        <div class="spec"><small>Category</small><b><?= e($propertyCategory) ?></b></div>
        <div class="spec"><small>Sub-category</small><b><?= e($l['block'] ? property_location_label(sub_label($l['project'] ?? null, $l['sector'] ?? '', $l['block'])) : '—') ?></b></div>
        <?php endif; ?>
        <div class="spec"><small>Reference</small><b><?= e($l['ref']) ?></b></div>
      </div>

      <div class="panel" style="margin-top:6px">
        <h3 style="font-size:18px">About this property</h3>
        <p class="muted" style="margin:6px 0 0;white-space:pre-line"><?= e($l['description']) ?></p>
        <?php if (strpos((string)$l['source'], 'jaageer') !== false): ?><p style="font-size:12px;margin:10px 0 0" class="muted"><span class="demo-flag"><i class="fa-solid fa-flask"></i> Sample</span> Details based on <?= e($l['source']) ?>.</p><?php endif; ?>
      </div>

      <?php if ($l['purpose']==='rent'&&!empty($l['rental'])): ?><section class="panel rental-facts"><h2 style="font-size:18px">Rental terms</h2><dl><?php foreach(['security_deposit'=>'Security deposit','advance_rent'=>'Advance rent','furnishing'=>'Furnishing','lease_duration_months'=>'Lease duration']as$key=>$label): $value=$l['rental'][$key]??null;if($value===null||$value==='')continue; ?><div><dt><?= e($label) ?></dt><dd><?= e(in_array($key,['security_deposit','advance_rent'],true)?fmt_pkr($value):($key==='lease_duration_months'?$value.' months':ucwords(str_replace('_',' ',(string)$value)))) ?></dd></div><?php endforeach ?></dl></section><?php endif ?>
      <div class="panel" style="margin-top:14px"><h3 style="font-size:18px">Official ERP market insights</h3><p class="muted">Asking prices and monthly rents are separate from completed ERP resale transactions.</p><a class="link-more" href="insights<?= $proj?'?project='.rawurlencode($l['project']):'' ?>">View verified market reporting</a></div>
    </div>

    <aside class="panel contact-card rv rv-r sticky-aside">
      <div style="display:flex;justify-content:space-between;align-items:center;gap:8px">
        <span class="status-big <?= e($displayDeal) ?>" data-listing-availability><i class="fa-solid <?= $displayDeal === 'available' ? 'fa-circle-check' : 'fa-lock' ?>"></i> <?= e(deal_label($displayDeal)) ?></span>
        <?php if ($publicContact['badge']): ?><span class="vbadge" style="margin:0;flex-shrink:0" data-selling-method><i class="fa-solid <?= $publicContact['method']==='self_sell'?'fa-user':($publicContact['method']==='shalimar_agent'?'fa-user-tie':'fa-building') ?>" aria-hidden="true"></i> <?= e($publicContact['badge']) ?></span><?php endif; ?>
      </div>
      <p class="price" style="margin-top:10px"><?= listing_price($l) ?></p>
      <?php if (!empty($l['charges'])): $ch = $l['charges']; ?><div class="lp-charges" style="display:grid;gap:4px;margin:8px 0 4px;padding:10px 12px;border-radius:12px;background:var(--paper);border:1px solid var(--line);font-size:13px"><div style="display:flex;justify-content:space-between;gap:10px"><span class="muted">Service charges<?= ($ch['service_basis'] ?? '') === 'one_percent' ? ' (1%)' : ((($ch['service_basis'] ?? '') === 'half_rent') ? ' (half month rent)' : '') ?></span><b><?= e(fmt_pkr((int)($ch['service'] ?? 0))) ?></b></div><?php if (!empty($ch['docs'])): ?><div style="display:flex;justify-content:space-between;gap:10px"><span class="muted">Documentation</span><b><?= e(fmt_pkr((int)$ch['docs'])) ?></b></div><?php endif; ?><?php $gt = (int)$l['price'] + (int)($ch['service'] ?? 0) + (int)($ch['docs'] ?? 0); ?><div class="lp-total" style="display:flex;justify-content:space-between;gap:10px;margin-top:4px;padding-top:6px;border-top:1px dashed var(--line);font-size:14px"><b><?= ($l['purpose'] ?? '') === 'rent' ? 'Total (first month)' : 'Grand total' ?></b><b style="color:var(--green-deep)"><?= e(fmt_pkr($gt)) ?></b></div></div><?php endif; ?>
      <hr style="border:0;border-top:1px solid var(--line);margin:14px 0">
      <div class="who" style="margin:0">
        <span class="av" aria-hidden="true"><?php if(!empty($publicContact['image_url'])): ?><img src="<?= e($publicContact['image_url']) ?>" alt="" loading="lazy" referrerpolicy="no-referrer" style="width:100%;height:100%;object-fit:cover;border-radius:inherit" onerror="this.hidden=true;this.nextElementSibling.hidden=false"><span hidden><?= e(project_initials($sellerName)) ?></span><?php else: ?><?= e(project_initials($sellerName)) ?><?php endif ?></span>
        <div style="min-width:0;overflow-wrap:anywhere"><strong data-seller-name><?= e($sellerName) ?></strong><?php if($sellerSubtitle!==''): ?><span data-seller-description><?= e($sellerSubtitle) ?></span><?php endif ?><?php if($sellerRepresentative!==''): ?><span style="display:block" data-seller-representative><?= e($sellerRepresentative) ?></span><?php endif; ?></div>
      </div>
      <div style="display:grid;gap:8px;margin-top:14px">
        <?php if ($isAvailable && $publicContact['available']): ?>
          <?php if ($publicContact['whatsapp']): ?><a class="btn btn-solid btn-block" data-listing-whatsapp href="<?= e($publicContact['whatsapp'].'?text='.rawurlencode($waText)) ?>" target="_blank" rel="noopener"><i class="fa-brands fa-whatsapp"></i> WhatsApp <?= e($publicContact['target']) ?></a><?php endif; ?>
          <?php if ($publicContact['tel']): ?><a class="btn btn-ghost btn-block" data-listing-call href="<?= e($publicContact['tel']) ?>"><i class="fa-solid fa-phone"></i> Call <?= e($publicContact['target']) ?></a><?php endif; ?>
          <?php if ($publicContact['mailto']): ?><a class="btn btn-ghost btn-block" data-listing-email href="<?= e($publicContact['mailto'].'?subject='.rawurlencode('Property Enquiry — '.$l['ref'])) ?>"><i class="fa-regular fa-envelope"></i> Email <?= e($publicContact['target']) ?></a><?php endif; ?>
        <?php elseif ($isAvailable): ?>
          <p class="muted" role="status" data-contact-unavailable><?= e($publicContact['notice']) ?></p>
        <?php else: ?>
          <p class="muted" style="margin:0;font-size:13.5px"><?= $displayDeal==='sold'?'This property has been sold and is no longer available for purchase.':($displayDeal==='rented'?'This property has been rented out.':'This listing is not currently available for purchase.') ?></p>
          <a class="btn btn-ghost btn-block" href="<?= $back ?>">Browse similar</a>
        <?php endif; ?>
      </div>
      <?php if ($publicContact['available']): ?><p class="muted" style="font-size:12px;margin:12px 0 0" data-contact-notice><?= e($publicContact['notice']) ?></p><?php endif; ?>
      <?php if ($isAvailable && $publicContact['identity_available']): ?><p class="muted" style="font-size:12px;margin:12px 0 0" data-seller-footer><?= e($publicContact['description']) ?></p><?php endif; ?>
      <p class="muted" style="font-size:12px;margin:12px 0 0">Posted <?= e(date('d M Y', strtotime((string)($l['published_at'] ?: $l['created_at'])))) ?></p>
      <section aria-label="Shalimar Support" style="border-top:1px solid var(--line);margin-top:16px;padding-top:12px"><p class="muted" style="font-size:12px;margin:0 0 8px">Need Help? Contact Shalimar Support</p><a class="btn btn-ghost btn-block" href="tel:<?= e(SITE_TEL) ?>" data-shalimar-support><i class="fa-solid fa-headset"></i> Shalimar Support</a></section>
      <?php if (is_admin()): ?><a class="btn btn-ghost btn-sm" style="margin-top:10px" href="admin.php?tab=listings&amp;q=<?= e($l['ref']) ?>"><i class="fa-solid fa-user-shield"></i> Manage in admin</a><?php endif; ?>
    </aside>
  </div>
</section>

<?php if ($similar): ?>
<section class="sec-tight">
  <div class="wrap">
    <div class="sec-head"><div><h2>Similar listings</h2></div>
      <div class="arrows"><button class="rq" data-rail-prev aria-label="Scroll left"><i class="fa-solid fa-chevron-left"></i></button><button class="rq" data-rail-next aria-label="Scroll right"><i class="fa-solid fa-chevron-right"></i></button></div></div>
    <div class="rail"><?php foreach (array_values($similar) as $i => $cardListing) {
        $delay = $i * 50;
        require __DIR__ . '/includes/property-card-view.php';
    } ?></div>
  </div>
</section>
<?php endif; ?>
</main>

<?php require __DIR__ . '/includes/footer.php'; ?>

<!-- Interactive Modern Gallery Slider Modal Popup -->
<div id="galleryLightbox" class="gl-modal" role="dialog" aria-modal="true" aria-label="Property Photos Slider">
  <div class="gl-backdrop" id="glBackdrop" title="Click to close"></div>

  <div class="gl-dialog" id="glDialog">
    <div class="gl-progress-bar" id="glProgress"></div>

    <!-- Header -->
    <div class="gl-header">
      <div class="gl-header-info">
        <span class="gl-counter-badge"><i class="fa-regular fa-image"></i> <b id="glCurrent">1</b> / <span id="glTotal"><?= count($images) ?></span></span>
      </div>
      <div class="gl-actions">
        <?php if (count($images) > 1): ?>
        <button type="button" class="gl-btn" id="glPlay" title="Autoplay Slideshow (Space)" aria-label="Play Slideshow"><i class="fa-solid fa-play"></i></button>
        <?php endif; ?>
        <button type="button" class="gl-btn" id="glZoomIn" title="Zoom In" aria-label="Zoom In"><i class="fa-solid fa-magnifying-glass-plus"></i></button>
        <button type="button" class="gl-btn" id="glZoomOut" title="Reset Zoom" aria-label="Reset Zoom"><i class="fa-solid fa-magnifying-glass-minus"></i></button>
        <button type="button" class="gl-btn gl-btn-expand" id="glFullscreen" title="Full Screen (F)" aria-label="Toggle Fullscreen"><i class="fa-solid fa-expand"></i> <span class="gl-btn-label">Full Screen</span></button>
        <button type="button" class="gl-btn gl-btn-close" id="glClose" title="Close (Esc)" aria-label="Close Slider"><i class="fa-solid fa-xmark"></i></button>
      </div>
    </div>

    <!-- Center Stage -->
    <div class="gl-stage">
      <div class="gl-ambient-glow"></div>
      <?php if (count($images) > 1): ?>
      <button type="button" class="gl-arrow gl-prev" id="glPrev" title="Previous Photo (←)" aria-label="Previous Photo"><i class="fa-solid fa-chevron-left"></i></button>
      <button type="button" class="gl-arrow gl-next" id="glNext" title="Next Photo (→)" aria-label="Next Photo"><i class="fa-solid fa-chevron-right"></i></button>
      <?php endif; ?>

      <div class="gl-slide-container">
        <img id="glMainImg" class="gl-main-img" src="<?= e(img_url($images[0])) ?>" alt="<?= e($displayTitle) ?>" title="Click to zoom in / out">
      </div>
    </div>

    <!-- Footer Thumbnails Strip -->
    <div class="gl-footer">
      <?php if (count($images) > 1): ?>
      <div class="gl-thumb-rail" id="glThumbRail"></div>
      <?php endif; ?>
      <div class="gl-hints">
        <span><kbd>←</kbd> <kbd>→</kbd> Navigate</span>
        <span><kbd>Space</kbd> Slideshow</span>
        <span><kbd>F</kbd> Full Screen</span>
        <span><kbd>Esc</kbd> Close</span>
      </div>
    </div>
  </div>
</div>

<script id="galleryImagesData" type="application/json"><?= json_encode(array_map('img_url', $images), JSON_UNESCAPED_SLASHES) ?></script>
<script src="assets/js/gallery-slider.js?v=<?= filemtime(__DIR__.'/assets/js/gallery-slider.js') ?>" defer></script>
</body>
</html>
