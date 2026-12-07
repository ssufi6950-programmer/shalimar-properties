# Agency WhatsApp OTP sign-in: optional password setup

This package was uploaded to the live Shalimar Properties CI4 app on 7 December 2026.

## Files and exact paths

| Local source | Live destination |
| --- | --- |
| `D:\xampp\htdocs\shalimar-properties\deploy\agency-otp-optional-password\app\Controllers\Agency\Auth.php` | `/home/propertys_user11/www/app/Controllers/Agency/Auth.php` |
| `D:\xampp\htdocs\shalimar-properties\deploy\agency-otp-optional-password\app\Filters\AgencyPortalAccess.php` | `/home/propertys_user11/www/app/Filters/AgencyPortalAccess.php` |
| `D:\xampp\htdocs\shalimar-properties\deploy\agency-otp-optional-password\app\Services\AgencyDealerAssignments.php` | `/home/propertys_user11/www/app/Services/AgencyDealerAssignments.php` |
| `D:\xampp\htdocs\shalimar-properties\deploy\agency-otp-optional-password\app\Services\AgencyPortalSession.php` | `/home/propertys_user11/www/app/Services/AgencyPortalSession.php` |
| `D:\xampp\htdocs\shalimar-properties\deploy\agency-otp-optional-password\app\Views\agency\auth\change_password.php` | `/home/propertys_user11/www/app/Views/agency/auth/change_password.php` |

The corresponding current local source files are under `D:\xampp\htdocs\shalimar-properties\app\...`.

## Behavior

A successful WhatsApp-code sign-in now opens the agency dashboard directly, including when an old temporary password has expired or the account is marked to set a password. Password setup remains optional for OTP-authenticated agencies; password-based sign-in still follows its existing password-change requirement. OTP-authenticated agency sessions can use their existing authorized dealer-assignment actions.

This change does **not** change the OTP recipient number, WhatsApp template, token, send limits, or message-delivery behavior. A delivery failure or code not arriving needs its separate send log/configuration diagnosis.

## Backup

Before replacement, original live files were saved at:

- Remote backup: `/home/propertys_user11/backups/agency-otp-optional-password-20261207-175743-2356/`
- Local backup: `D:\xampp\htdocs\shalimar-properties\deploy\agency-otp-optional-password\backup\live-original\`

The local backup mirrors each original live file under its `app\...` path.

## Deployment / rollback

The files are already uploaded. Each live file was downloaded after upload and its SHA-256 matched the local source. Remote `php -l` passed for all five files.

If you need to repeat the deployment through SFTP, back up the existing destination files first, then upload each package file to its matching destination above using replace/overwrite. To roll back, restore the matching original from the backup directory. No SQL, `.env`, migration, cache-clear, or ERP step is required. No real agency OTP was sent during this deployment check.
