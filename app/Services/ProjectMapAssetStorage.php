<?php
declare(strict_types=1);

namespace App\Services;

final class ProjectMapAssetStorage
{
    public function __construct(private ?string $configuredRoot = null, private ?string $documentRoot = null)
    {
        $this->configuredRoot ??= config('ProjectMapLab')->storagePath;
        $this->documentRoot ??= $_SERVER['DOCUMENT_ROOT'] ?? FCPATH;
    }

    public function isConfigured(): bool
    {
        try { $this->root(false); return true; } catch (\Throwable) { return false; }
    }

    private function root(bool $create = false): string
    {
        $configured = trim((string) $this->configuredRoot);
        if ($configured === '' || str_contains($configured, "\0")) {
            throw new \RuntimeException('Configure projectMapLab.storagePath to an absolute private directory outside the Apache document root.');
        }
        $path = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $configured);
        $absolute = DIRECTORY_SEPARATOR === '\\'
            ? (bool) preg_match('/\A[A-Za-z]:\\\\/', $path)
            : str_starts_with($path, DIRECTORY_SEPARATOR);
        if (!$absolute) throw new \RuntimeException('The Map Lab storage path must be absolute.');
        foreach (explode(DIRECTORY_SEPARATOR, $path) as $segment) {
            if ($segment === '.' || $segment === '..') throw new \RuntimeException('The Map Lab storage path cannot contain traversal segments.');
        }
        $path = rtrim($path, DIRECTORY_SEPARATOR);
        if ($path === '') throw new \RuntimeException('The Map Lab storage path is invalid.');
        $documentRoot = realpath((string) $this->documentRoot);
        if ($documentRoot === false) throw new \RuntimeException('The Apache document root could not be resolved.');

        $ancestor = $path;
        $missing = [];
        while (!file_exists($ancestor)) {
            $segment = basename($ancestor);
            $parent = dirname($ancestor);
            if ($segment === '' || $parent === $ancestor) throw new \RuntimeException('The Map Lab storage path could not be resolved.');
            $missing[] = $segment;
            $ancestor = $parent;
        }
        if (!is_dir($ancestor) || ($realAncestor = realpath($ancestor)) === false) {
            throw new \RuntimeException('The Map Lab storage path must resolve through an existing directory.');
        }
        $resolved = $realAncestor;
        foreach (array_reverse($missing) as $segment) $resolved .= DIRECTORY_SEPARATOR . $segment;
        $this->assertOutsideDocumentRoot($resolved, $documentRoot);

        if ($create && !is_dir($resolved) && !mkdir($resolved, 0750, true) && !is_dir($resolved)) {
            throw new \RuntimeException('Private Map Lab storage could not be created. Check the configured path and service-account permissions.');
        }
        if ($create) {
            $resolved = realpath($resolved) ?: throw new \RuntimeException('Private Map Lab storage could not be resolved after creation.');
            $this->assertOutsideDocumentRoot($resolved, $documentRoot);
        }
        return rtrim($resolved, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
    }

    private function assertOutsideDocumentRoot(string $path, string $documentRoot): void
    {
        $path = rtrim(str_replace('\\', '/', $path), '/');
        $documentRoot = rtrim(str_replace('\\', '/', $documentRoot), '/');
        $windows = DIRECTORY_SEPARATOR === '\\';
        $pathCompare = $windows ? strtolower($path) : $path;
        $rootCompare = $windows ? strtolower($documentRoot) : $documentRoot;
        if ($pathCompare === $rootCompare || str_starts_with($pathCompare, $rootCompare . '/')) {
            throw new \RuntimeException('Map Lab asset storage must be outside the Apache document root.');
        }
    }

    public function save(string $sourcePath, string $extension): array
    {
        $directory=$this->root(true);
        $base=bin2hex(random_bytes(32));$key=$base.'.'.$extension;$temporary=$directory.$base.'.tmp';$destination=$directory.$key;
        if (!copy($sourcePath,$temporary)) { @unlink($temporary); throw new \RuntimeException('The validated asset could not be staged.'); }
        @chmod($temporary,0640);
        if (!rename($temporary,$destination)) { @unlink($temporary); throw new \RuntimeException('The validated asset could not be committed to private storage.'); }
        return ['storage_key'=>$key,'path'=>$destination];
    }

    public function path(string $key): ?string
    {
        if (!preg_match('/\A[a-f0-9]{64}\.(?:pdf|jpg|jpeg|png|webp|glb)\z/D',$key)) return null;
        $root=realpath($this->root(false));$path=realpath($this->root(false).$key);
        if (!$root || !$path || !str_starts_with($path,$root.DIRECTORY_SEPARATOR) || !is_file($path)) return null;
        return $path;
    }

    public function removeNew(string $key): void
    {
        $path=$this->path($key);if($path!==null)@unlink($path);
    }
}
