<?php
$active = 'rent';
$pageTitle = 'Homes for Rent — Shalimar Properties';
require __DIR__ . '/includes/header.php';

$q = [
  'q' => get_str('q'), 'project' => get_str('project'), 'sector' => get_str('sector'), 'block' => get_str('block'),
  'type' => get_str('type'), 'beds' => (int)get_str('beds'), 'verified' => get_str('verified') !== '',
  'available' => get_str('available') !== '',
];
if (!in_array($q['type'], CATEGORIES, true)) $q['type'] = '';
[$q['min'], $q['max']] = budget_range(get_str('budget'));
$projects = projects();
if ($q['project'] !== '' && !isset($projects[$q['project']])) $q['project'] = '';
if ($q['project'] === '' || $q['sector'] === '' || !isset($projects[$q['project']]['sectors'][$q['sector']])) {
    $q['sector'] = ''; $q['block'] = '';
} elseif ($q['block'] !== '' && !in_array($q['block'], $projects[$q['project']]['sectors'][$q['sector']], true)) {
    $q['block'] = '';
}
$rows = filter_listings(['rent'], $q);
$allRent = filter_listings(['rent'], []);
$availableCount = count(array_filter($allRent, fn($l) => $l['deal'] === 'available'));
$rentedCount = count($allRent) - $availableCount;
$tabs = ['' => ['All', 'fa-border-all'], 'house' => ['Houses & portions', 'fa-house-user'], 'apartment' => ['Flats', 'fa-building'], 'office' => ['Offices', 'fa-briefcase']];
?>
<main id="main">
<section class="page-hero">
  <div class="wrap">
    <div class="crumbs"><a href="index.php">Home</a><span>/</span><span>Rent</span></div>
    <h1>Homes for rent</h1>
    <p class="lede">Houses, portions and flats with clear rent and contact details. When an agreement is signed, the listing is marked “Rented” automatically — no calls for homes already taken.</p>

    <form class="find-box" method="get" action="rent.php">
      <input type="hidden" name="type" id="rentType" value="<?= e($q['type']) ?>">
      <div class="find-tabs" data-target="rentType" data-autosubmit="1">
        <?php foreach ($tabs as $k => $t): ?>
          <button type="button" class="find-tab<?= $q['type'] === $k ? ' on' : '' ?>" data-value="<?= e($k) ?>"><i class="fa-solid <?= $t[1] ?>"></i> <?= e($t[0]) ?></button>
        <?php endforeach; ?>
      </div>
      <div class="find-grid">
        <div class="find-field">
          <label for="rent-loc"><i class="fa-solid fa-location-dot"></i> Area / society</label>
          <input id="rent-loc" name="q" type="search" value="<?= e($q['q']) ?>" placeholder="Gulberg City, Liberty Market, Cantt Villas…">
        </div>
        <div class="find-field">
          <label for="rp"><i class="fa-solid fa-city"></i> Project</label>
          <select id="rp" name="project" onchange="this.form.sector.value='';this.form.block.value='';this.form.submit()"><option value="">Any (incl. outside projects)</option>
            <?php foreach ($projects as $p): ?><option value="<?= e($p['slug']) ?>"<?= $q['project'] === $p['slug'] ? ' selected' : '' ?>><?= e($p['name']) ?></option><?php endforeach; ?>
          </select>
        </div>
        <div class="find-field">
          <label for="rs"><i class="fa-solid fa-layer-group"></i> Category</label>
          <select id="rs" name="sector" data-depends="rp" onchange="this.form.block.value='';this.form.submit()">
            <option value="">All categories</option>
            <?php foreach ($projects as $p) foreach ($p['sectors'] as $sec => $bl): ?>
              <option value="<?= e($sec) ?>" data-project="<?= e($p['slug']) ?>"<?= $q['sector'] === $sec ? ' selected' : '' ?>><?= e($p['tree'][$sec]['label'] ?? $sec) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="find-field">
          <label for="rb"><i class="fa-solid fa-map-pin"></i> Subcategory</label>
          <select id="rb" name="block" data-depends="rs" data-attr="sector" onchange="this.form.submit()">
            <option value="">All subcategories</option>
            <?php foreach ($projects as $p) foreach ($p['sectors'] as $sec => $bl) foreach ($bl as $b): ?>
              <option value="<?= e($b) ?>" data-sector="<?= e($sec) ?>"<?= $q['block'] === $b ? ' selected' : '' ?>><?= e($p['tree'][$sec]['subs'][$b]['label'] ?? $b) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="find-field">
          <label for="rent-price"><i class="fa-solid fa-wallet"></i> Monthly rent</label>
          <select id="rent-price" name="budget">
            <?php foreach (['' => 'Any rent', 'r-u40' => 'Under 40,000', 'r-40-80' => '40,000 – 80,000', 'r-80+' => '80,000 +'] as $k => $v): ?>
              <option value="<?= $k ?>"<?= get_str('budget') === $k ? ' selected' : '' ?>><?= e($v) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="find-field">
          <label for="rent-beds"><i class="fa-solid fa-bed"></i> Bedrooms</label>
          <select id="rent-beds" name="beds">
            <?php foreach ([0 => 'Any', 2 => '2+', 3 => '3+', 4 => '4+'] as $k => $v): ?><option value="<?= $k ?>"<?= $q['beds'] === $k ? ' selected' : '' ?>><?= $v ?></option><?php endforeach; ?>
          </select>
        </div>
        <button class="btn btn-solid" type="submit"><i class="fa-solid fa-magnifying-glass"></i> Find rentals</button>
      </div>
      <div class="find-extra">
        <label class="find-chip"><input type="checkbox" name="available" value="1"<?= $q['available'] ? ' checked' : '' ?> onchange="this.form.submit()"><i class="fa-solid fa-bolt"></i> Available now</label>
        <label class="find-chip"><input type="checkbox" name="verified" value="1"<?= $q['verified'] ? ' checked' : '' ?> onchange="this.form.submit()"><i class="fa-solid fa-circle-check"></i> Ownership verified only</label>
        <a class="find-chip" href="rent.php"><i class="fa-solid fa-rotate-left"></i> Reset</a>
      </div>
    </form>
  </div>
