# Customer OTP testing preview

Updated locally on 7 November 2026.

The requesting customer's browser can display its generated OTP above the input fields when temporary testing preview is enabled. This now supports localhost, LAN and live hosts.

## Setting

Set this in the portal's environment file:

    customerPortal.showOtpPreview = true

Enabled in the current local environment. Add the same setting to the live portal's own environment file when uploading these changes. No live deployment was performed.

To hide every temporary preview before actual customer use:

    customerPortal.showOtpPreview = false

The earlier loopback-only setting remains supported for compatibility. It is set to false locally:

    customerPortal.showLocalOtp = false

Do not copy local database credentials or the entire local environment file to live just to change this setting.

## Screens covered

- Sign-in, signup and ERP identity-link verification share the same OTP input screen.
- New resale, Edit and Republish share the current-booking owner OTP panel.
- Resends replace the displayed code with the new challenge code.
- Expired codes are hidden; verification, invalidation and logout remove the associated session preview.

The label is **Testing OTP**. This intentionally exposes the verification code in the requesting browser while the test setting is enabled.

Codes remain bound to the existing session and exact challenge. Another session cannot retrieve them, and invalid/decoy identity requests do not acquire an actual test preview. Code expiry, attempts, ownership checks, final publication checks and SMS delivery behavior remain enforced. OTPs are not added to local storage, listing records or logs.

## Files

Application:

- app/Config/CustomerPortal.php
- app/Services/LocalOtpPreview.php
- app/Views/customer/auth/verify_otp.php
- public/assets/customer/js/customer-live.js
- public/assets/customer/js/resale-live.js
- .env (only the two preview settings)

QA:

- .qa/customer_test_env.php
- .qa/verify_local_otp.py
- .qa/local_otp_guard_checks.php

No database migration or ERP API upload is needed.

## Verification

The guard checks cover explicit live/LAN enable, disabled preview and compatibility with the old local-only behavior. The HTTP tests use disposable portal schemas and fake ERP/SMS dependencies to check generated login OTP, placement above inputs, session isolation, remote-host preview, resend and property OTP verification. No actual SMS is sent by these tests.

Results: **10 HTTP checks passed in all-host mode**, **10 in legacy local mode**, plus **15 guard cases** and PHP/JavaScript syntax checks.

Logs: .qa/all-host-otp-preview.log and .qa/legacy-local-otp-preview.log.
