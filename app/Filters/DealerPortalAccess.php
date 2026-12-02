<?php
namespace App\Filters;

final class DealerPortalAccess implements \CodeIgniter\Filters\FilterInterface
{
    public function before(\CodeIgniter\HTTP\RequestInterface $request,$arguments=null)
    {
        helper('url');
        service('response')->setHeader('Cache-Control','no-store, private')->setHeader('Referrer-Policy','no-referrer');
        // Dealer Portal is paused for now; the Agency Portal is the only active login.
        return redirect()->to(site_url('agency/login'));
    }
    public function after(\CodeIgniter\HTTP\RequestInterface $request,\CodeIgniter\HTTP\ResponseInterface $response,$arguments=null)
    {$response->setHeader('Cache-Control','no-store, private')->setHeader('Referrer-Policy','no-referrer')->setHeader('Pragma','no-cache');}
}