</section>
<style>
  /* ---------- STATS BAND (Compact Version) ---------- */
.band-grid {
  display: grid;
  /* 4 columns ki jagah auto-fit use karein taake boxes apni size ke hisaab se rahein */
  grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); 
  gap: 12px; /* Gap kam kiya */
  margin: 16px 0 20px;
}

.band-grid > div {
  background: var(--paper-2);
  border: 1px solid var(--line);
  border-radius: var(--r); /* Radius thoda kam kiya (14px) */
  padding: 10px 18px; /* Padding bohot kam ki */
  box-shadow: var(--shadow-sm);
  position: relative;
  overflow: hidden;
  transition: transform .3s var(--ease), box-shadow .3s;
}

/* Gold accent line ko chhota kiya */
.band-grid > div::before {
  content: "";
  position: absolute;
  top: 0;
  left: 0;
  width: 32px;
  height: 2px;
  background: var(--gold-2);
  border-radius: 0 0 3px 0;
}

.band-grid > div:hover {
  transform: translateY(-2px);
  box-shadow: var(--shadow);
}

.stat-num {
  font-family: var(--serif);
  /* Font size bohot chhota kar diya taake box compact lage */
  font-size: clamp(24px, 2.5vw, 32px); 
  font-weight: 600;
  line-height: 1.1;
  color: var(--green-deep);
  margin-bottom: 4px;
}

.band-grid p {
  margin: 0;
  font-size: 12.5px; /* Text size chhota kiya */
  color: var(--muted);
  font-weight: 500;
  line-height: 1.3;
}

/* Responsive Design */
@media (max-width: 980px) {
  .band-grid {
    grid-template-columns: repeat(2, 1fr);
  }
}

@media (max-width: 560px) {
  .band-grid {
    grid-template-columns: 1fr;
    gap: 10px;
  }
  .band-grid > div {
    padding: 14px 16px;
  }
  .stat-num {
    font-size: 26px;
  }
}
</style>
<section class="sec-tight" style="padding-top:8px">
  <div class="wrap">
    <div class="band rv" style="margin-bottom:22px">
      <div class="band-grid">
        <div><div class="stat-num" data-to="<?= $availableCount ?>">0</div><p>Rentals available now</p></div>
        <div><div class="stat-num" data-to="<?= $rentedCount ?>">0</div><p>Recently rented out</p></div>
        <div><div class="stat-num" data-to="<?= count(array_filter($allRent, fn($l) => listing_badge($l) !== '')) ?>">0</div><p>Ownership verified at publication</p></div>
        <div><div class="stat-num" data-to="24" data-suffix=" hrs">0</div><p>Typical admin review time</p></div>
      </div>
    </div>
    <div class="result-bar">
      <div><h2><?= count($rows) ?> rental<?= count($rows) === 1 ? '' : 's' ?></h2><p>Monthly rent shown. Advance and security as agreed with the owner.</p></div>
      <a href="post-property.php?purpose=rent" class="btn btn-ghost btn-sm"><i class="fa-solid fa-plus"></i> Rent out your property</a>
    </div>
    <?php if ($rows): ?>
      <div class="listing-grid"><?php foreach ($rows as $i => $l) echo render_card($l, ($i % 3) * 60); ?></div>
    <?php else: ?>
      <div class="empty-note"><i class="fa-solid fa-house-circle-xmark"></i>No rentals match these filters. <a class="gold" href="rent.php">Clear filters</a>.</div>
    <?php endif; ?>
  </div>
</section>
</main>

<?php require __DIR__ . '/includes/footer.php'; ?>
</body>
</html>
