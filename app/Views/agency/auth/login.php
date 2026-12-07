<?= $this->extend('agency/layouts/main') ?><?= $this->section('content') ?>
<main id="agency-main" class="agency-auth-wrap"><section class="agency-auth-panel">
<img class="agency-login-logo" src="<?= base_url('assets/customer/images/sp-logo.svg') ?>" alt="Shalimar Properties">
<span class="agency-kicker">AUTHORIZED AGENCY PORTAL</span><h1>Sign in</h1><p>View the active resale listings assigned to your agency.</p>
<?php if($error): ?><div class="alert alert-danger" role="alert"><?= esc($error) ?></div><?php endif ?>
<div class="agency-login-tabs" role="tablist" aria-label="Sign-in method">
<button type="button" role="tab" id="agency-tab-whatsapp" aria-controls="agency-panel-whatsapp" aria-selected="<?= ($activeLoginTab ?? 'whatsapp') === 'whatsapp' ? 'true' : 'false' ?>" class="<?= ($activeLoginTab ?? 'whatsapp') === 'whatsapp' ? 'is-active' : '' ?>" data-agency-tab="whatsapp">WhatsApp code</button>
<button type="button" role="tab" id="agency-tab-password" aria-controls="agency-panel-password" aria-selected="<?= ($activeLoginTab ?? 'whatsapp') === 'password' ? 'true' : 'false' ?>" class="<?= ($activeLoginTab ?? 'whatsapp') === 'password' ? 'is-active' : '' ?>" data-agency-tab="password">Password</button>
</div>
<section id="agency-panel-whatsapp" role="tabpanel" aria-labelledby="agency-tab-whatsapp" data-agency-panel="whatsapp" <?= ($activeLoginTab ?? 'whatsapp') !== 'whatsapp' ? 'hidden' : '' ?>>
<?php if(!empty($codeError)): ?><div class="alert alert-danger" role="alert"><?= esc($codeError) ?></div><?php endif ?>
<?php if(!empty($codeNotice)): ?><div class="alert alert-success" role="status"><?= esc($codeNotice) ?></div><?php endif ?>
<form method="post" action="<?= site_url('agency/login/request-code') ?>"><?= csrf_field() ?>
<div class="mb-3"><label class="form-label" for="agencyOtpUsername">Username or phone number</label><input class="form-control form-control-lg" id="agencyOtpUsername" name="otp_username" maxlength="100" autocomplete="username" value="<?= esc($loginUsername ?? '') ?>" required></div>
<button class="btn btn-primary btn-lg w-100" type="submit">Send WhatsApp code</button></form>
<?php if(!empty($otpChallengeActive)): ?><form class="mt-3" method="post" action="<?= site_url('agency/login/verify-code') ?>"><?= csrf_field() ?>
<div class="mb-3"><label class="form-label" for="agencyOtpCode">Six-digit verification code</label><input class="form-control form-control-lg" id="agencyOtpCode" name="otp_code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" required></div>
<button class="btn btn-primary btn-lg w-100" type="submit">Verify and sign in</button></form><?php endif ?>
</section>
<section id="agency-panel-password" role="tabpanel" aria-labelledby="agency-tab-password" data-agency-panel="password" <?= ($activeLoginTab ?? 'whatsapp') !== 'password' ? 'hidden' : '' ?>>
<form method="post" action="<?= site_url('agency/login') ?>"><?= csrf_field() ?>
<div class="mb-3"><label class="form-label" for="agencyUsername">Username or phone number</label><input class="form-control form-control-lg" id="agencyUsername" name="username" maxlength="100" autocomplete="username" value="<?= esc($loginUsername ?? '') ?>" required></div>
<div class="mb-3"><label class="form-label" for="agencyPassword">Password</label><input class="form-control form-control-lg" id="agencyPassword" name="password" type="password" maxlength="4096" autocomplete="current-password" required></div>
<button class="btn btn-primary btn-lg w-100" type="submit">Sign in with password</button></form></section>
<p class="agency-login-help">Portal credentials are provided by Shalimar Properties administration.</p></section></main>
<style>.agency-login-tabs{display:flex;gap:6px;padding:5px;margin:20px 0;background:#f1f5f2;border-radius:14px}.agency-login-tabs button{flex:1;border:0;border-radius:10px;background:transparent;color:#52675e;font-weight:650;padding:11px 8px}.agency-login-tabs button.is-active{background:#176b4e;color:#fff;box-shadow:0 3px 10px #164f3a22}.agency-login-tabs button:focus-visible{outline:2px solid #c79b4d;outline-offset:2px}</style>
<script>(()=>{const tabs=[...document.querySelectorAll('[data-agency-tab]')],panels=[...document.querySelectorAll('[data-agency-panel]')];tabs.forEach(tab=>tab.addEventListener('click',()=>{tabs.forEach(item=>{const active=item===tab;item.classList.toggle('is-active',active);item.setAttribute('aria-selected',active?'true':'false')});panels.forEach(panel=>panel.hidden=panel.dataset.agencyPanel!==tab.dataset.agencyTab)}))})();</script>
<?= $this->endSection() ?>
