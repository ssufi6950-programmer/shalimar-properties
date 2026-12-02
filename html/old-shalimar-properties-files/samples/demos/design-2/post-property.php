<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/upload.php';

$roles = roles();
$projects = projects();
$errors = [];
$result = null;
$old = $_POST;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_ok()) $errors[] = 'Your session expired. Please submit the form again.';
    if (post_str('website') !== '') $errors[] = 'Submission rejected.'; // honeypot
    $_SESSION['post_times'] = array_filter($_SESSION['post_times'] ?? [], fn($t) => $t > time() - 3600);
    if (count($_SESSION['post_times']) >= 10) $errors[] = 'Too many submissions in the last hour. Please try again later.';

    $role = post_str('role', 30);
    if (!isset($roles[$role])) $role = 'public';
    $code = strtoupper(post_str('code', 30));
    $phone = post_str('phone', 20);
    $name = post_str('name', 80);
    $purpose = post_str('purpose', 10);
    $category = post_str('category', 20);
    $projectKey = post_str('project', 60);
    $sector = post_str('sector', 60);
    $block = post_str('block', 60);
    $title = post_str('title', 120);
    $desc = post_str('description', 2000);
    $location = post_str('location', 120);
    $city = post_str('city', 40);
    $price = (int)digits(post_str('price', 15));
    $size = (float)str_replace(',', '', post_str('size', 10));
    $beds = max(0, min(20, (int)post_str('beds', 2)));
    $baths = max(0, min(20, (int)post_str('baths', 2)));

    // --- who is posting? verify membership code + registered mobile
    $party = null;
    $verifyNote = '';
    if ($role !== 'public') {
        $party = find_party($code, $phone);
        if (!$party) {
            $verifyNote = 'Membership code / mobile did not match our records, so this was submitted as a third-party listing for review.';
            $role = 'public';
        } else {
            $role = $party['role'];
            $name = $party['name'];
        }
    }
    $mode = $roles[$role]['mode'] ?? 'review';
    if ($mode === 'blocked') $errors[] = 'Posting is currently not allowed for “' . ($roles[$role]['label'] ?? $role) . '”. Please contact our office.';

    // --- validation
    if (!in_array($purpose, ['sale', 'resale', 'rent', 'project'], true)) $errors[] = 'Choose whether the property is for sale, resale or rent.';
    if ($purpose === 'project' && $role !== 'developer') $purpose = 'sale';
    if (!in_array($category, CATEGORIES, true)) $errors[] = 'Choose a property type.';
    if ($projectKey !== '' && !isset($projects[$projectKey])) $errors[] = 'Unknown project selected.';
    if ($projectKey !== '') {
        $secs = $projects[$projectKey]['sectors'] ?? [];
        if ($sector !== '' && !isset($secs[$sector])) $errors[] = 'Choose a valid sector for this project.';
        if ($block !== '' && ($sector === '' || !in_array($block, $secs[$sector] ?? [], true))) $errors[] = 'Choose a valid block for this sector.';
        $city = $projects[$projectKey]['city'] ?? $city;
    } elseif ($location === '') {
        $errors[] = 'Enter the area / society for properties outside Shalimar projects.';
    }
    if (mb_strlen($title) < 8) $errors[] = 'Please write a descriptive title (at least 8 characters).';
    if ($price < 1000) $errors[] = 'Enter a valid price in PKR.';
    if ($size <= 0 || $size > 100000) $errors[] = 'Enter a valid size.';
    if ($name === '') $errors[] = 'Enter your name.';
    if (strlen(digits($phone)) < 10) $errors[] = 'Enter a valid mobile number.';
    if ($city === '') $city = 'Sargodha';

    if (!$errors) {
        [$images, $imgErrors] = save_uploaded_images('photos');
        $unit = $projectKey ? ($projects[$projectKey]['unit'] ?? 'marla') : 'marla';
        $status = in_array($mode, ['live', 'live_logged'], true) ? 'live' : 'pending';
        $now = date('Y-m-d H:i');
        $listing = [
            'title' => $title, 'purpose' => $purpose, 'category' => $category,
            'project' => $projectKey ?: null, 'sector' => $projectKey ? $sector : '', 'block' => $projectKey ? $block : '',
            'city' => $city, 'location' => $projectKey ? '' : $location,
            'price' => $price, 'size' => $size, 'unit' => $unit, 'beds' => $beds, 'baths' => $baths,
            'description' => $desc, 'images' => $images ?: [category_art($category)],
            'poster' => ['role' => $role, 'party_id' => $party['id'] ?? null, 'name' => $name, 'phone' => $phone, 'verified' => (bool)$party],
            'status' => $status, 'deal' => 'available', 'created_at' => $now, 'published_at' => $status === 'live' ? $now : null,
            'review_note' => $verifyNote, 'source' => 'Submitted via website',
        ];
        $saved = store_update('listings', function (array &$rows) use ($listing) {
            $listing['id'] = next_id($rows);
            $listing['ref'] = 'SP-' . (1000 + $listing['id']);
            $rows[] = $listing;
            return $listing;
        });
        $_SESSION['post_times'][] = time();
        $who = $name . ($party ? ' (' . $party['code'] . ')' : ' (unverified)');
        $msg = [
            'live' => 'Published instantly — ' . ($roles[$role]['badge'] ?: 'verified poster'),
            'live_logged' => 'Agency upload published instantly and logged on record',
            'review' => 'Submitted for admin review (third party)',
        ][$mode] ?? 'Submitted';
        add_record($msg, $saved['ref'] . ' · ' . $saved['title'] . ' · by ' . $who, (int)$saved['id'], $who);
        $result = ['listing' => $saved, 'mode' => $mode, 'imgErrors' => $imgErrors, 'note' => $verifyNote];
        $old = [];
    }
}

