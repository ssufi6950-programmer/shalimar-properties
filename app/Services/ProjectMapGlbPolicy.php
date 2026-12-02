<?php
declare(strict_types=1);

namespace App\Services;

use InvalidArgumentException;

/** Bounded, self-contained GLB 2.0 inspection shared by upload and private delivery. */
final class ProjectMapGlbPolicy
{
    private const JSON_CHUNK = 0x4E4F534A;
    private const BIN_CHUNK = 0x004E4942;
    private const ALLOWED_REQUIRED_EXTENSIONS = [
        'KHR_lights_punctual','KHR_materials_anisotropy','KHR_materials_clearcoat',
        'KHR_materials_dispersion','KHR_materials_emissive_strength','KHR_materials_ior',
        'KHR_materials_iridescence','KHR_materials_unlit','KHR_materials_volume',
        'KHR_materials_specular','KHR_materials_transmission','KHR_mesh_quantization',
        'KHR_texture_transform','EXT_mesh_gpu_instancing',
    ];

    public function __construct(private ?\Config\ProjectMapLab $settings = null)
    {
        $this->settings ??= config('ProjectMapLab');
    }

    public function inspectFile(string $path, ?int $expectedSize = null): array
    {
        $size = filesize($path);
        if (!is_int($size) || $size < 20 || $size > $this->settings->glbMaxBytes || ($expectedSize !== null && $size !== $expectedSize)) {
            throw new InvalidArgumentException('The GLB file size or stored file length is invalid.');
        }
        $handle = fopen($path, 'rb');
        if (!$handle) throw new InvalidArgumentException('The GLB file could not be opened for validation.');
        try {
            $header = fread($handle, 12);
            if (!is_string($header) || strlen($header) !== 12 || substr($header, 0, 4) !== 'glTF') throw new InvalidArgumentException('The GLB magic header is invalid.');
            $fields = unpack('Vversion/Vlength', substr($header, 4));
            if (($fields['version'] ?? 0) !== 2 || ($fields['length'] ?? 0) !== $size) throw new InvalidArgumentException('Only GLB version 2 files with an exact declared length are supported.');

            $offset = 12; $json = null; $jsonBytes = 0; $binaryOffset = 0; $binaryLength = 0; $chunkIndex = 0;
            while ($offset < $size) {
                if ($size - $offset < 8 || fseek($handle, $offset) !== 0) throw new InvalidArgumentException('The GLB contains a truncated chunk header.');
                $chunkHeader = fread($handle, 8);
                if (!is_string($chunkHeader) || strlen($chunkHeader) !== 8) throw new InvalidArgumentException('The GLB contains a truncated chunk header.');
                $chunk = unpack('Vlength/Vtype', $chunkHeader); $length = (int)($chunk['length'] ?? -1); $type = (int)($chunk['type'] ?? 0); $offset += 8;
                if ($length < 0 || $length > $size - $offset) throw new InvalidArgumentException('A GLB chunk exceeds the file boundary.');
                if ($chunkIndex === 0 && $type !== self::JSON_CHUNK) throw new InvalidArgumentException('The GLB JSON chunk must be first.');
                if ($type === self::JSON_CHUNK) {
                    if ($json !== null || $length > $this->settings->glbJsonMaxBytes) throw new InvalidArgumentException('The GLB JSON chunk is duplicated or exceeds its configured limit.');
                    $raw = fread($handle, $length);
                    if (!is_string($raw) || strlen($raw) !== $length) throw new InvalidArgumentException('The GLB JSON chunk could not be read.');
                    try { $json = json_decode(rtrim($raw, " \t\n\r\0\x0B"), true, 64, JSON_THROW_ON_ERROR); }
                    catch (\JsonException $error) { throw new InvalidArgumentException('The GLB JSON metadata is malformed.', 0, $error); }
                    if (!is_array($json) || ($json['asset']['version'] ?? null) !== '2.0') throw new InvalidArgumentException('The GLB JSON metadata is invalid or uses an unsupported glTF version.');
                    $jsonBytes = $length;
                } elseif ($type === self::BIN_CHUNK) {
                    if ($binaryLength > 0) throw new InvalidArgumentException('The GLB contains multiple binary chunks.');
                    $binaryOffset = $offset; $binaryLength = $length;
                } else throw new InvalidArgumentException('The GLB contains an unsupported chunk type.');
                $offset += $length; $chunkIndex++;
            }
            if (!is_array($json) || $offset !== $size) throw new InvalidArgumentException('The GLB chunk layout is incomplete.');
            $this->rejectExternalUris($json);
            $this->checkRequiredExtensions($json);
            $this->checkComplexity($json);
            $bufferViews = $this->checkBufferViews($json, $binaryLength);
            $textureStats = $this->checkImages($handle, $json, $bufferViews, $binaryOffset);
            $buffer = $json['buffers'][0] ?? null;
            if (count($json['buffers'] ?? []) > 1 || (is_array($buffer) && (isset($buffer['uri']) && !str_starts_with((string)$buffer['uri'], 'data:') || (int)($buffer['byteLength'] ?? 0) > $binaryLength))) {
                throw new InvalidArgumentException('Only self-contained GLB buffer data is supported.');
            }
            return ['bytes'=>$size,'json_bytes'=>$jsonBytes,'nodes'=>count($json['nodes']??[]),'meshes'=>count($json['meshes']??[]),'texture_bytes'=>$textureStats['bytes'],'texture_pixels'=>$textureStats['pixels']];
        } finally { fclose($handle); }
    }

