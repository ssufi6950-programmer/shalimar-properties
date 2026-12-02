<?php

namespace Config;

use CodeIgniter\Config\BaseConfig;

final class ProjectMapLab extends BaseConfig
{
    public int $imageMaxBytes = 15728640;
    public int $pdfMaxBytes = 31457280;
    public int $glbMaxBytes = 104857600;
    public int $imageMaxPixels = 20000000;
    public int $glbJsonMaxBytes = 4194304;
    public int $glbMaxNodes = 3000;
    public int $glbMaxMeshes = 1500;
    public int $glbMaxAccessors = 10000;
    public int $glbMaxVertices = 5000000;
    public int $glbMaxTextureBytes = 52428800;
    public int $glbMaxTexturePixels = 64000000;
    public int $glbMaxSingleTexturePixels = 16000000;
    public string $storagePath = '';

    public function __construct()
    {
        parent::__construct();
        $this->imageMaxBytes = $this->configuredLimit('projectMapLab.imageMaxBytes', $this->imageMaxBytes, 1024, 52428800);
        $this->pdfMaxBytes = $this->configuredLimit('projectMapLab.pdfMaxBytes', $this->pdfMaxBytes, 1024, 104857600);
        $this->glbMaxBytes = $this->configuredLimit('projectMapLab.glbMaxBytes', $this->glbMaxBytes, 1024, 524288000);
        $this->imageMaxPixels = $this->configuredLimit('projectMapLab.imageMaxPixels', $this->imageMaxPixels, 100000, 100000000);
        $this->glbJsonMaxBytes = $this->configuredLimit('projectMapLab.glbJsonMaxBytes', $this->glbJsonMaxBytes, 1024, 16777216);
        $this->glbMaxNodes = $this->configuredLimit('projectMapLab.glbMaxNodes', $this->glbMaxNodes, 1, 20000);
        $this->glbMaxMeshes = $this->configuredLimit('projectMapLab.glbMaxMeshes', $this->glbMaxMeshes, 1, 10000);
        $this->glbMaxAccessors = $this->configuredLimit('projectMapLab.glbMaxAccessors', $this->glbMaxAccessors, 1, 100000);
        $this->glbMaxVertices = $this->configuredLimit('projectMapLab.glbMaxVertices', $this->glbMaxVertices, 1000, 20000000);
        $this->glbMaxTextureBytes = $this->configuredLimit('projectMapLab.glbMaxTextureBytes', $this->glbMaxTextureBytes, 1024, 104857600);
        $this->glbMaxTexturePixels = $this->configuredLimit('projectMapLab.glbMaxTexturePixels', $this->glbMaxTexturePixels, 100000, 256000000);
        $this->glbMaxSingleTexturePixels = $this->configuredLimit('projectMapLab.glbMaxSingleTexturePixels', $this->glbMaxSingleTexturePixels, 100000, 64000000);
        $this->storagePath = trim((string) env('projectMapLab.storagePath', ''));
    }

    public function isEnabled(): bool
    {
        return filter_var(env('projectMapLab.enabled', false), FILTER_VALIDATE_BOOLEAN);
    }

    private function configuredLimit(string $key,int $default,int $min,int $max): int
    {
        $value=env($key,$default);
        if(!is_numeric($value))return $default;
        return max($min,min($max,(int)$value));
    }
}
