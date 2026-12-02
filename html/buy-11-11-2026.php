<?php
$active = 'buy';
$pageTitle = 'Buy Plots & Homes — Shalimar Properties';
require __DIR__ . '/includes/header.php';

$q = [
  'q' => get_str('q'), 'project' => get_str('project'), 'sector' => get_str('sector'), 'block' => get_str('block'),
  'type' => get_str('type'), 'beds' => (int)get_str('beds'), 'verified' => get_str('verified') !== '',
  'available' => get_str('available') !== '', 'agency' => (int)get_str('agency'),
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
$rows = filter_listings(['sale', 'resale', 'project'], $q);
$agency = $q['agency'] ? party($q['agency']) : null;
$tabs = ['' => ['All', 'fa-border-all'], 'plot' => ['Plots', 'fa-map'], 'house' => ['Houses', 'fa-house'], 'apartment' => ['Apartments', 'fa-building'], 'office' => ['Offices', 'fa-briefcase'], 'commercial' => ['Shops', 'fa-store']];
?>
<main id="main">
<section class="page-hero">
  <div class="wrap">
    <div class="crumbs"><a href="index.php">Home</a><span>/</span><span>Buy</span></div>
    <h1>Plots &amp; homes for sale</h1>
    <p class="lede">Resale plots, plot files, houses and project units in Shalimar communities — check each listing's ownership verification badge and selling method.</p>

    <form class="find-box" method="get" action="buy.php">
      <input type="hidden" name="type" id="buyType" value="<?= e($q['type']) ?>">
      <?php if ($q['agency']): ?><input type="hidden" name="agency" value="<?= (int)$q['agency'] ?>"><?php endif; ?>
      <div class="find-tabs" data-target="buyType" data-autosubmit="1" role="tablist">
        <?php foreach ($tabs as $k => $t): ?>
          <button type="button" class="find-tab<?= $q['type'] === $k ? ' on' : '' ?>" data-value="<?= e($k) ?>"><i class="fa-solid <?= $t[1] ?>"></i> <?= e($t[0]) ?></button>
        <?php endforeach; ?>
      </div>
      <div class="find-grid">
        <div class="find-field">
          <label for="buy-loc"><i class="fa-solid fa-location-dot"></i> Sector, block or area</label>
          <input id="buy-loc" name="q" type="search" value="<?= e($q['q']) ?>" placeholder="Golf Avenue, Awan Chowk, Liberty Market…">
        </div>
        <div class="find-field">
          <label for="bp"><i class="fa-solid fa-city"></i> Project</label>
          <select id="bp" name="project" onchange="this.form.sector.value='';this.form.block.value='';this.form.submit()"><option value="">All projects</option>
            <?php foreach ($projects as $p): ?><option value="<?= e($p['slug']) ?>"<?= $q['project'] === $p['slug'] ? ' selected' : '' ?>><?= e($p['name']) ?></option><?php endforeach; ?>
          </select>
        </div>
        <div class="find-field">
          <label for="bs"><i class="fa-solid fa-layer-group"></i> Category</label>
          <select id="bs" name="sector" data-depends="bp" onchange="this.form.block.value='';this.form.submit()">
            <option value="">All categories</option>
            <?php foreach ($projects as $p) foreach ($p['sectors'] as $sec => $bl): ?>
              <option value="<?= e($sec) ?>" data-project="<?= e($p['slug']) ?>"<?= $q['sector'] === $sec ? ' selected' : '' ?>><?= e($p['tree'][$sec]['label'] ?? $sec) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="find-field">
          <label for="bb"><i class="fa-solid fa-map-pin"></i> Subcategory</label>
          <select id="bb" name="block" data-depends="bs" data-attr="sector" onchange="this.form.submit()">
            <option value="">All subcategories</option>
            <?php foreach ($projects as $p) foreach ($p['sectors'] as $sec => $bl) foreach ($bl as $b): ?>
              <option value="<?= e($b) ?>" data-sector="<?= e($sec) ?>"<?= $q['block'] === $b ? ' selected' : '' ?>><?= e($p['tree'][$sec]['subs'][$b]['label'] ?? $b) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="find-field">
          <label for="buy-budget"><i class="fa-solid fa-coins"></i> Budget</label>
          <select id="buy-budget" name="budget">
            <?php foreach (['' => 'Any budget', 'u50l' => 'Under 50 Lac', '50l-1c' => '50 Lac – 1 Crore', '1c-2c' => '1 – 2 Crore', '2c-5c' => '2 – 5 Crore', '5c+' => '5 Crore +'] as $k => $v): ?>
              <option value="<?= $k ?>"<?= get_str('budget') === $k ? ' selected' : '' ?>><?= e($v) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="find-field">
          <label for="buy-beds"><i class="fa-solid fa-bed"></i> Bedrooms</label>
          <select id="buy-beds" name="beds">
            <?php foreach ([0 => 'Any', 2 => '2+', 3 => '3+', 4 => '4+', 5 => '5+'] as $k => $v): ?><option value="<?= $k ?>"<?= $q['beds'] === $k ? ' selected' : '' ?>><?= $v ?></option><?php endforeach; ?>
          </select>
        </div>
        <button class="btn btn-solid" type="submit"><i class="fa-solid fa-magnifying-glass"></i> Search</button>
      </div>
      <div class="find-extra">
        <label class="find-chip"><input type="checkbox" name="verified" value="1"<?= $q['verified'] ? ' checked' : '' ?> onchange="this.form.submit()"><i class="fa-solid fa-circle-check"></i> Ownership verified only</label>
        <label class="find-chip"><input type="checkbox" name="available" value="1"<?= $q['available'] ? ' checked' : '' ?> onchange="this.form.submit()"><i class="fa-solid fa-eye-slash"></i> Hide sold</label>
        <a class="find-chip" href="insights.php"><i class="fa-solid fa-chart-line"></i> Check market prices</a>
        <a class="find-chip" href="buy.php"><i class="fa-solid fa-rotate-left"></i> Reset</a>
      </div>
    </form>
  </div>
</section>

<section class="sec-tight" style="padding-top:35px">
  <div class="wrap">
    <div class="result-bar">
      <div>
        <h2><?= count($rows) ?> propert<?= count($rows) === 1 ? 'y' : 'ies' ?> for sale<?= $agency ? ' by ' . e($agency['name']) : '' ?></h2>
        <p>Available listings first · newest first. Sold properties stay visible with a “Sold” tag for price reference.</p>
      </div>
      <a href="post-property.php" class="btn btn-ghost btn-sm"><i class="fa-solid fa-plus"></i> Sell your property</a>
    </div>
    <?php if ($rows): ?>
      <div class="listing-grid">
        <?php foreach ($rows as $i => $l) echo render_card($l, ($i % 3) * 60); ?>
      </div>
    <?php else: ?>
      <div class="empty-note"><i class="fa-solid fa-magnifying-glass"></i>No listings match these filters. <a class="gold" href="buy.php">Clear filters</a> or <a class="gold" href="wanted.php">post a wanted ad</a>.</div>
    <?php endif; ?>
  </div>
</section>

<section class="sec-tight">
  <div class="wrap">
    <div class="soft-band rv two-col">
      <div>
        <span class="kicker">Buyer protection</span>
        <h2 style="margin:0;font-size:clamp(22px,2.6vw,30px)">Know who is selling before you call</h2>
        <p class="muted" style="margin:8px 0 0;max-width:46ch">The ownership badge confirms booking OTP and ERP ownership checks at publication. Its date records that check; it does not verify the public contact number. Selling method is shown separately.</p>
      </div>
      <div class="panel">
        <ol class="steps" style="margin:0">
          <li><div><h4>Booking OTP</h4><p>The current booking owner's registered mobile was verified for publication.</p></div></li>
          <li><div><h4>ERP ownership check</h4><p>Ownership and resale eligibility were checked before publication.</p></div></li>
          <li><div><h4>Selling method</h4><p>Self Sell, Shalimar Agent or Authorized Agency is shown separately.</p></div></li>
        </ol>
      </div>
    </div>
  </div>
</section>
</main>

<?php require __DIR__ . '/includes/footer.php'; ?>
</body>
</html>