$active = '';
$heroPhoto = 'ssc-entrance';
$pageTitle = 'Post a Property — Shalimar Properties';
require __DIR__ . '/includes/header.php';
$v = fn($k, $d = '') => e($old[$k] ?? $d);
$sel = fn($k, $val, $d = '') => (($old[$k] ?? $d) === $val) ? ' selected' : '';
$roleNow = $old['role'] ?? 'owner';
$purposeDefault = get_str('purpose') === 'rent' ? 'rent' : 'resale';
?>
<main id="main">
<section class="page-hero">
  <div class="wrap">
    <div class="crumbs"><a href="index.php">Home</a><span>/</span><span>Post a property</span></div>
    <h1>Post a property</h1>
    <p class="lede">Shalimar Group customers and authorized agencies publish instantly. Anyone else can submit too — the listing goes live after our team approves it.</p>
  </div>
</section>

<section class="sec-tight" style="padding-top:6px">
  <div class="wrap" style="max-width:920px">
  <?php if ($result): $L = $result['listing']; ?>
    <div class="panel rv in" style="text-align:center;padding:30px">
      <?php if ($L['status'] === 'live'): ?>
        <div style="font-size:40px;color:var(--green)"><i class="fa-solid fa-circle-check"></i></div>
        <h2 style="margin:8px 0 4px">Your listing is live</h2>
        <p class="muted"><?= $result['mode'] === 'live_logged' ? 'As an authorized agency your post was published immediately and recorded in our agency upload log.' : 'Published instantly with your verified badge.' ?></p>
      <?php else: ?>
        <div style="font-size:40px;color:var(--gold)"><i class="fa-solid fa-hourglass-half"></i></div>
        <h2 style="margin:8px 0 4px">Submitted for review</h2>
        <p class="muted">Thank you. Our team will verify the details and publish it after approval, usually within 24 hours.</p>
        <?php if ($result['note']): ?><div class="alert alert-info" style="text-align:left"><i class="fa-solid fa-circle-info"></i> <?= e($result['note']) ?></div><?php endif; ?>
      <?php endif; ?>
      <?php foreach ($result['imgErrors'] as $ie): ?><div class="alert alert-err" style="text-align:left"><i class="fa-solid fa-triangle-exclamation"></i> <?= e($ie) ?></div><?php endforeach; ?>
      <p style="margin:6px 0 16px"><b>Reference:</b> <?= e($L['ref']) ?> · <?= e($L['title']) ?></p>
      <div style="display:flex;gap:8px;justify-content:center;flex-wrap:wrap">
        <?php if ($L['status'] === 'live'): ?><a class="btn btn-solid" href="listing.php?id=<?= (int)$L['id'] ?>">View listing</a><?php endif; ?>
        <a class="btn btn-ghost" href="post-property.php">Post another</a>
      </div>
    </div>
  <?php else: ?>
    <?php if ($errors): ?><div class="alert alert-err"><i class="fa-solid fa-triangle-exclamation"></i><div><?php foreach ($errors as $er): ?><div><?= e($er) ?></div><?php endforeach; ?></div></div><?php endif; ?>

    <form method="post" enctype="multipart/form-data" class="panel" id="postForm" novalidate>
      <?= csrf_field() ?>
      <input type="text" name="website" value="" tabindex="-1" autocomplete="off" style="position:absolute;left:-9999px" aria-hidden="true">
      <h3><span class="gold">1.</span> Who is posting?</h3>
      <p class="muted" style="margin:0 0 12px;font-size:13.5px">Upload rights are managed by Shalimar Group. Verify with your membership / agency code and registered mobile.</p>
      <div class="role-picker">
        <?php foreach ($roles as $rk => $r): if ($rk === 'public' || $r['mode'] === 'blocked') continue; ?>
          <label class="role-opt"><input type="radio" name="role" value="<?= e($rk) ?>"<?= $roleNow === $rk ? ' checked' : '' ?>>
            <i class="fa-solid <?= $rk === 'agency' ? 'fa-briefcase' : ($rk === 'owner' ? 'fa-house-user' : 'fa-building-shield') ?>"></i><b><?= e($r['label']) ?></b>
            <small><?= e(['live' => 'Goes live instantly', 'live_logged' => 'Live instantly · logged on record', 'review' => 'Reviewed before going live'][$r['mode']] ?? '') ?><?= $r['badge'] ? ' · “' . e($r['badge']) . '” badge' : '' ?></small></label>
        <?php endforeach; ?>
        <?php if (($roles['public']['mode'] ?? 'review') !== 'blocked'): ?>
        <label class="role-opt"><input type="radio" name="role" value="public"<?= $roleNow === 'public' ? ' checked' : '' ?>>
          <i class="fa-solid fa-user"></i><b>Someone else</b><small>Not a Shalimar customer or authorized agency · approved by admin first</small></label>
        <?php endif; ?>
      </div>

      <div class="form-grid" style="margin-top:14px">
        <div class="fld" id="codeField"><label for="code">Membership / agency code</label><input id="code" name="code" value="<?= $v('code') ?>" placeholder="e.g. SG-1001 or AG-201" autocomplete="off"><p class="hint">Printed on your allotment letter / agency authorization.</p></div>
        <div class="fld"><label for="phone">Registered mobile</label><input id="phone" name="phone" inputmode="tel" value="<?= $v('phone') ?>" placeholder="03xx-xxxxxxx" required></div>
        <div class="fld full" id="nameField"><label for="name">Your name</label><input id="name" name="name" value="<?= $v('name') ?>" placeholder="Full name"></div>
      </div>
      <div class="alert alert-info" style="margin:12px 0 0"><i class="fa-solid fa-flask"></i><div><b>Demo codes:</b> owner <code>SG-1001</code> + <code>0300-1112233</code> · agency <code>AG-201</code> + <code>0311-1000201</code> · Shalimar official <code>SG-DEV</code> + <code>0304-1112627</code>. Any other details are treated as third-party (pending review).</div></div>

      <h3 style="margin-top:22px"><span class="gold">2.</span> Property details</h3>
      <div class="form-grid" style="margin-top:10px">
        <div class="fld"><label for="purpose">Listing for</label>
          <select id="purpose" name="purpose">
            <option value="resale"<?= $sel('purpose', 'resale', $purposeDefault) ?>>Sale / resale</option>
            <option value="sale"<?= $sel('purpose', 'sale', $purposeDefault) ?>>Sale (new / first owner)</option>
            <option value="rent"<?= $sel('purpose', 'rent', $purposeDefault) ?>>Rent</option>
            <option value="project"<?= $sel('purpose', 'project', $purposeDefault) ?>>Project unit (Shalimar official only)</option>
          </select></div>
        <div class="fld"><label for="category">Property type</label>
          <select id="category" name="category"><?php foreach (CATEGORIES as $c): ?><option value="<?= $c ?>"<?= $sel('category', $c, 'plot') ?>><?= e(category_label($c)) ?></option><?php endforeach; ?></select></div>
        <div class="fld"><label for="project">Project</label>
          <select id="project" name="project"><option value="">Outside Shalimar projects</option>
            <?php foreach ($projects as $p): ?><option value="<?= e($p['slug']) ?>" data-unit="<?= e($p['unit']) ?>"<?= $sel('project', $p['slug']) ?>><?= e($p['name']) ?></option><?php endforeach; ?>
          </select></div>
        <div class="fld"><label for="sector">Sector</label>
          <select id="sector" name="sector" data-depends="project"><option value="">Select sector</option>
            <?php foreach ($projects as $p) foreach ($p['sectors'] as $sec => $blocks): ?><option value="<?= e($sec) ?>" data-project="<?= e($p['slug']) ?>"<?= $sel('sector', $sec) ?>><?= e($sec) ?></option><?php endforeach; ?>
          </select></div>
        <div class="fld"><label for="block">Block</label>
          <select id="block" name="block" data-depends="sector" data-attr="sector"><option value="">Select block</option>
            <?php foreach ($projects as $p) foreach ($p['sectors'] as $sec => $blocks) foreach ($blocks as $b): ?><option value="<?= e($b) ?>" data-sector="<?= e($sec) ?>"<?= $sel('block', $b) ?>><?= e($b) ?></option><?php endforeach; ?>
          </select></div>
        <div class="fld" id="locField"><label for="location">Area / society (outside projects)</label><input id="location" name="location" value="<?= $v('location') ?>" placeholder="e.g. Satellite Town"></div>
        <div class="fld"><label for="city">City</label><input id="city" name="city" value="<?= $v('city', 'Sargodha') ?>"></div>
        <div class="fld"><label for="size">Size <span id="unitLbl">(marla)</span></label><input id="size" name="size" inputmode="decimal" value="<?= $v('size') ?>" placeholder="e.g. 5 or 10 (1 kanal = 20)"></div>
        <div class="fld"><label for="price">Price in PKR <span class="muted" id="priceHint"></span></label><input id="price" name="price" inputmode="numeric" value="<?= $v('price') ?>" placeholder="e.g. 5250000"></div>
        <div class="fld"><label for="beds">Bedrooms</label><input id="beds" name="beds" type="number" min="0" max="20" value="<?= $v('beds', '0') ?>"></div>
        <div class="fld"><label for="baths">Bathrooms</label><input id="baths" name="baths" type="number" min="0" max="20" value="<?= $v('baths', '0') ?>"></div>
        <div class="fld full"><label for="title">Title</label><input id="title" name="title" maxlength="120" value="<?= $v('title') ?>" placeholder="e.g. 10 Marla plot in Sector I, Block C — corner"></div>
        <div class="fld full"><label for="description">Description</label><textarea id="description" name="description" maxlength="2000" placeholder="Possession, corner/park facing, documents status…"><?= $v('description') ?></textarea></div>
        <div class="fld full">
          <label>Photos (optional · up to <?= UPLOAD_MAX_FILES ?> · JPG/PNG/WEBP · max <?= UPLOAD_MAX_BYTES / 1048576 ?> MB each)</label>
          <label class="dropzone"><i class="fa-solid fa-cloud-arrow-up"></i><div style="font-weight:600;margin-top:4px">Tap to choose or drop photos here</div>
            <input type="file" name="photos[]" accept="image/jpeg,image/png,image/webp" multiple data-preview="thumbs" class="sr-only"></label>
          <div class="thumbs" id="thumbs"></div>
        </div>
      </div>
      <button class="btn btn-solid" type="submit" style="margin-top:16px"><i class="fa-solid fa-paper-plane"></i> Submit property</button>
    </form>
  <?php endif; ?>
  </div>
