<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/upload.php';
require_once __DIR__ . '/includes/postflow.php';

/* Post a property — guided flow:
 * 1 Who are you (customer / dealer / agency / someone else)
 * 2 Verify: membership ID + official registered mobile, matched with our records → one-time code (OTP)
 * 3 Property selection: the verified poster's own properties are listed (pre-selected) — hidden from unverified visitors
 * 4 Minimal details: purpose (sale / rent), demand (asking price / rent), photos (optional)
 * Uploaded photos always go to admin image review before they are shown publicly.
 * "Someone else" (and "my property is not listed") use the full form; third-party posts go to review. */

$roles = roles();
$projects = projects();
$errors = [];
$result = null;
$old = $_POST;
$pp = pp_state();
const OTP_TTL = 600;
const OTP_RESEND = 30;

if (get_str('restart') === '1') { pp_reset(); redirect('post-property.php'); }
if (get_str('back') === '1') {
    $st = $pp['step'] ?? 'who';
    if ($st === 'otp') { pp_set(['step' => 'verify', 'who' => $pp['who'] ?? 'owner']); }
    elseif ($st === 'details') { $pp['step'] = 'select'; unset($pp['holding']); pp_set($pp); }
    elseif ($st === 'select' && !empty($pp['project'])) { unset($pp['project'], $pp['holding']); pp_set($pp); }
    else { pp_reset(); }
    redirect('post-property.php');
}

$who = [
    'owner'  => ['Customer', 'Plot / file / unit owner', 'fa-house-user', 'owner'],
    'agency' => ['Agency', 'Authorized realtor', 'fa-briefcase', 'agency'],
];

