<?php
declare(strict_types=1);

// Pure GLB policy checks; no DB connection, request, or external API is used.
if (!function_exists('env')) { function env($key, $default = null) { return $default; } }
require dirname(__DIR__, 2) . '/vendor/autoload.php';

$settings = (new ReflectionClass(Config\ProjectMapLab::class))->newInstanceWithoutConstructor();
$policy = new App\Services\ProjectMapGlbPolicy($settings);
$fixture = dirname(__DIR__) . '/fixtures/project-map-lab/demo-viewer.glb';
$checks = 0;
$pass = static function (bool $condition, string $label) use (&$checks): void {
    if (!$condition) throw new RuntimeException('FAIL: ' . $label);
    $checks++;
    echo "PASS: {$label}\n";
};
$makeGlb = static function (array $json, string $binary = ''): string {
    $jsonBytes = json_encode($json, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    $jsonBytes .= str_repeat(' ', (4 - (strlen($jsonBytes) % 4)) % 4);
    $binary .= str_repeat("\0", (4 - (strlen($binary) % 4)) % 4);
    $chunks = pack('V2', strlen($jsonBytes), 0x4E4F534A) . $jsonBytes;
    if ($binary !== '') $chunks .= pack('V2', strlen($binary), 0x004E4942) . $binary;
    return 'glTF' . pack('V2', 2, 12 + strlen($chunks)) . $chunks;
};
$inspectBytes = static function (string $bytes) use ($policy): array {
    $path = tempnam(sys_get_temp_dir(), 'pml_glb_test_');
    if ($path === false) throw new RuntimeException('Unable to create a temporary GLB test file.');
    try { file_put_contents($path, $bytes); return $policy->inspectFile($path, strlen($bytes)); }
    finally { if (is_file($path)) unlink($path); }
};
$rejects = static function (string $bytes, string $label) use ($inspectBytes, $pass): void {
    try { $inspectBytes($bytes); }
    catch (InvalidArgumentException) { $pass(true, $label); return; }
    $pass(false, $label);
};

$stats = $policy->inspectFile($fixture, filesize($fixture));
$pass($stats['nodes'] === 4 && $stats['meshes'] === 1, 'synthetic two-floor self-contained GLB passes policy');
$json = ['asset' => ['version' => '2.0'], 'buffers' => [['uri' => 'https://example.invalid/mesh.bin', 'byteLength' => 0]]];
$rejects($makeGlb($json), 'external buffer URI is rejected');
$json = ['asset' => ['version' => '2.0'], 'images' => [['uri' => 'https://example.invalid/texture.png']]];
$rejects($makeGlb($json), 'external image URI is rejected');
$json = ['asset' => ['version' => '2.0'], 'extensionsRequired' => ['EXT_unknown_remote_resource']];
$rejects($makeGlb($json), 'unsupported required glTF extension is rejected');
$json = ['asset' => ['version' => '2.0'], 'buffers' => [['byteLength' => 4]], 'bufferViews' => [['buffer' => 0, 'byteLength' => 8]]];
$rejects($makeGlb($json, "1234"), 'out-of-range buffer view is rejected');
$settings->glbMaxNodes = 1;
$boundedPolicy = new App\Services\ProjectMapGlbPolicy($settings);
try { $boundedPolicy->inspectFile($fixture, filesize($fixture)); $pass(false, 'configured scene-node budget is enforced'); }
catch (InvalidArgumentException) { $pass(true, 'configured scene-node budget is enforced'); }
echo "{$checks} GLB policy checks passed.\n";
