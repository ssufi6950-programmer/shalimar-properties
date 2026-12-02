# Agency Performance daily sales trend deployment

This package contains the portal client/view and both ERP API controllers. Daily sales remain unavailable until the controller files are uploaded AND the opt-in configuration is enabled on both ERP APIs.

## Upload these files to their matching live paths

| Package file | Live destination |
| --- | --- |
| `portal/app/Services/ErpAgencyPerformanceApi.php` | `/home/propertys_user11/www/app/Services/ErpAgencyPerformanceApi.php` |
| `portal/app/Services/AgencyPerformanceAnalytics.php` | `/home/propertys_user11/www/app/Services/AgencyPerformanceAnalytics.php` |
| `portal/html/agency-performance.php` | `/home/propertys_user11/www/html/agency-performance.php` |
| `sgc-api/src/AgencyPerformanceController.php` | `/home/sgc/www/html/smp-api/src/AgencyPerformanceController.php` |
| `zalmi-api/src/AgencyPerformanceController.php` | `/home/zalmipk_user/www/html/smp-api/src/AgencyPerformanceController.php` |

Back up each existing file before replacing it. Keep the existing API routes and authentication configuration in place.

## Enable the daily aggregate on both ERP API servers

In each server's **existing private** `catalog.local.php` return array, add this entry (with a comma after the preceding entry):

```php
'SMP_API_AGENCY_PERFORMANCE_DAILY_ENABLED' => 'true',
```

Private config paths:

- SGC: `/home/sgc/www/html/smp-api/src/catalog.local.php`
- Zalmi: `/home/zalmipk_user/www/html/smp-api/src/catalog.local.php`

Alternatively, set the server environment variable with this exact name and value `true`. Do not upload a local `catalog.local.php`, replace the private config file, or change its existing credentials. The setting is opt-in and must be enabled on both sources for the combined daily report.

## Why the chart still says unavailable

The portal requests `include_daily=1`, but each ERP controller returns `daily_sales: null` and `daily_sales_enabled: false` unless the config flag above is exactly the string `'true'` and that API controller supports the daily aggregate. The dashboard intentionally displays the unavailable message instead of inventing daily values.

After upload/configuration, reload the report and inspect each source API response through the portal's normal integration. Expected fields are `daily_sales_enabled: true` and a `daily_sales` array. Do not share API tokens or private config contents when troubleshooting.

## Scope

No credentials, database changes, ERP business-data changes, or live deployment are included in this package.