function pp_rate_ok(): bool
{
    $_SESSION['post_times'] = array_filter($_SESSION['post_times'] ?? [], fn($t) => $t > time() - 3600);
    return count($_SESSION['post_times']) < 10;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  try {
    $do = post_str('do', 20);
    if (!csrf_ok()) $errors[] = 'Your session expired. Please try again.';
    elseif (post_str('website') !== '') $errors[] = 'Submission rejected.';
    elseif ($do === 'who') {
        $w = post_str('who', 20);
        if ($w === 'public') { $errors[] = 'Only registered Shalimar customers, dealers and agencies can post. Please contact our office to list a property.'; }
        elseif (isset($who[$w])) { pp_set(['step' => 'verify', 'who' => $w]); }
        else $errors[] = 'Please choose who is posting.';
        if (!$errors) redirect('post-property.php');
    } elseif ($do === 'verify' && in_array($pp['step'] ?? '', ['verify', 'otp'], true)) {
        $code = strtoupper(post_str('code', 30));
        $phone = post_str('phone', 20);
        $_SESSION['pp_verify_tries'] = array_filter($_SESSION['pp_verify_tries'] ?? [], fn($t) => $t > time() - 900);
        if (count($_SESSION['pp_verify_tries']) >= 8) $errors[] = 'Too many attempts. Please wait 15 minutes and try again.';
        else {
            $_SESSION['pp_verify_tries'][] = time();
            $party = find_party($code, $phone);
            $want = $who[$pp['who'] ?? 'owner'][3] ?? 'owner';
            if (!$party) $errors[] = 'This membership ID and mobile number do not match our records. Please use the official registered mobile number, or contact our office.';
            elseif ($party['role'] !== $want && !($party['role'] === 'developer')) $errors[] = 'This ID is registered as “' . ($roles[$party['role']]['label'] ?? $party['role']) . '”. Please go back and choose the matching option.';
            elseif (($roles[$party['role']]['mode'] ?? 'review') === 'blocked') $errors[] = 'Posting is currently paused for this account type. Please contact our office.';
            else {
                $otp = (string)random_int(100000, 999999);
                pp_set(['step' => 'otp', 'who' => $pp['who'], 'party_id' => (int)$party['id'], 'otp' => hash('sha256', $otp . session_id()), 'otp_exp' => time() + OTP_TTL, 'otp_tries' => 0, 'demo_otp' => $otp,
                        'masked' => substr(digits($party['phone']), 0, 4) . '-•••' . substr(digits($party['phone']), -4)]);
                pp_log('Poster verification code sent', ($party['code'] ?? '') . ' · ' . ($party['name'] ?? ''), null, $party['name'] ?? 'poster');
                redirect('post-property.php');
            }
        }
    } elseif ($do === 'otp' && ($pp['step'] ?? '') === 'otp') {
        $in = digits(post_str('otp', 10));
        if (time() > ($pp['otp_exp'] ?? 0)) { $errors[] = 'The code has expired. Please request a new one.'; }
        elseif (($pp['otp_tries'] ?? 0) >= 5) { $errors[] = 'Too many wrong codes. Please start again.'; }
        elseif (!hash_equals((string)($pp['otp'] ?? ''), hash('sha256', $in . session_id()))) { $pp['otp_tries'] = ($pp['otp_tries'] ?? 0) + 1; pp_set($pp); $errors[] = 'That code is not correct.'; }
        else {
            session_regenerate_id(true);
            pp_set(['step' => 'select', 'who' => $pp['who'], 'party_id' => $pp['party_id'], 'verified_at' => time()]);
            redirect('post-property.php');
        }
    } elseif ($do === 'resend' && ($pp['step'] ?? '') === 'otp') {
        $party = party((int)($pp['party_id'] ?? 0));
        if (!$party) { pp_set(['step' => 'verify', 'who' => $pp['who']]); redirect('post-property.php'); }
        if (time() - (($pp['otp_exp'] ?? 0) - OTP_TTL) < OTP_RESEND) $errors[] = 'Please wait a few seconds before requesting a new code.';
        elseif (($pp['resends'] ?? 0) >= 3) $errors[] = 'Too many codes requested. Please start again later.';
        else {
            $otp = (string)random_int(100000, 999999);
            $pp['otp'] = hash('sha256', $otp . session_id()); $pp['otp_exp'] = time() + OTP_TTL; $pp['otp_tries'] = 0; $pp['demo_otp'] = $otp; $pp['resends'] = ($pp['resends'] ?? 0) + 1;
            pp_set($pp);
            pp_log('Poster verification code re-sent', ($party['code'] ?? '') . ' · ' . ($party['name'] ?? ''), null, $party['name'] ?? 'poster');
            redirect('post-property.php?sent=1');
        }
    } elseif ($do === 'project' && ($pp['step'] ?? '') === 'select' && !empty($pp['party_id'])) {
        $slug = post_str('project', 60);
        $party = party((int)$pp['party_id']);
        $hs = $party ? array_filter(party_holdings($party), fn($h) => ($h['project'] ?? '') === $slug) : [];
        if (!isset($projects[$slug]) || !$hs) $errors[] = 'Please choose a project where you have a registered property.';
        else { $pp['project'] = $slug; unset($pp['holding']); pp_set($pp); redirect('post-property.php'); }
    } elseif ($do === 'select' && ($pp['step'] ?? '') === 'select' && !empty($pp['party_id']) && !empty($pp['project'])) {
        $hid = post_str('holding', 40);
        $party = party((int)$pp['party_id']);
        $hs = $party ? party_holdings($party) : [];
        $found = null; foreach ($hs as $h) if ($h['hid'] === $hid && ($h['project'] ?? '') === $pp['project']) $found = $h;
        $fc = post_str('fcat', 60); $fs = post_str('fsub', 60); $ftree = $projects[$pp['project']]['tree'] ?? [];
        if (!$found) $errors[] = 'Please choose one of your registered properties in this project.';
        elseif ($fc === '') $errors[] = 'Please select a category and sub-category first.';
        elseif ($fc === '_other' ? (($found['sector'] ?? '') !== '' || $fs !== '') : (!isset($ftree[$fc]) || ($found['sector'] ?? '') !== $fc || ($found['block'] ?? '') !== $fs || ($fs !== '' && !isset($ftree[$fc]['subs'][$fs])))) $errors[] = 'The selected property is not in the chosen category / sub-category.';
        else { $pp['step'] = 'details'; $pp['holding'] = $found; pp_set($pp); redirect('post-property.php'); }
    } elseif ($do === 'details' && ($pp['step'] ?? '') === 'details') {
        $party = party((int)$pp['party_id']);
        $h = $pp['holding'] ?? null;
        if ($party && $h) { $ok = false; foreach (party_holdings($party) as $x) if ($x['hid'] === ($h['hid'] ?? '') && ($x['project'] ?? '') === ($pp['project'] ?? '')) { $ok = true; $h = $x; } if (!$ok) $h = null; }
        $purpose = post_str('purpose', 10);
        $price = (int)digits(post_str('price', 15));
        $note = post_str('description', 1200);
        $svcDefault = $purpose === 'rent' ? (int)round($price / 2) : (int)round($price * 0.01);
        $svcRaw = digits(post_str('service', 15));
        $svc = $svcRaw === '' ? $svcDefault : (int)$svcRaw;
        $docs = (int)digits(post_str('docs', 15));
        if ($price >= 1000 && $svc > $price) $errors[] = 'Service charges cannot be more than the demand.';
        $allowed = ['resale', 'rent'] ; if (($party['role'] ?? '') === 'developer') $allowed[] = 'project';
        if (!$party || !$h) $errors[] = 'Your session expired. Please verify again.';
        if (!in_array($purpose, $allowed, true)) $errors[] = 'Choose whether you want to sell or rent out this property.';
        if ($price < 1000) $errors[] = $purpose === 'rent' ? 'Enter your monthly rent demand in PKR.' : 'Enter your asking price (demand) in PKR.';
        if (!pp_rate_ok()) $errors[] = 'Too many submissions in the last hour. Please try again later.';
        if (!$errors) {
            [$images, $imgErrors] = save_uploaded_images('photos');
            $role = $party['role'];
            $mode = $roles[$role]['mode'] ?? 'review';
            $status = in_array($mode, ['live', 'live_logged'], true) ? 'live' : 'pending';
            $now = date('Y-m-d H:i');
            $title = holding_title($h);
            $listing = [
                'title' => $title, 'purpose' => $purpose, 'category' => $h['category'],
                'project' => $h['project'] ?: null, 'sector' => $h['sector'] ?? '', 'block' => $h['block'] ?? '',
                'city' => $projects[$h['project']]['city'] ?? 'Sargodha', 'location' => '',
                'charges' => ['service' => $svc, 'service_basis' => $svc === $svcDefault ? ($purpose === 'rent' ? 'half_rent' : 'one_percent') : 'custom', 'docs' => $docs],
                'price' => $price, 'size' => (float)$h['size'], 'unit' => $h['unit'] ?? 'marla', 'beds' => (int)($h['beds'] ?? 0), 'baths' => (int)($h['baths'] ?? 0),
                'description' => $note !== '' ? $note : ($h['plot_no'] ?? ''),
                'images' => $images ?: [category_art($h['category'])], 'images_status' => $images ? 'pending' : 'none',
                'poster' => ['role' => $role, 'party_id' => (int)$party['id'], 'name' => $party['name'], 'phone' => $party['phone'], 'verified' => true],
                'holding' => ['hid' => $h['hid'], 'no' => $h['plot_no'] ?? ''],
                'status' => $status, 'deal' => 'available', 'created_at' => $now, 'published_at' => $status === 'live' ? $now : null,
                'review_note' => '', 'source' => 'Verified poster (OTP) via website',
            ];
            $saved = store_update('listings', function (array &$rows) use ($listing) {
                $listing['id'] = next_id($rows);
                $listing['ref'] = 'SP-' . (1000 + $listing['id']);
                $rows[] = $listing;
                return $listing;
            });
            $_SESSION['post_times'][] = time();
            $by = $party['name'] . ' (' . $party['code'] . ')';
            add_record(['live' => 'Published instantly — verified poster', 'live_logged' => 'Agency upload published instantly and logged on record'][$mode] ?? 'Submitted for admin review',
                $saved['ref'] . ' · ' . $saved['title'] . ' · by ' . $by . ($images ? ' · ' . count($images) . ' photo(s) sent to image review' : ''), (int)$saved['id'], $by);
            $result = ['listing' => $saved, 'mode' => $mode, 'imgErrors' => $imgErrors, 'note' => '', 'photos' => count($images)];
            $pp['step'] = 'select'; unset($pp['holding']); pp_set($pp);
            $old = [];
        }
    } elseif ($do === 'manual' && false) { // free-form posting removed: select-only flow
        $verified = !empty($pp['party_id']) && ($pp['who'] ?? '') !== 'public';
        $party = $verified ? party((int)$pp['party_id']) : null;
        $role = $party['role'] ?? 'public';
        $name = $party['name'] ?? post_str('name', 80);
        $phone = $party['phone'] ?? post_str('phone', 20);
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
        $mode = $roles[$role]['mode'] ?? 'review';
        if ($mode === 'blocked') $errors[] = 'Posting is currently not allowed for this account type. Please contact our office.';
        if (!pp_rate_ok()) $errors[] = 'Too many submissions in the last hour. Please try again later.';
        if (!in_array($purpose, ['sale', 'resale', 'rent', 'project'], true)) $errors[] = 'Choose whether the property is for sale, resale or rent.';
        if ($purpose === 'project' && $role !== 'developer') $purpose = 'sale';
        if (!in_array($category, CATEGORIES, true)) $errors[] = 'Choose a property type.';
        if ($projectKey !== '' && !isset($projects[$projectKey])) $errors[] = 'Unknown project selected.';
        if ($projectKey !== '') {
            $secs = $projects[$projectKey]['sectors'] ?? [];
            if ($sector !== '' && !isset($secs[$sector])) $errors[] = 'Choose a valid sector for this project.';
            if ($block !== '' && ($sector === '' || !in_array($block, $secs[$sector] ?? [], true))) $errors[] = 'Choose a valid block for this sector.';
            $city = $projects[$projectKey]['city'] ?? $city;
        } elseif ($location === '') $errors[] = 'Enter the area / society for properties outside Shalimar projects.';
        if (mb_strlen($title) < 8) $errors[] = 'Please write a descriptive title (at least 8 characters).';
        if ($price < 1000) $errors[] = 'Enter a valid price / demand in PKR.';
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
                'description' => $desc, 'images' => $images ?: [category_art($category)], 'images_status' => $images ? 'pending' : 'none',
                'poster' => ['role' => $role, 'party_id' => $party['id'] ?? null, 'name' => $name, 'phone' => $phone, 'verified' => (bool)$party],
                'status' => $status, 'deal' => 'available', 'created_at' => $now, 'published_at' => $status === 'live' ? $now : null,
                'review_note' => $party ? 'Verified poster · property not in records' : '', 'source' => 'Submitted via website',
            ];
            $saved = store_update('listings', function (array &$rows) use ($listing) {
                $listing['id'] = next_id($rows);
                $listing['ref'] = 'SP-' . (1000 + $listing['id']);
                $rows[] = $listing;
                return $listing;
            });
            $_SESSION['post_times'][] = time();
            $by = $name . ($party ? ' (' . $party['code'] . ')' : ' (unverified)');
            add_record(['live' => 'Published instantly — verified poster', 'live_logged' => 'Agency upload published instantly and logged on record', 'review' => 'Submitted for admin review (third party)'][$mode] ?? 'Submitted',
                $saved['ref'] . ' · ' . $saved['title'] . ' · by ' . $by . ($images ? ' · ' . count($images) . ' photo(s) sent to image review' : ''), (int)$saved['id'], $by);
            $result = ['listing' => $saved, 'mode' => $mode, 'imgErrors' => $imgErrors, 'note' => '', 'photos' => count($images)];
            $old = [];
        }
    }
  } catch (Throwable $ex) {
    error_log('post-property: ' . $ex->getMessage());
    $errors[] = 'Sorry — we could not save this right now (server storage error). Please try again in a moment or call our office.';
  }
    $pp = pp_state();
}

