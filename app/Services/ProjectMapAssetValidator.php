<?php
declare(strict_types=1);

namespace App\Services;

use CodeIgniter\HTTP\Files\UploadedFile;
use InvalidArgumentException;

final class ProjectMapAssetValidator
{
    public function __construct(private ?\Config\ProjectMapLab $settings = null)
    {
        $this->settings ??= config('ProjectMapLab');
    }

    public function validate(UploadedFile $file): array
    {
        if (!$file->isValid()) {
            $message = match ($file->getError()) {
                UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'The upload exceeds the server upload limit. Increase upload_max_filesize and post_max_size after approval, or choose a smaller file.',
                UPLOAD_ERR_PARTIAL => 'The upload was interrupted. Please upload the file again.',
                default => 'The upload could not be read. Please choose the file again.',
            };
            throw new InvalidArgumentException($message);
        }
        $path = $file->getTempName();
        $size = (int) $file->getSize();
        $extension = strtolower(pathinfo($file->getClientName(), PATHINFO_EXTENSION));
        $groups = [
            'pdf' => ['type'=>'pdf','mime'=>'application/pdf','limit'=>$this->settings->pdfMaxBytes],
            'jpg' => ['type'=>'image','mime'=>'image/jpeg','limit'=>$this->settings->imageMaxBytes],
            'jpeg' => ['type'=>'image','mime'=>'image/jpeg','limit'=>$this->settings->imageMaxBytes],
            'png' => ['type'=>'image','mime'=>'image/png','limit'=>$this->settings->imageMaxBytes],
            'webp' => ['type'=>'image','mime'=>'image/webp','limit'=>$this->settings->imageMaxBytes],
            'glb' => ['type'=>'glb','mime'=>'model/gltf-binary','limit'=>$this->settings->glbMaxBytes],
        ];
        if (!isset($groups[$extension])) throw new InvalidArgumentException('Supported files are PDF, JPEG, PNG, WebP and self-contained GLB only.');
        $definition = $groups[$extension];
        if ($size < 1 || $size > $definition['limit']) throw new InvalidArgumentException('File exceeds the '.strtoupper($extension).' limit of '.(int)ceil($definition['limit'] / 1048576).' MB.');
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $detected = $finfo->file($path);
        if ($definition['type'] === 'image') {
            $image = @getimagesize($path);
            $expectedType = ['jpg'=>IMAGETYPE_JPEG,'jpeg'=>IMAGETYPE_JPEG,'png'=>IMAGETYPE_PNG,'webp'=>IMAGETYPE_WEBP][$extension];
            if (!$image || ($image[2] ?? null) !== $expectedType || $detected !== $definition['mime']) throw new InvalidArgumentException('The image extension, MIME type and decoded file content must match.');
            if ((int)$image[0] < 1 || (int)$image[1] < 1 || (int)$image[0] * (int)$image[1] > $this->settings->imageMaxPixels) throw new InvalidArgumentException('Image dimensions exceed the configured pixel limit.');
            if (!function_exists('imagecreatefromstring')) throw new InvalidArgumentException('Image validation requires the PHP GD extension.');
            $decoded = @imagecreatefromstring((string)file_get_contents($path));
            if (!$decoded) throw new InvalidArgumentException('The image could not be safely decoded.');
            imagedestroy($decoded);
        } elseif ($definition['type'] === 'pdf') {
            $handle = fopen($path, 'rb');
            $signature = $handle ? fread($handle, 5) : false;
            if ($handle) fclose($handle);
            if ($signature !== '%PDF-' || $detected !== 'application/pdf') throw new InvalidArgumentException('The PDF signature and detected MIME type do not match.');
        } else {
            $this->validateGlb($path, $size, $detected);
        }
        return ['asset_type'=>$definition['type'],'mime'=>$definition['mime'],'size'=>$size,'sha256'=>hash_file('sha256',$path),'extension'=>$extension];
    }

    private function validateGlb(string $path, int $fileSize, string|false $detected): void
    {
        $handle = fopen($path, 'rb');
        if (!$handle) throw new InvalidArgumentException('The GLB file cannot be opened for validation.');
        try {
            $header = fread($handle, 12);
            if (!is_string($header) || strlen($header)!==12 || substr($header,0,4)!=='glTF') throw new InvalidArgumentException('The GLB magic header is invalid.');
            $headerFields = unpack('Vversion/Vlength',substr($header,4));
            if (($headerFields['version']??0)!==2 || ($headerFields['length']??0)!==$fileSize || !in_array($detected,['model/gltf-binary','application/octet-stream','application/gltf-buffer'],true)) throw new InvalidArgumentException('Only well-formed GLB version 2 files are supported.');
            $offset=12;$chunkIndex=0;$hasJson=false;$hasBinary=false;
            while ($offset < $fileSize) {
                if ($fileSize-$offset < 8) throw new InvalidArgumentException('The GLB contains a truncated chunk header.');
                if (fseek($handle,$offset)!==0) throw new InvalidArgumentException('The GLB chunk cannot be read.');
                $chunkHeader=fread($handle,8);if(!is_string($chunkHeader)||strlen($chunkHeader)!==8)throw new InvalidArgumentException('The GLB contains a truncated chunk header.');$chunk=unpack('Vlength/Vtype',$chunkHeader);
                $length=(int)($chunk['length']??-1);$type=(int)($chunk['type']??0);$offset+=8;
                if ($length<0 || $length>$fileSize-$offset || !in_array($type,[0x4E4F534A,0x004E4942],true)) throw new InvalidArgumentException('The GLB contains an invalid or unsupported chunk.');
                if($chunkIndex>0&&$type===0x4E4F534A)throw new InvalidArgumentException('A GLB must not contain multiple JSON chunks.');
                if ($chunkIndex===0) {
                    if ($type!==0x4E4F534A || $length>$this->settings->glbJsonMaxBytes) throw new InvalidArgumentException('The GLB must begin with a bounded JSON metadata chunk.');
                    $json=fread($handle,$length);$metadata=json_decode((string)$json,true,64,JSON_THROW_ON_ERROR);
                    if (!is_array($metadata) || ($metadata['asset']['version']??null)!=='2.0') throw new InvalidArgumentException('The GLB JSON metadata is invalid or uses an unsupported glTF version.');
                    $this->rejectExternalUris($metadata);
                    $hasJson=true;
                } elseif($type===0x004E4942) {
                    if(!$hasJson||$hasBinary)throw new InvalidArgumentException('The GLB binary chunk order or count is invalid.');
                    $hasBinary=true;
                }
                $offset+=$length;$chunkIndex++;
            }
            if ($offset!==$fileSize || !$hasJson || $chunkIndex<1) throw new InvalidArgumentException('The GLB chunk layout is incomplete.');
            (new ProjectMapGlbPolicy($this->settings))->inspectFile($path,$fileSize);
        } catch (\JsonException $error) {
            throw new InvalidArgumentException('The GLB JSON metadata is malformed.',0,$error);
        } finally { fclose($handle); }
    }

    private function rejectExternalUris(array $node): void
    {
        foreach ($node as $key=>$value) {
            if (strtolower((string)$key)==='uri' && is_string($value) && !str_starts_with($value,'data:')) throw new InvalidArgumentException('GLB external resource URIs are not allowed.');
            if (is_array($value)) $this->rejectExternalUris($value);
        }
    }
}