</section>
</main>

<?php require __DIR__ . '/includes/footer.php'; ?>
<script>
(function () {
  const form = document.getElementById("postForm");
  if (!form) return;
  const proj = document.getElementById("project"), unitLbl = document.getElementById("unitLbl"), loc = document.getElementById("locField");
  const price = document.getElementById("price"), hint = document.getElementById("priceHint");
  const codeF = document.getElementById("codeField");
  const sync = () => {
    const o = proj.selectedOptions[0];
    unitLbl.textContent = o && o.dataset.unit === "sqft" ? "(sq ft)" : "(marla)";
    loc.style.display = proj.value ? "none" : "";
    const r = form.querySelector("input[name=role]:checked");
    const pub = !r || r.value === "public";
    codeF.style.display = pub ? "none" : "";
  };
  const fmt = () => {
    const n = +price.value.replace(/\D/g, "");
    hint.textContent = n >= 1e7 ? "· " + (n / 1e7).toFixed(2) + " Crore" : n >= 1e5 ? "· " + (n / 1e5).toFixed(2) + " Lac" : "";
  };
  proj.addEventListener("change", sync);
  form.querySelectorAll("input[name=role]").forEach((r) => r.addEventListener("change", sync));
  price.addEventListener("input", fmt);
  sync(); fmt();
})();
</script>
</body>
</html>