$step = $pp['step'] ?? 'who';
if ($step === 'manual' || ($pp['who'] ?? '') === 'public') { pp_reset(); $pp = []; $step = 'who'; }
$party = !empty($pp['party_id']) ? party((int)$pp['party_id']) : null;
if (in_array($step, ['select', 'details', 'manual'], true) && ($pp['who'] ?? '') !== 'public' && !$party) { pp_reset(); $step = 'who'; $pp = []; }
$allHold = ($party && in_array($step, ['select', 'details'], true)) ? party_holdings($party) : [];
$selProject = $pp['project'] ?? '';
$holdings = array_values(array_filter($allHold, fn($h) => ($h['project'] ?? '') === $selProject));
$projCounts = []; foreach ($allHold as $h) $projCounts[$h['project']] = ($projCounts[$h['project']] ?? 0) + 1;
$stepNo = ['who' => 1, 'verify' => 2, 'otp' => 2, 'select' => 3, 'details' => 4, 'manual' => (($pp['who'] ?? '') === 'public' ? 2 : 4)][$step] ?? 1;
$isPublic = ($pp['who'] ?? '') === 'public';

$active = '';
$heroPhoto = 'ssc-entrance';
$pageTitle = 'Post a Property — Shalimar Properties';
$bodyClass = 'pp-app';
require __DIR__ . '/includes/header.php';
$v = fn($k, $d = '') => e($old[$k] ?? $d);
$sel = fn($k, $val, $d = '') => (($old[$k] ?? $d) === $val) ? ' selected' : '';
?>
<?php
$titles = ['who' => 'Who’s posting?', 'verify' => 'Verify your ID', 'otp' => 'Enter code', 'select' => ($selProject ? 'Choose property' : 'Choose project'), 'details' => 'Demand & photos', 'manual' => 'Property details'];
$appTitle = $result ? 'All done' : ($titles[$step] ?? 'Post a property');
$total = $isPublic ? 2 : 4;
$backHref = $result ? 'index.php' : ($step === 'who' ? 'index.php' : 'post-property.php?back=1');
$hp = fn() => '<input type="text" name="website" value="" tabindex="-1" autocomplete="off" style="position:absolute;left:-9999px" aria-hidden="true">';
$otpWait = $step === 'otp' ? max(0, OTP_RESEND - (time() - (($pp['otp_exp'] ?? 0) - OTP_TTL))) : 0;
?>
<link rel="stylesheet" href="assets/css/post-app.css?v=14">
<script>try{if(sessionStorage.getItem("paBack")){document.documentElement.classList.add("pa-back");sessionStorage.removeItem("paBack")}}catch(e){}</script>
<div class="ppa-bar" role="banner">
  <a class="ppa-back" href="<?= e($backHref) ?>" data-back aria-label="Back"><i class="fa-solid fa-arrow-left"></i></a>
  <div class="ppa-tt"><b><?= e($appTitle) ?></b><?php if (!$result): ?><small>Step <?= $stepNo ?> of <?= $total ?></small><?php else: ?><small>Post a property</small><?php endif; ?></div>
  <a class="ppa-x" href="index.php" aria-label="Close"><i class="fa-solid fa-xmark"></i></a>
  <div class="ppa-prog" aria-hidden="true"><?php for ($i = 1; $i <= $total; $i++): ?><i class="<?= ($result || $i <= $stepNo) ? 'on' : '' ?>"></i><?php endfor; ?></div>
