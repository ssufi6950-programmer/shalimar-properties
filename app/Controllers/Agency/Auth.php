<?php
namespace App\Controllers\Agency;

use App\Controllers\BaseController;

final class Auth extends BaseController
{
    protected $helpers = ['url','form'];

    public function login()
    {
        return view('agency/auth/login', [
            'pageTitle' => 'Agency Portal Sign In',
            'error' => session()->getFlashdata('agency_login_error'),
            'codeError' => session()->getFlashdata('agency_code_error'),
            'codeNotice' => session()->getFlashdata('agency_code_notice'),
            'loginUsername' => session()->getFlashdata('agency_login_username') ?? '',
            'otpChallengeActive' => is_array(session()->get('agency_login_otp'))
                && !empty(session()->get('agency_login_otp')['sent'])
                && (int)(session()->get('agency_login_otp')['expires_at'] ?? 0) >= time()
                && (int)(session()->get('agency_login_otp')['attempts'] ?? 0) < 5,
            'activeLoginTab' => session()->getFlashdata('agency_login_tab') ?? 'whatsapp',
            'agency' => null,
            'authPage' => true,
        ]);
    }

    public function requestLoginCode()
    {
        $identifier = $this->request->getPost('otp_username');
        if (!is_string($identifier) || trim($identifier) === '' || strlen($identifier) > 100) {
            return redirect()->to(url_to('agency.login'))->with('agency_code_error', 'Enter your agency username or phone number.')->with('agency_login_tab', 'whatsapp');
        }
        try {
            service('agencyPortalSession')->requestLoginCode($identifier, $this->request->getIPAddress());
            return redirect()->to(url_to('agency.login'))->with('agency_code_notice', 'If the account is eligible, a WhatsApp code has been sent to its registered agency number.')->with('agency_login_username', $identifier)->with('agency_login_tab', 'whatsapp');
        } catch (\Throwable $e) {
            log_message('error', 'Agency WhatsApp sign-in code request failed ({type}).', ['type'=>get_class($e)]);
            return redirect()->to(url_to('agency.login'))->with('agency_code_error', 'The code could not be sent. Check the account details or try again later.')->with('agency_login_username', $identifier)->with('agency_login_tab', 'whatsapp');
        }
    }

    public function verifyLoginCode()
    {
        $code = $this->request->getPost('otp_code');
        $ok = false;
        if (is_string($code) && strlen($code) <= 12) {
            try { $ok = service('agencyPortalSession')->verifyLoginCode(trim($code), $this->request->getIPAddress()); }
            catch (\Throwable $e) { log_message('error', 'Agency WhatsApp sign-in verification failed ({type}).', ['type'=>get_class($e)]); }
        }
        if (!$ok) return redirect()->to(url_to('agency.login'))->with('agency_code_error', 'The code is invalid or expired. Request a new code and try again.')->with('agency_login_tab', 'whatsapp');
        $user = service('agencyPortalSession')->user();
        return redirect()->to(site_url(!empty($user['must_change_password']) ? 'agency/change-password' : 'agency/dashboard'));
    }

    public function authenticate()
    {
        $identifier = $this->request->getPost('username');
        $password = $this->request->getPost('password');
        if (!is_string($identifier) || !is_string($password) || strlen($identifier) > 100 || strlen($password) > 4096) {
            return redirect()->to(url_to('agency.login'))->with('agency_login_error', 'Unable to sign in. Check your credentials or try again later.')->with('agency_login_tab', 'password');
        }
        try {
            $ok = service('agencyPortalSession')->attempt($identifier, $password, $this->request->getIPAddress());
        } catch (\Throwable $e) {
            log_message('error', 'Agency portal sign in unavailable ({type}).', ['type' => get_class($e)]);
            $ok = false;
        }
        if (!$ok) return redirect()->to(url_to('agency.login'))->with('agency_login_error', 'Unable to sign in. Check your credentials or try again later.')->with('agency_login_tab', 'password');
        $user = service('agencyPortalSession')->user();
        return redirect()->to(site_url(!empty($user['must_change_password']) ? 'agency/change-password' : 'agency/dashboard'));
    }

    public function changePassword()
    {
        $agency = service('agencyPortalSession')->user();
        return view('agency/auth/change_password', [
            'pageTitle' => 'Change Agency Password', 'agency' => $agency,
            'error' => session()->getFlashdata('agency_password_error'),
            'message' => session()->getFlashdata('agency_password_message'),
            'authPage' => false, 'activeNav' => 'account',
        ]);
    }

    public function savePassword()
    {
        $current = $this->request->getPost('current_password');
        $password = $this->request->getPost('password');
        $confirmation = $this->request->getPost('password_confirmation');
        if (!is_string($current) || !is_string($password) || !is_string($confirmation)) {
            return redirect()->to(site_url('agency/change-password'))->with('agency_password_error', 'Enter the current and new password.');
        }
        try {
            service('agencyPortalSession')->changePassword($current, $password, $confirmation);
            return redirect()->to(site_url('agency/dashboard'))->with('agency_password_message', 'Your password has been changed.');
        } catch (\DomainException $e) {
            return redirect()->to(site_url('agency/change-password'))->with('agency_password_error', $e->getMessage());
        } catch (\Throwable $e) {
            log_message('error', 'Agency portal password change unavailable ({type}).', ['type' => get_class($e)]);
            return redirect()->to(site_url('agency/change-password'))->with('agency_password_error', 'Password change could not be completed. Please try again.');
        }
    }

    public function logout()
    {
        service('agencyPortalSession')->logout();
        return redirect()->to(url_to('agency.login'));
    }
}
