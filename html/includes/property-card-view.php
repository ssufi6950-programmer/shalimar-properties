<?php
$badge = listing_badge($cardListing);
$deal = $cardListing['deal'] ?? 'available';
$purpose = $cardListing['purpose'] ?? 'sale';
$displayTitle = listing_display_title($cardListing);
?>
<article class="card rv<?= $deal !== 'available' ? ' is-closed' : '' ?>" style="--d:<?= (int)$delay ?>ms">
  <div class="card-art">
    <img src="<?= e(listing_image($cardListing)) ?>" alt="<?= e($displayTitle) ?>" loading="lazy" width="600" height="410">
    <span class="chip<?= $purpose === 'rent' ? ' rent' : ($purpose === 'project' ? ' proj' : '') ?>"><?= e(purpose_label($purpose)) ?></span>
    <?php if ($deal !== 'available'): ?><span class="ribbon ribbon-<?= e($deal) ?>"><?= e(deal_label($deal)) ?></span><?php endif; ?>
  </div>
  <div class="card-body">
    <p class="price"><?= listing_price($cardListing) ?></p>
  <h4><a href="<?= e(listing_seo_url($cardListing)) ?>" class="stretched"><?= e($displayTitle) ?></a></h4>
    <p class="addr"><i class="fa-solid fa-location-dot"></i> <?= e(property_location_view($cardListing)) ?></p>
    <div class="feats">
      <span><?= e(category_label($cardListing['category']??'', $cardListing['_erp_source_code']??'')) ?></span>
      <?php if (!empty($cardListing['beds'])): ?><span><i class="fa-solid fa-bed"></i> <?= (int)$cardListing['beds'] ?> Bed</span><?php endif; ?>
      <?php if (!empty($cardListing['baths'])): ?><span><i class="fa-solid fa-bath"></i> <?= (int)$cardListing['baths'] ?> Bath</span><?php endif; ?>
      <span><i class="fa-solid fa-ruler-combined"></i> <?= e(size_text($cardListing['size'] ?? 0, $cardListing['unit'] ?? 'marla')) ?></span>
    </div>
    <?php if ($badge): ?><span class="vbadge" title="<?= e($cardListing['_publication_verification']['date']) ?>"><i class="fa-solid fa-circle-check"></i> <?= e($badge) ?></span><?php endif; ?>
    <?php $seller=$cardListing['_public_contact']??null;if($seller): ?><p class="public-card-seller"><?php if($seller['method']==='self_sell'): ?><span>Owner</span><?php elseif(!empty($seller['identity_available'])): ?><span class="public-card-avatar<?= $seller['method']==='authorized_agency'?' is-agency':'' ?>" aria-hidden="true"><span><?= e(project_initials($seller['name'])) ?></span><?php if(!empty($seller['image_url'])): ?><img src="<?= e($seller['image_url']) ?>" alt="" loading="lazy" referrerpolicy="no-referrer" width="34" height="34" onerror="this.hidden=true"><?php endif ?></span><span class="public-card-seller-copy"><b><?= e($seller['name']) ?></b><small><?= $seller['method']==='shalimar_agent'?'Shalimar Agent':'Agency' ?></small></span><?php else: ?><span>Seller unavailable</span><?php endif ?></p><?php elseif ($method=listing_selling_method($cardListing)): ?><p class="muted" style="font-size:12px;margin:8px 0 0"><?= e($method) ?></p><?php endif; ?>
  </div>
</article>
