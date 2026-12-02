<?php
$isDealer = $loginPortal === 'dealer';
$fieldPrefix = $isDealer ? 'dealer' : 'agency';
?>
<style>
.portal-login-tabs {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 4px;
    margin-bottom: 16px;
    padding: 5px;
    border: 1px solid #e6eee8;
    border-radius: 12px;
    background: #eff4ef;
}
.portal-login-tabs a {
    display: flex;
    align-items: center;
    justify-content: center;
    min-height: 48px;
    padding: 8px;
    border-radius: 8px;
    color: #496858;
    font-weight: 600;
    text-align: center;
    text-decoration: none;
}
.portal-login-tabs a:hover {
    color: #186449;
    background: #f7faf7;
}
.portal-login-tabs a[aria-current="page"] {
    color: #186449;
    background: #fff;
}
.portal-login-tabs a:focus-visible {
    outline: 2px solid #186449;
    outline-offset: -2px;
}
.portal-otp-link {
    padding: 2px 0;
    border: 0;
    background: transparent;
    color: #186449;
    font-weight: 600;
    text-decoration: underline;
    text-underline-offset: 3px;
}
.portal-otp-link:hover { color: #104633; }
.portal-otp-link:focus-visible { outline: 2px solid #186449; outline-offset: 3px; }
.portal-login-submit.btn-primary {
    --bs-btn-color: #fff;
    --bs-btn-bg: #186449;
    --bs-btn-border-color: #186449;
    --bs-btn-hover-bg: #14533d;
    --bs-btn-hover-border-color: #14533d;
    --bs-btn-active-bg: #104633;
    --bs-btn-active-border-color: #104633;
    --bs-btn-focus-shadow-rgb: 24, 100, 73;
}
</style>
<main id="agency-main" class="agency-auth-wrap">
    <nav class="portal-login-tabs" aria-label="Portal login">
        <?php foreach (['agency' => 'Agency Login', 'dealer' => 'Dealer Login'] as $portal => $label): ?>
            <a href="<?= site_url($portal . '/login') ?>" <?= $loginPortal === $portal ? 'aria-current="page"' : '' ?>>
                <?= $label ?>
            </a>
        <?php endforeach ?>
    </nav>
    <section class="agency-auth-panel">
        <img class="agency-login-logo" src="<?= base_url('assets/customer/images/sp-logo.svg') ?>" alt="Shalimar Properties">
        <span class="agency-kicker"><?= $isDealer ? 'DEALER PORTAL' : 'AUTHORIZED AGENCY PORTAL' ?></span>
        <h1>Sign in</h1>
        <p><?= $isDealer ? 'View the active resale listings assigned to you.' : 'View the active resale listings assigned to your agency.' ?></p>

        <?php if ($error): ?>
            <div class="alert alert-danger" role="alert"><?= esc($error) ?></div>
        <?php endif ?>

        <?php if (!empty($otpNotice)): ?>
            <div class="alert alert-success" role="status"><?= esc($otpNotice) ?></div>
        <?php endif ?>

        <?php if (!empty($otpPending)): ?>
            <form class="mb-4" method="post" action="<?= site_url($loginPortal . '/login') ?>">
                <?= csrf_field() ?>
                <label class="form-label" for="<?= $fieldPrefix ?>Otp">WhatsApp verification code</label>
                <input class="form-control form-control-lg mb-3" id="<?= $fieldPrefix ?>Otp" name="otp"
                       inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" required autofocus>
                <button class="portal-login-submit btn btn-primary btn-lg w-100" type="submit"
                        name="login_action" value="verify_otp">Verify code and sign in</button>
            </form>
        <?php endif ?>

        <form method="post" action="<?= site_url($loginPortal . '/login') ?>">
            <?= csrf_field() ?>
            <div class="mb-3">
                <label class="form-label" for="<?= $fieldPrefix ?>Username">Phone number or username</label>
                <input class="form-control form-control-lg" id="<?= $fieldPrefix ?>Username" name="username"
                       maxlength="100" autocomplete="username" required <?= empty($otpPending) ? 'autofocus' : '' ?>>
            </div>
            <div class="mb-3">
                <label class="form-label" for="<?= $fieldPrefix ?>Password">Password</label>
                <input class="form-control form-control-lg" id="<?= $fieldPrefix ?>Password" name="password" type="password"
                       maxlength="4096" autocomplete="current-password" required>
            </div>
            <button class="portal-login-submit btn btn-primary btn-lg w-100" type="submit">Sign in with password</button>
            <div class="text-center mt-3">
                <button class="portal-otp-link" type="submit" name="login_action"
                        value="send_otp" formnovalidate><?= !empty($otpPending) ? 'Send a new WhatsApp code' : 'Send WhatsApp code' ?></button>
            </div>
        </form>
        <p class="agency-login-help"><?= $isDealer ? 'For login creation or an expired password, contact your agency.' : 'Portal credentials are provided by Shalimar Properties administration.' ?></p>
    </section>
</main>
