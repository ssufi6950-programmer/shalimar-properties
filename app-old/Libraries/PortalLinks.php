<?php
namespace App\Libraries;

final class PortalLinks
{
    public static function media(string $id):string
    {
        if(!preg_match('/\A[a-f0-9]{64}\z/D',$id))throw new \InvalidArgumentException('Invalid image reference.');
        return substr(self::customerEntry(),0,-strlen('/customer/post-property')).'/media/resale/'.$id;
    }
    /** Use only the configured local path, never a visitor-controlled host or return URL. */
    public static function customerEntry(): string
    {
        $root=dirname(__DIR__,2);
        require_once $root.'/vendor/codeigniter4/framework/system/Config/DotEnv.php';
        (new \CodeIgniter\Config\DotEnv($root))->load();
        $base=$_ENV['app.baseURL']??$_SERVER['app.baseURL']??getenv('app.baseURL');
        $path=is_string($base)?parse_url($base,PHP_URL_PATH):null;
        $path=$path===null?'/':$path;
        if (!is_string($base)||$base===''||!is_string($path)||!preg_match('#\A/(?!/)[A-Za-z0-9._%/-]*\z#D',$path)) {
            throw new \RuntimeException('The customer portal URL is unavailable.');
        }
        return rtrim($path,'/').'/customer/post-property';
    }
}