</div>
<main id="main" class="ppa-main">
<section class="page-hero">
  <div class="wrap">
    <div class="crumbs"><a href="index.php">Home</a><span>/</span><span>Post a property</span></div>
    <h1>Post a property</h1>
    <p class="lede">Verified Shalimar customers and authorized agencies post in under a minute — every photo is reviewed before it goes live.</p>
  </div>
</section>

<section class="sec-tight ppa-sec">
  <div class="wrap ppa-wrap">
  <?php if ($result): $L = $result['listing']; $live = $L['status'] === 'live'; ?>
    <div class="panel ppa-screen ppa-done">
      <div class="ppa-check <?= $live ? '' : 'wait' ?>"><svg viewBox="0 0 64 64" aria-hidden="true"><circle cx="32" cy="32" r="29"/><path d="<?= $live ? 'M19 33.5l9 9 18-19' : 'M32 18v15l9 6' ?>"/></svg></div>
      <h2><?= $live ? 'Your listing is live' : 'Submitted for review' ?></h2>
      <p class="muted"><?= $live ? ($result['mode'] === 'live_logged' ? 'Published instantly as an authorized agency and recorded in our agency upload log.' : 'Published instantly with your verified badge.') : 'Our team will verify the details and publish it after approval, usually within 24 hours.' ?></p>
      <div class="ppa-ref"><span>Reference</span><b><?= e($L['ref']) ?></b><small><?= e($L['title']) ?></small></div>
      <?php if (!empty($result['photos'])): ?><div class="alert alert-info"><i class="fa-solid fa-images"></i><div>Your <?= (int)$result['photos'] ?> photo(s) are in <b>image review</b>. We check quality and pick the best one as the thumbnail — until then a project photo is shown.</div></div><?php endif; ?>
      <?php foreach ($result['imgErrors'] as $ie): ?><div class="alert alert-err"><i class="fa-solid fa-triangle-exclamation"></i> <?= e($ie) ?></div><?php endforeach; ?>
      <div class="ppa-actions">
        <?php if ($live): ?><a class="btn btn-solid ppa-primary" href="listing.php?id=<?= (int)$L['id'] ?>">View listing <i class="fa-solid fa-arrow-right"></i></a><?php endif; ?>
        <?php if ($party): ?><a class="btn btn-ghost" href="post-property.php">Post another</a><?php else: ?><a class="btn btn-ghost" href="index.php">Back to home</a><?php endif; ?>
      </div>
    </div>
  <?php else: ?>
    <ol class="ppw-steps" aria-label="Steps">
      <?php $labels = $isPublic ? ['Who are you', 'Property details'] : ['Who are you', 'Verify', 'Property', 'Demand & photos'];
      foreach ($labels as $i => $lb): $n = $i + 1; ?>
        <li class="<?= $n === $stepNo ? 'on' : ($n < $stepNo ? 'done' : '') ?>"<?= $n === $stepNo ? ' aria-current="step"' : '' ?>><span><?= $n < $stepNo ? '<i class="fa-solid fa-check"></i>' : $n ?></span><em><?= e($lb) ?></em></li>
      <?php endforeach; ?>
    </ol>
    <?php if ($errors): ?><div class="alert alert-err ppa-err" role="alert"><i class="fa-solid fa-triangle-exclamation"></i><div><?php foreach ($errors as $er): ?><div><?= e($er) ?></div><?php endforeach; ?></div></div><?php endif; ?>
    <?php if ($party && $step !== 'otp'): ?><div class="ppw-sum"><span class="ppa-av"><?= e(mb_substr($party['name'], 0, 1)) ?></span><span><b><?= e($party['name']) ?></b><small><?= e($party['code']) ?> · verified <i class="fa-solid fa-circle-check"></i></small></span><a href="post-property.php?restart=1">Sign out</a></div><?php endif; ?>

    <?php if ($step === 'who'): ?>
    <form method="post" class="panel ppa-screen" novalidate>
      <?= csrf_field() ?><input type="hidden" name="do" value="who"><?= $hp() ?>
      <h3 class="ppa-h"><span class="gold">1.</span> Who is posting?</h3>
      <p class="ppa-sub" data-short="Choose your account type to continue.">Upload rights are managed by Shalimar Group. Customers, dealers and agencies verify with their membership ID and registered mobile.</p>
      <div class="ppa-roles">
        <?php $first = true; foreach ($who as $k => $w): if (($roles[$w[3]]['mode'] ?? 'review') === 'blocked') continue; ?>
        <label class="ppa-card"><input type="radio" name="who" value="<?= e($k) ?>"<?= $first ? ' checked' : '' ?>><span class="ic"><i class="fa-solid <?= $w[2] ?>"></i></span><b><?= e($w[0]) ?></b><small><?= e($w[1]) ?></small><span class="tick"><i class="fa-solid fa-check"></i></span></label>
        <?php $first = false; endforeach; ?>

      </div>
      <p class="ppw-lock ppa-office"><i class="fa-solid fa-circle-info"></i><span>Not a registered customer, dealer or agency? <a href="tel:+9248111222084">Call our office</a> to list a property.</span></p>
      <div class="ppa-actions"><button class="btn btn-solid ppa-primary" type="submit">Continue <i class="fa-solid fa-arrow-right"></i></button></div>
    </form>

    <?php elseif ($step === 'verify'): $w = $who[$pp['who']] ?? $who['owner']; $isOwner = $pp['who'] === 'owner'; ?>
    <form method="post" class="panel ppa-screen" novalidate>
      <?= csrf_field() ?><input type="hidden" name="do" value="verify"><?= $hp() ?>
      <h3 class="ppa-h"><span class="gold">2.</span> Verify — <?= e($w[0]) ?></h3>
      <p class="ppa-sub" data-short="We’ll text a code to your registered mobile.">Enter your ID and the <b>official registered mobile</b>. We match both with our records and text a one-time code to that number.</p>
      <div class="ppa-fields">
        <div class="fld"><label for="code"><?= $isOwner ? 'Membership ID' : 'Dealer / agency ID' ?></label>
          <div class="ppa-in"><i class="fa-solid fa-id-card"></i><input id="code" name="code" value="<?= $v('code') ?>" placeholder="<?= $isOwner ? 'SG-1001' : 'AG-201' ?>" autocomplete="off" autocapitalize="characters" spellcheck="false" required data-upper></div></div>
        <div class="fld"><label for="phone">Registered mobile</label>
          <div class="ppa-in"><i class="fa-solid fa-mobile-screen"></i><input id="phone" name="phone" type="tel" inputmode="tel" value="<?= $v('phone') ?>" placeholder="03xx-xxxxxxx" maxlength="12" autocomplete="tel-national" required data-phone></div>
          <p class="ppa-hint" data-msg-for="phone"></p></div>
      </div>
      <div class="ppa-demo"><i class="fa-solid fa-flask"></i><span><b>Demo:</b> customer <code>SG-1001</code> · <code>0300-1112233</code> — agency <code>AG-201</code> · <code>0311-1000201</code></span></div>
      <p class="ppw-lock"><i class="fa-solid fa-lock"></i>Your property records stay private until the code is confirmed.</p>
      <div class="ppa-actions"><a class="btn btn-ghost ppa-sec-btn" href="post-property.php?back=1" data-back>Back</a><button class="btn btn-solid ppa-primary" type="submit"><i class="fa-solid fa-paper-plane"></i> Send code</button></div>
    </form>

    <?php elseif ($step === 'otp'): ?>
    <form method="post" class="panel ppa-screen" id="otpForm" novalidate>
      <?= csrf_field() ?><input type="hidden" name="do" value="otp"><?= $hp() ?>
      <div class="ppa-otp-ic"><i class="fa-solid fa-comment-sms"></i></div>
      <h3 class="ppa-h center">Enter the 6-digit code</h3>
      <p class="ppa-sub center">Sent to <b><?= e($pp['masked'] ?? '') ?></b><?= get_str('sent') === '1' ? ' · new code sent' : '' ?>. Expires in 10 minutes.</p>
      <input type="hidden" name="otp" id="otpVal">
      <div class="ppa-otp" id="otpBoxes" role="group" aria-label="Verification code">
        <?php for ($i = 0; $i < 6; $i++): ?><input type="text" inputmode="numeric" pattern="[0-9]*" maxlength="<?= $i === 0 ? 6 : 1 ?>" aria-label="Digit <?= $i + 1 ?>"<?= $i === 0 ? ' autocomplete="one-time-code" autofocus' : ' autocomplete="off"' ?>><?php endfor; ?>
      </div>
      <div class="ppa-demo center"><i class="fa-solid fa-flask"></i><span><b>Demo mode</b> — SMS not connected yet. Your code is <code><?= e($pp['demo_otp'] ?? '') ?></code></span></div>
      <div class="ppa-resend"><span>Didn’t get it?</span>
        <button class="linkbtn" type="submit" form="resendForm" id="resendBtn" data-wait="<?= (int)$otpWait ?>"<?= $otpWait ? ' disabled' : '' ?>>Resend code<span class="t"></span></button>
        <span class="dot">·</span><a href="post-property.php?back=1" data-back>Change number</a></div>
      <div class="ppa-actions"><a class="btn btn-ghost ppa-sec-btn" href="post-property.php?back=1" data-back>Back</a><button class="btn btn-solid ppa-primary" type="submit" id="otpGo"><i class="fa-solid fa-unlock"></i> Verify</button></div>
    </form>
    <form method="post" id="resendForm" hidden><?= csrf_field() ?><input type="hidden" name="do" value="resend"></form>

    <?php elseif ($step === 'select' && !$selProject): ?>
    <form method="post" class="panel ppa-screen" novalidate>
      <?= csrf_field() ?><input type="hidden" name="do" value="project"><?= $hp() ?>
      <h3 class="ppa-h"><span class="gold">3.</span> Choose a project</h3>
      <p class="ppa-sub" data-short="Pick the project your property is in.">Pick the Shalimar Group project your property is in — we’ll show its categories, subcategories and your registered properties.</p>
      <div class="ppa-projs">
        <?php $firstP = true; foreach ($projects as $pk => $pr): $cnt = $projCounts[$pk] ?? 0;
          $projCats = array_values(array_unique(array_filter(array_map(fn($h) => $h['sector'] ?? '', array_filter($allHold, fn($h) => ($h['project'] ?? '') === $pk)))));
          if (!$projCats) $projCats = array_keys($pr['sectors'] ?? []); ?>
        <label class="ppa-proj<?= $cnt ? '' : ' off' ?>"><input type="radio" name="project" value="<?= e($pk) ?>"<?= $cnt && $firstP ? ' checked' : '' ?><?= $cnt ? '' : ' disabled' ?>>
          <span class="lg"><?= project_logo_html($pr, 'pl') ?></span>
          <span class="tx"><b><?= e($pr['name']) ?></b><small><?= e($pr['city'] ?? '') ?><?php if ($projCats): ?> · <?= e(implode(' · ', array_map(fn($c) => $pr['tree'][$c]['label'] ?? $c, array_slice($projCats, 0, 3)))) ?><?= count($projCats) > 3 ? '…' : '' ?><?php endif; ?></small></span>
          <span class="ct"><?= $cnt ? $cnt . ' ' . ($cnt === 1 ? 'property' : 'properties') : 'None' ?></span><span class="tick"><i class="fa-solid fa-check"></i></span></label>
        <?php if ($cnt) $firstP = false; endforeach; ?>
      </div>
      <?php if (!$allHold): ?><div class="alert alert-info" style="margin-top:12px"><i class="fa-solid fa-circle-info"></i><div>No registered properties were found for your ID. Please contact our office.</div></div><?php endif; ?>
      <div class="ppa-actions"><a class="btn btn-ghost ppa-sec-btn" href="post-property.php?back=1" data-back>Back</a><button class="btn btn-solid ppa-primary" type="submit"<?= $allHold ? '' : ' disabled' ?>>Continue <i class="fa-solid fa-arrow-right"></i></button></div>
    </form>

    <?php elseif ($step === 'select'): $spr = $projects[$selProject] ?? ['name' => project_name($selProject)];
      $secDefs = $spr['sectors'] ?? []; $tree = $spr['tree'] ?? [];
      $holdCats = array_values(array_unique(array_filter(array_map(fn($x) => $x['sector'] ?? '', $holdings))));
      $holdSubs = array_values(array_unique(array_filter(array_map(fn($x) => $x['block'] ?? '', $holdings))));
      $catList = $holdCats ?: array_keys($secDefs);
      $subByCat = [];
      foreach ($holdings as $h) {
          $sc = $h['sector'] ?? ''; $bk = $h['block'] ?? '';
          if ($sc === '' || $bk === '') continue;
          $subByCat[$sc][$bk] = true;
      }
      if (!$subByCat) foreach ($secDefs as $sc => $bls) foreach ($bls as $bk) $subByCat[$sc][$bk] = true;
      // full project > category > sub-category tree; options without your holdings are greyed out
      $catCnt = []; $subCnt = [];
      foreach ($holdings as $h) { $sc = $h['sector'] ?? ''; $bk = $h['block'] ?? ''; if ($sc === '') continue; $catCnt[$sc] = ($catCnt[$sc] ?? 0) + 1; if ($bk !== '') $subCnt[$sc][$bk] = ($subCnt[$sc][$bk] ?? 0) + 1; }
      foreach ($catCnt as $sc => $n) if (!isset($tree[$sc])) $tree[$sc] = ['label' => $sc, 'subs' => []];
      foreach ($subCnt as $sc => $bs) foreach ($bs as $bk => $n) if (!isset($tree[$sc]['subs'][$bk])) $tree[$sc]['subs'][$bk] = ['label' => $bk];
      if ($tree) $catList = array_keys($tree);
      $types = array_values(array_unique(array_map(fn($x) => $x['category'], $holdings)));
      $sizes = array_values(array_unique(array_map(fn($x) => size_text($x['size'], $x['unit']), $holdings)));
    ?>
    <form method="post" class="panel ppa-screen" novalidate>
      <?= csrf_field() ?><input type="hidden" name="do" value="select"><input type="hidden" name="fcat" id="fCat" value=""><input type="hidden" name="fsub" id="fSub" value=""><?= $hp() ?>
      <h3 class="ppa-h"><span class="gold">3.</span> Which property?</h3>
      <a class="ppa-chosen ppa-chosen-proj" href="post-property.php?back=1" data-back><span class="lg"><?= project_logo_html($spr, 'pl') ?></span><span><b><?= e($spr['name']) ?></b><small><?= count($holdings) ?> registered <?= count($holdings) === 1 ? 'property' : 'properties' ?></small></span><em>Change</em></a>
      <div class="ppa-search" id="propSearch">
        <div class="ppa-sbox"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
          <input type="search" id="propQ" placeholder="Search plot no., category, subcategory or size" autocomplete="off" enterkeyhint="search" aria-label="Search your properties" aria-controls="holdRail">
          <button type="button" class="ppa-sclear" id="propClear" aria-label="Clear search" hidden><i class="fa-solid fa-xmark"></i></button></div>
        <?php // one row of combined "Category · Sub-category" chips — only where the user has properties
        $gl = function (array $h) use ($tree): string {
            $sc = $h['sector'] ?? ''; $bk = $h['block'] ?? ''; if ($sc === '') return '';
            $cl = preg_replace('/^Smart\s+/', '', (string)($tree[$sc]['label'] ?? $sc));
            $sl = ($bk !== '' && count($tree[$sc]['subs'] ?? []) > 1) ? (string)($tree[$sc]['subs'][$bk]['label'] ?? $bk) : '';
            return $sl !== '' ? $cl . ' · ' . $sl : $cl;
        };
        $grp = []; foreach ($holdings as $h) { $k = ($h['sector'] ?? '') . '|' . ($h['sector'] ?? '' ? ($h['block'] ?? '') : ''); $grp[$k] = ['l' => ($h['sector'] ?? '') !== '' ? $gl($h) : 'Other properties', 'n' => ($grp[$k]['n'] ?? 0) + 1]; }
        $oneGrp = count($grp) === 1 ? (string)array_key_first($grp) : null; // single combo = auto-selected ?>
        <?php if ($oneGrp !== null): [$oc, $os] = explode('|', $oneGrp, 2); ?><script>document.addEventListener('DOMContentLoaded',function(){var c=document.getElementById('fCat'),s=document.getElementById('fSub');if(c)c.value=<?= json_encode($oc !== '' ? $oc : '_other') ?>;if(s)s.value=<?= json_encode($os) ?>;});</script><?php endif; ?>
        <?php // step-by-step: Category first, then its Sub-category (both required; single option = auto-selected)
        $lv = []; foreach ($holdings as $h) { $sc = (string)($h['sector'] ?? ''); $ck = $sc !== '' ? $sc : '_other'; $bk = $sc !== '' ? (string)($h['block'] ?? '') : '';
            if (!isset($lv[$ck])) $lv[$ck] = ['l' => $sc !== '' ? preg_replace('/^Smart\s+/', '', (string)($tree[$sc]['label'] ?? $sc)) : 'Other properties', 'n' => 0, 's' => []];
            $lv[$ck]['n']++; if (!isset($lv[$ck]['s'][$bk])) $lv[$ck]['s'][$bk] = ['l' => $bk !== '' ? (string)($tree[$sc]['subs'][$bk]['label'] ?? $bk) : 'All in this category', 'n' => 0]; $lv[$ck]['s'][$bk]['n']++; } ?>
        <?php if ($lv): ?>
        <div class="ppa-steps" id="catStep"<?= count($lv) === 1 ? ' data-auto-c="' . e((string)array_key_first($lv)) . '"' : '' ?>>
          <div class="ppa-lv"><span class="ppa-lvl"><b>1</b> Category</span>
            <?php if (count($lv) > 1): ?><div class="ppa-chips ppa-cats" role="group" aria-label="Category (required)"><?php foreach ($lv as $ck => $c): ?><button type="button" data-cbtn="<?= e((string)$ck) ?>"><?= e($c['l']) ?><em><?= (int)$c['n'] ?></em></button><?php endforeach; ?></div>
            <?php else: $c1 = reset($lv); ?><p class="ppa-onecat"><i class="fa-solid fa-circle-check"></i><span><?= e($c1['l']) ?></span><em><?= (int)$c1['n'] ?></em></p><?php endif; ?>
          </div>
          <?php foreach ($lv as $ck => $c): ?>
          <div class="ppa-lv ppa-subrow" data-subrow="<?= e((string)$ck) ?>"<?= count($c['s']) === 1 ? ' data-auto-b="' . e((string)array_key_first($c['s'])) . '"' : '' ?> hidden><span class="ppa-lvl"><b>2</b> Sub-category</span>
            <?php if (count($c['s']) > 1): ?><div class="ppa-chips ppa-cats" role="group" aria-label="Sub-category (required)"><?php foreach ($c['s'] as $bk => $s): ?><button type="button" data-bbtn="<?= e((string)$bk) ?>"><?= e($s['l']) ?><em><?= (int)$s['n'] ?></em></button><?php endforeach; ?></div>
            <?php else: $s1 = reset($c['s']); ?><p class="ppa-onecat"><i class="fa-solid fa-circle-check"></i><span><?= e($s1['l']) ?></span><em><?= (int)$s1['n'] ?></em></p><?php endif; ?>
          </div>
          <?php endforeach; ?>
        </div>
        <?php endif; ?>
        <?php if (count($holdings) > 2 && (count($types) > 1 || count($sizes) > 1)): ?>
        <div class="ppa-chips" data-chip="extra" role="group" aria-label="Type & size">
          <button type="button" class="on" data-f="">All types</button>
          <?php if (count($types) > 1) foreach ($types as $tp): ?><button type="button" data-f="t:<?= e($tp) ?>"><?= e(category_label($tp)) ?></button><?php endforeach; ?>
          <?php if (count($sizes) > 1) foreach ($sizes as $sz): ?><button type="button" data-f="s:<?= e($sz) ?>"><?= e($sz) ?></button><?php endforeach; ?>
        </div>
        <?php endif; ?>
        <div class="ppa-scount" id="propCount" aria-live="polite"><?= count($holdings) ?> of <?= count($holdings) ?> properties</div>
      </div>
      <div class="ppa-pick" id="propPick"<?= count($grp) > 1 ? '' : ' hidden' ?>><i class="fa-solid fa-hand-pointer"></i><span>Select a category to see your properties</span></div>
      <div class="ppa-sempty" id="propEmpty" hidden><i class="fa-solid fa-magnifying-glass"></i><b>No property matches “<span></span>”</b><small>Try a plot no., category, subcategory or size.</small><button type="button" class="linkbtn" id="propReset">Clear search</button></div>
      <div class="ppa-hold" id="holdRail">
        <?php foreach ($holdings as $i => $h): $ph = photo(listing_photo_pool(['project' => $h['project'], 'category' => $h['category'], 'id' => $i])[0]); ?>
        <label class="ppa-prop" data-t="<?= e($h['category']) ?>" data-s="<?= e(size_text($h['size'], $h['unit'])) ?>" data-c="<?= e($h['sector'] ?? '') ?>" data-b="<?= e($h['block'] ?? '') ?>" data-q="<?= e(implode(' ', [$h['plot_no'] ?? '', $h['sector'] ?? '', $h['block'] ?? '', size_text($h['size'], $h['unit']), (string)$h['size'], category_label($h['category']), $h['category'], !empty($h['beds']) ? $h['beds'] . ' bed' : '', cat_label($selProject, $h['sector'] ?? ''), sub_label($selProject, $h['sector'] ?? '', $h['block'] ?? '')])) ?>"><input type="radio" name="holding" value="<?= e($h['hid']) ?>"<?= $i === 0 && $oneGrp !== null ? ' checked' : '' ?>>
          <span class="ph" style="background-image:url('<?= e($ph) ?>')"><span class="tag"><?= e(($h['sector'] ?? '') !== '' ? $gl($h) : category_label($h['category'])) ?></span><span class="pin">Selected</span><span class="tick"><i class="fa-solid fa-check"></i></span></span>
          <span class="bd"><b><?= e(size_text($h['size'], $h['unit']) . ' ' . category_label($h['category'])) ?></b>
          <small><i class="fa-solid fa-location-dot"></i> <?= e(trim(($h['plot_no'] ?? '') . ' · ' . implode(', ', array_filter([cat_label($selProject, $h['sector'] ?? ''), sub_label($selProject, $h['sector'] ?? '', $h['block'] ?? '')])), ' ·')) ?></small>
          <?php if (!empty($h['beds'])): ?><small><i class="fa-solid fa-bed"></i> <?= (int)$h['beds'] ?> bed · <?= (int)$h['baths'] ?> bath</small><?php endif; ?></span></label>
        <?php endforeach; ?>
      </div>
      <?php if (count($holdings) > 1): ?><div class="ppa-dots" id="holdDots" aria-hidden="true"><?php for ($i = 0; $i < count($holdings); $i++): ?><i class="<?= $i ? '' : 'on' ?>"></i><?php endfor; ?></div><?php endif; ?>
      <?php if ($holdings && !empty($holdings[0]['demo'])): ?><p class="ppw-lock"><i class="fa-solid fa-flask"></i>Demo records — will come from Shalimar Group’s membership database.</p><?php endif; ?>
      <div class="ppa-actions"><a class="btn btn-ghost ppa-sec-btn" href="post-property.php?back=1" data-back>Back</a><button class="btn btn-solid ppa-primary" type="submit">Continue <i class="fa-solid fa-arrow-right"></i></button></div>
    </form>

    <?php elseif ($step === 'details'): $h = $pp['holding']; $isDev = ($party['role'] ?? '') === 'developer'; $pDef = $old['purpose'] ?? (get_str('purpose') === 'rent' ? 'rent' : 'resale'); ?>
    <form method="post" enctype="multipart/form-data" class="panel ppa-screen" id="detForm" novalidate>
      <?= csrf_field() ?><input type="hidden" name="do" value="details"><?= $hp() ?>
      <h3 class="ppa-h"><span class="gold">4.</span> Demand &amp; photos</h3>
      <a class="ppa-chosen" href="post-property.php?back=1" data-back><i class="fa-solid fa-location-dot"></i><span><b><?= e(size_text($h['size'], $h['unit']) . ' ' . category_label($h['category'])) ?></b><small><?= e(project_name($h['project'])) ?> · <?= e(implode(', ', array_filter([cat_label($h['project'] ?? null, $h['sector'] ?? ''), sub_label($h['project'] ?? null, $h['sector'] ?? '', $h['block'] ?? ''), $h['plot_no'] ?? '']))) ?></small></span><em>Change</em></a>
      <label class="ppa-lbl">I want to</label>
      <div class="ppa-seg" role="radiogroup">
        <label><input type="radio" name="purpose" value="resale"<?= $pDef === 'resale' ? ' checked' : '' ?>><span><i class="fa-solid fa-tag"></i> Sell</span></label>
        <label><input type="radio" name="purpose" value="rent"<?= $pDef === 'rent' ? ' checked' : '' ?>><span><i class="fa-solid fa-key"></i> Rent out</span></label>
        <?php if ($isDev): ?><label><input type="radio" name="purpose" value="project"<?= $pDef === 'project' ? ' checked' : '' ?>><span><i class="fa-solid fa-city"></i> Project</span></label><?php endif; ?>
      </div>
      <label class="ppa-lbl" for="price" id="priceLbl">Your demand — asking price</label>
      <div class="ppa-money"><span>PKR</span><input id="price" name="price" inputmode="numeric" value="<?= $v('price') ?>" placeholder="0" autocomplete="off" required data-money></div>
      <p class="ppa-words" id="priceHint" aria-live="polite">&nbsp;</p>
      <div class="ppa-charges">
        <div class="fld"><label for="service">Service charges</label>
          <div class="ppa-mini"><span>PKR</span><input id="service" name="service" inputmode="numeric" value="<?= $v('service') ?>" autocomplete="off" required data-money-plain></div></div>
        <div class="fld"><label for="docs">Documentation <small>optional</small></label>
          <div class="ppa-mini"><span>PKR</span><input id="docs" name="docs" inputmode="numeric" value="<?= $v('docs') ?>" placeholder="0" autocomplete="off" data-money-plain></div></div>
      </div>
      <p class="ppa-hint" id="svcHint">Service charges default: 1% of price — you can change it.</p>
      <div class="ppa-total" id="grandTotal" aria-live="polite"><span><b id="gtLbl">Grand total</b><small id="gtWords">&nbsp;</small></span><strong id="gtVal">PKR 0</strong></div>
      <label class="ppa-lbl">Photos <small>optional · up to <?= UPLOAD_MAX_FILES ?> · max <?= UPLOAD_MAX_BYTES / 1048576 ?> MB each</small></label>
      <div class="ppa-photos" data-max="<?= UPLOAD_MAX_FILES ?>" data-maxmb="<?= UPLOAD_MAX_BYTES / 1048576 ?>">
        <label class="ppa-add"><input type="file" name="photos[]" accept="image/jpeg,image/png,image/webp" multiple class="sr-only"><i class="fa-solid fa-plus"></i><span>Add photo</span></label>
      </div>
      <p class="ppa-hint"><i class="fa-solid fa-images"></i> Our team checks photos for quality; the best one becomes the thumbnail.</p>
      <details class="ppa-note"<?= ($old['description'] ?? '') !== '' ? ' open' : '' ?>><summary><i class="fa-solid fa-plus"></i> Add a note <small>optional</small></summary>
      <textarea id="description" name="description" maxlength="1200" rows="2" placeholder="Possession, corner / park facing, furnished, available from…"><?= $v('description') ?></textarea></details>
      <div class="ppa-actions"><a class="btn btn-ghost ppa-sec-btn" href="post-property.php?back=1" data-back>Back</a><button class="btn btn-solid ppa-primary" type="submit"><i class="fa-solid fa-paper-plane"></i> Post property</button></div>
    </form>

    <?php endif; ?>
  <?php endif; ?>
  </div>
</section>
</main>

<?php require __DIR__ . '/includes/footer.php'; ?>
<script src="assets/js/post-app.js?v=14"></script>
<script>
(function () {
  const proj = document.getElementById("project"), unitLbl = document.getElementById("unitLbl"), loc = document.getElementById("locField");
  if (proj) { const sync = () => { const o = proj.selectedOptions[0]; unitLbl.textContent = o && o.dataset.unit === "sqft" ? "(sq ft)" : "(marla)"; loc.style.display = proj.value ? "none" : ""; }; proj.addEventListener("change", sync); sync(); }
})();
</script>
</body>
</html>
