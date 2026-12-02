<?php
// Temporary, token-protected, read-only deployment check. Delete after diagnosis.
ini_set('display_errors', '0');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
$accessToken = 'cc885a2da43a77836569311a3a8b59cb';
$expiresAt = 1794118080;
$provided = isset($_GET['key']) && is_string($_GET['key']) ? $_GET['key'] : '';
if (!hash_equals($accessToken, $provided)) {
    http_response_code(403);
    echo json_encode(['error' => 'Access key required.']);
    exit;
}
if (time() >= $expiresAt) {
    http_response_code(410);
    echo json_encode(['error' => 'This temporary check expired. Remove this file.']);
    exit;
}
set_error_handler(function ($severity, $message, $file, $line) {
    if (!(error_reporting() & $severity)) return false;
    throw new ErrorException($message, 0, $severity, $file, $line);
});
function checkFailure($error)
{
    if ($error instanceof PDOException) {
        $driverCode = isset($error->errorInfo[1]) ? (int)$error->errorInfo[1] : 0;
        $messages = [
            1698 => 'Database authentication rejected. Use the live portal database account/password; a socket-only root account cannot authenticate this PHP connection.',
            1044 => 'Database user has no permission for the configured database.',
            1045 => 'Database login rejected. Check live database username/password.',
            1049 => 'Configured database does not exist.',
            1146 => 'A required portal table is missing. Check the imported database.',
            1054 => 'A required column is missing. Schema/migrations do not match the code.',
            2002 => 'Database host/socket could not be reached.',
            2003 => 'Database server could not be reached.',
        ];
        return ['ok' => false, 'type' => 'database', 'driver_code' => $driverCode,
            'message' => isset($messages[$driverCode]) ? $messages[$driverCode] : 'Database query failed; check the PHP error log.'];
    }
    return ['ok' => false, 'type' => get_class($error), 'message' => 'Backend dependency/configuration failed. Check missing files, PHP extensions and the PHP error log.'];
}
$report = ['php_version' => PHP_VERSION, 'php_82_or_newer' => version_compare(PHP_VERSION, '8.2.0', '>=')];
$report['extensions'] = [];
foreach (['pdo_mysql', 'mysqli', 'intl', 'mbstring', 'openssl', 'curl', 'gd'] as $extension) {
    $report['extensions'][$extension] = extension_loaded($extension);
}
$root = null;
foreach ([__DIR__, dirname(__DIR__), dirname(__DIR__, 2)] as $candidate) {
    if (is_file($candidate . '/app/Config/Paths.php')) {
        $root = $candidate;
        break;
    }
}
$report['project_root_found'] = $root !== null;
if ($root === null) {
    $report['message'] = 'app/Config/Paths.php is absent from the website folder and its two parent folders. Check the full project upload.';
    echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    exit;
}
$report['files'] = [];
foreach (['.env', 'vendor/autoload.php', 'vendor/codeigniter4/framework/system/Config/DotEnv.php',
    'app/Libraries/PortalCatalogStore.php', 'app/Services/ErpVisibility.php',
    'app/Services/PublicationVerification.php', 'public/index.php',
    'html/includes/home/common.php', 'html/includes/market.php', 'html/includes/home/hero-b.php'] as $file) {
    $report['files'][$file] = is_file($root . '/' . $file);
}
$documentRoot = isset($_SERVER['DOCUMENT_ROOT']) ? realpath($_SERVER['DOCUMENT_ROOT']) : false;
$portalDirectory = realpath($root . '/public');
if ($documentRoot && $portalDirectory) {
    $normalizedRoot = rtrim(str_replace('\\', '/', $documentRoot), '/') . '/';
    $normalizedPortal = rtrim(str_replace('\\', '/', $portalDirectory), '/') . '/';
    $report['portal_served_via_bridge'] = false;
    $bridgeDirectory = realpath($root . '/html/public');
    if (strpos($normalizedPortal, $normalizedRoot) !== 0 && $bridgeDirectory && is_file($bridgeDirectory . '/index.php')) {
        $bridgePath = rtrim(str_replace('\\', '/', $bridgeDirectory), '/') . '/';
        if (strpos($bridgePath, $normalizedRoot) === 0) {
            $normalizedPortal = $bridgePath;
            $report['portal_served_via_bridge'] = true;
        }
    }
    $report['portal_public_within_web_root'] = strpos($normalizedPortal, $normalizedRoot) === 0;
    if (!$report['portal_public_within_web_root']) {
        $report['portal_routing_note'] = 'The portal public folder is outside the website document root. Its URL needs an explicit deployment mapping; /public/customer/login will otherwise return 404.';
    }
}
if (!$report['php_82_or_newer'] || !$report['files']['vendor/autoload.php']
    || !$report['files']['vendor/codeigniter4/framework/system/Config/DotEnv.php'] || !$report['extensions']['pdo_mysql']) {
    $report['database_check'] = ['ok' => false, 'message' => 'Resolve the missing runtime/dependency checks above first.'];
    echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    exit;
}
try {
    require_once $root . '/vendor/autoload.php';
    require_once $root . '/vendor/codeigniter4/framework/system/Config/DotEnv.php';
    (new CodeIgniter\Config\DotEnv($root))->load();
    $env = function ($key, $default = '') {
        if (array_key_exists($key, $_ENV)) return $_ENV[$key];
        if (array_key_exists($key, $_SERVER)) return $_SERVER[$key];
        $value = getenv($key);
        return $value === false ? $default : $value;
    };
    $report['configured_app_url'] = $env('app.baseURL');
    $report['database_values_present'] = [
        'database' => trim((string)$env('database.default.database')) !== '',
        'username' => trim((string)$env('database.default.username')) !== '',
    ];
    $report['database_account_is_root'] = strcasecmp(trim((string)$env('database.default.username')), 'root') === 0;
    $pdo = new PDO('mysql:host=' . $env('database.default.hostname', 'localhost') . ';port=' . $env('database.default.port', '3306')
        . ';dbname=' . $env('database.default.database') . ';charset=utf8mb4',
        $env('database.default.username'), $env('database.default.password'),
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 5]);
    $pdo->query('SELECT 1');
    $report['database_connection'] = ['ok' => true];
    foreach (['portal_projects', 'portal_listings', 'erp_sources', 'erp_heads', 'erp_subheads',
        'erp_project_mappings', 'resale_otp_challenges', 'admin_users', 'portal_customers',
        'authorized_agencies', 'agency_erp_links', 'agency_portal_accounts'] as $table) {
        try {
            $pdo->query('SELECT 1 FROM ' . $table . ' LIMIT 1');
            $report['tables'][$table] = ['ok' => true];
        } catch (Throwable $error) {
            $report['tables'][$table] = checkFailure($error);
        }
    }
    try {
        $catalog = new App\Libraries\PortalCatalogStore($pdo);
        $report['project_read'] = ['ok' => true, 'count' => count($catalog->read('projects'))];
        $report['listing_read'] = ['ok' => true, 'count' => count($catalog->read('listings'))];
        $report['project_visibility'] = ['ok' => true, 'count' => count($catalog->visibleProjectSlugs())];
        $report['listing_visibility'] = ['ok' => true, 'count' => count($catalog->visibleListingIds())];
    } catch (Throwable $error) {
        $report['catalog_failure'] = checkFailure($error);
    }
} catch (Throwable $error) {
    $report['database_connection'] = checkFailure($error);
}
echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