    private function rejectExternalUris(array $value): void
    {
        foreach ($value as $key=>$child) {
            if (strtolower((string)$key)==='uri' && is_string($child) && !str_starts_with($child, 'data:')) throw new InvalidArgumentException('External model resources are not allowed. Upload a self-contained GLB.');
            if (is_array($child)) $this->rejectExternalUris($child);
        }
    }

    private function checkRequiredExtensions(array $json): void
    {
        $supported = array_fill_keys(self::ALLOWED_REQUIRED_EXTENSIONS, true);
        foreach (($json['extensionsRequired'] ?? []) as $extension) {
            if (!is_string($extension) || !isset($supported[$extension])) throw new InvalidArgumentException('The GLB requires an extension that is not enabled in this viewer.');
        }
    }

    private function checkComplexity(array $json): void
    {
        if (count($json['nodes'] ?? []) > $this->settings->glbMaxNodes || count($json['meshes'] ?? []) > $this->settings->glbMaxMeshes || count($json['accessors'] ?? []) > $this->settings->glbMaxAccessors) {
            throw new InvalidArgumentException('The GLB exceeds the configured scene complexity limits.');
        }
        $primitiveCount = 0; $vertices = 0; $scalars = 0; $positionAccessors = [];
        foreach (($json['meshes'] ?? []) as $mesh) {
            foreach (($mesh['primitives'] ?? []) as $primitive) {
                $primitiveCount++;
                if (isset($primitive['attributes']['POSITION'])) $positionAccessors[(int)$primitive['attributes']['POSITION']] = true;
            }
        }
        if ($primitiveCount > $this->settings->glbMaxMeshes * 8) throw new InvalidArgumentException('The GLB contains too many mesh primitives.');
        foreach (($json['accessors'] ?? []) as $index=>$accessor) {
            $count = (int)($accessor['count'] ?? 0);
            if ($count < 0 || $count > $this->settings->glbMaxVertices * 4) throw new InvalidArgumentException('A GLB accessor exceeds the configured element limit.');
            $components = match ($accessor['type'] ?? '') {'SCALAR'=>1,'VEC2'=>2,'VEC3'=>3,'VEC4'=>4,'MAT2'=>4,'MAT3'=>9,'MAT4'=>16,default=>0};
            if ($components === 0) throw new InvalidArgumentException('A GLB accessor has an unsupported element type.');
            $scalars += $count * $components;
            if (isset($positionAccessors[$index])) $vertices += $count;
        }
        if ($vertices > $this->settings->glbMaxVertices || $scalars > $this->settings->glbMaxVertices * 8) throw new InvalidArgumentException('The GLB exceeds the configured vertex or memory budget.');
    }

    private function checkBufferViews(array $json, int $binaryLength): array
    {
        $views = [];
        foreach (($json['bufferViews'] ?? []) as $view) {
            $offset = (int)($view['byteOffset'] ?? 0); $length = (int)($view['byteLength'] ?? -1); $buffer = (int)($view['buffer'] ?? 0);
            if ($buffer !== 0 || $offset < 0 || $length < 0 || $offset > $binaryLength || $length > $binaryLength - $offset) throw new InvalidArgumentException('A GLB buffer view exceeds the embedded binary chunk.');
            $views[] = ['offset'=>$offset,'length'=>$length];
        }
        return $views;
    }

    private function checkImages($handle, array $json, array $views, int $binaryOffset): array
    {
        $bytesTotal = 0; $pixelsTotal = 0;
        foreach (($json['images'] ?? []) as $image) {
            $bytes = null;
            if (isset($image['bufferView'])) {
                $view = $views[(int)$image['bufferView']] ?? null;
                if (!$view) throw new InvalidArgumentException('A GLB image references an invalid buffer view.');
                $bytesTotal += $view['length'];
                if ($view['length'] > $this->settings->glbMaxTextureBytes || fseek($handle, $binaryOffset + $view['offset']) !== 0) throw new InvalidArgumentException('An embedded image exceeds the configured texture limit.');
                $bytes = fread($handle, $view['length']);
            } elseif (isset($image['uri']) && is_string($image['uri']) && preg_match('#\Adata:image/(?:png|jpeg|webp);base64,#i', $image['uri'], $match)) {
                $encoded = substr($image['uri'], strlen($match[0]));
                $bytes = base64_decode($encoded, true);
                if (!is_string($bytes)) throw new InvalidArgumentException('A data URI texture is malformed.');
                $bytesTotal += strlen($bytes);
            } else throw new InvalidArgumentException('Every GLB image must be embedded as PNG, JPEG or WebP.');
            if (!is_string($bytes) || $bytes === '' || $bytesTotal > $this->settings->glbMaxTextureBytes || !function_exists('getimagesizefromstring')) throw new InvalidArgumentException('The GLB textures exceed the configured memory limit or cannot be inspected.');
            $info = @getimagesizefromstring($bytes);
            if (!$info || !in_array($info['mime'] ?? '', ['image/png','image/jpeg','image/webp'], true)) throw new InvalidArgumentException('A GLB texture is malformed or uses an unsupported image format.');
            $pixels = (int)$info[0] * (int)$info[1];
            if ($info[0] > 8192 || $info[1] > 8192 || $pixels > $this->settings->glbMaxSingleTexturePixels) throw new InvalidArgumentException('A GLB texture exceeds the configured pixel limit.');
            $pixelsTotal += $pixels;
            if ($pixelsTotal > $this->settings->glbMaxTexturePixels) throw new InvalidArgumentException('The combined GLB textures exceed the configured pixel budget.');
            unset($bytes);
        }
        return ['bytes'=>$bytesTotal,'pixels'=>$pixelsTotal];
    }
}
