<?php
namespace App\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

final class AgencyPortalAccess implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        $path = trim($request->getUri()->getRoutePath(), '/');
        service('response')->setHeader('Cache-Control', 'no-store, private');
        if (in_array($path, ['agency/login', 'agency/login/request-code', 'agency/login/verify-code'], true)) {
            $user = service('agencyPortalSession')->user();
            if ($user) return redirect()->to(site_url('agency/dashboard'));
            return null;
        }
        $user = service('agencyPortalSession')->user();
        if (!$user) return redirect()->to(url_to('agency.login'));
        $otpAuthenticated = session()->get('agency_portal_password_verified_by_otp') === true;
        if (!empty($user['must_change_password']) && !$otpAuthenticated && !in_array($path, ['agency/change-password','agency/logout'], true)) {
            return redirect()->to(site_url('agency/change-password'));
        }
        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        $response->setHeader('Cache-Control', 'no-store, private')->setHeader('Referrer-Policy', 'same-origin');
    }
}
