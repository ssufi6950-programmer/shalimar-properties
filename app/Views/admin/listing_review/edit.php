<?= $this->extend('admin/layouts/main') ?>
<?= $this->section('content') ?>
<?php
$id = (int) $record['id'];
$reference = \App\Services\ListingReference::display($record);
$isRent = $record['listing_purpose'] === 'rent';
$rental = $payload['rental'] ?? [];
$videoId = $payload['youtube_video_id'] ?? '';
$reviewUrl = site_url('admin/listings/' . $id . '/review');
?>
<div class="page-heading">
  <div><h1>Edit Listing</h1><p><?= esc($reference) ?> · <?= esc($payload['plot_no'] ?? '') ?></p></div>
  <a class="btn btn-outline-secondary" href="<?= esc(site_url('admin/listings'), 'attr') ?>">Back to Listings</a>
</div>
<?php if ($error = session()->getFlashdata('listing_edit_error')): ?>
  <p class="alert alert-danger" role="alert"><?= esc($error) ?></p>
<?php endif ?>
<?php if ($notice = session()->getFlashdata('listing_edit_notice')): ?>
  <p class="alert alert-success" role="status"><?= esc($notice) ?></p>
<?php endif ?>
<section class="card p-3">
  <form method="post" action="<?= esc(site_url('admin/listings/' . $id . '/edit'), 'attr') ?>">
    <?= csrf_field() ?>
    <input type="hidden" name="version" value="<?= (int) $record['record_version'] ?>">
    <input type="hidden" name="fingerprint" value="<?= esc($fingerprint, 'attr') ?>">
    <div class="row g-3">
      <div class="col-md-6">
        <label for="editPrice" class="form-label"><?= $isRent ? 'Monthly rent' : 'Asking price' ?> (PKR)</label>
        <input id="editPrice" name="asking_price" class="form-control" inputmode="numeric" pattern="[1-9][0-9]{0,11}" required value="<?= esc((string) $record['asking_price'], 'attr') ?>">
      </div>
      <?php if ($isRent): ?>
        <?php foreach (['security_deposit' => 'Security deposit (PKR)', 'advance_rent' => 'Advance rent (PKR)', 'lease_duration_months' => 'Lease duration (months)'] as $key => $label): ?>
          <div class="col-md-6">
            <label for="<?= $key ?>" class="form-label"><?= $label ?></label>
            <input id="<?= $key ?>" name="rental[<?= $key ?>]" class="form-control" inputmode="numeric" value="<?= esc((string) ($rental[$key] ?? ''), 'attr') ?>">
          </div>
        <?php endforeach ?>
        <div class="col-md-6">
          <label for="editFurnishing" class="form-label">Furnishing</label>
          <select id="editFurnishing" name="rental[furnishing]" class="form-select">
            <option value="">Not specified</option>
            <?php foreach (['unfurnished' => 'Unfurnished', 'furnished' => 'Furnished', 'partially_furnished' => 'Partially furnished'] as $key => $label): ?>
              <option value="<?= $key ?>" <?= ($rental['furnishing'] ?? null) === $key ? 'selected' : '' ?>><?= $label ?></option>
            <?php endforeach ?>
          </select>
        </div>
      <?php endif ?>
      <div class="col-12">
        <label for="editDescription" class="form-label">Description</label>
        <textarea id="editDescription" name="description" class="form-control" maxlength="500" rows="5" <?= $isRent ? 'required' : '' ?>><?= esc($payload['description'] ?? '') ?></textarea>
      </div>
      <div class="col-12">
        <label for="editVideo" class="form-label">YouTube video link</label>
        <input type="url" id="editVideo" name="youtube_url" class="form-control" maxlength="1000" value="<?= esc(\App\Services\ListingVideo::valid($videoId) ? 'https://www.youtube.com/watch?v=' . $videoId : '', 'attr') ?>">
      </div>
      <div class="col-12">
        <label><input type="checkbox" name="negotiable" value="1" <?= !empty($payload['negotiable']) ? 'checked' : '' ?>> Negotiable</label>
      </div>
      <div class="col-12 d-flex gap-2">
        <button type="submit" class="btn btn-primary">Save changes</button>
        <a class="btn btn-outline-secondary" href="<?= esc($reviewUrl . '#listing-photos', 'attr') ?>">Manage photos</a>
      </div>
    </div>
  </form>
</section>
<?= $this->endSection() ?>
