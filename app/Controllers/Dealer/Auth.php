<?php
namespace App\Controllers\Dealer;

final class Auth extends \App\Controllers\BaseController
{
    protected $helpers=['url','form'];
    private function sessions(){return new \App\Services\DealerPortalSession(db_connect());}
    public function login(){return view('dealer/auth',['pageTitle'=>'Dealer Sign In','mode'=>'login','dealer'=>null,'error'=>session()->getFlashdata('dealer_error'),'otpNotice'=>session()->getFlashdata('dealer_otp_notice'),'otpPending'=>$this->phoneLogin()->challengePending()]);}
    private function phoneLogin(): \App\Services\PortalPhoneLogin
    {
        return new \App\Services\PortalPhoneLogin(db_connect(), 'dealer');
    }

    private function authenticateOtp(string $action)
    {
        $redirect = redirect()->to(site_url('dealer/login'));
        $phoneLogin = $this->phoneLogin();
        try {
            if ($action === 'send_otp') {
                $phone = $this->request->getPost('username');
                if (!is_string($phone) || strlen($phone) > 100) {
                    throw new \InvalidArgumentException('Enter a valid mobile number.');
                }
                $phoneLogin->issue($phone, $this->request->getIPAddress());
                return $redirect->with('dealer_otp_notice', 'If this number is eligible, a WhatsApp code will arrive shortly.');
            }

            $code = $this->request->getPost('otp');
            if (is_string($code) && $phoneLogin->verify(trim($code), $this->request->getIPAddress())) {
                return redirect()->to(site_url('dealer/dashboard'));
            }
            return $redirect->with('dealer_error', 'The verification code is incorrect or expired.');
        } catch (\InvalidArgumentException | \DomainException $error) {
            return $redirect->with('dealer_error', $error->getMessage());
        } catch (\App\Exceptions\CustomerFlowException $error) {
            $message = $error->httpStatus === 429 ? 'Too many attempts. Please wait before trying again.' : 'WhatsApp sign-in is temporarily unavailable.';
            return $redirect->with('dealer_error', $message);
        } catch (\Throwable $error) {
            log_message('error', 'Portal WhatsApp sign-in unavailable ({type}).', ['type' => get_class($error)]);
            return $redirect->with('dealer_error', 'WhatsApp sign-in is temporarily unavailable.');
        }
    }

    public function authenticate()
    {
        $action = $this->request->getPost('login_action');
        if (in_array($action, ['send_otp', 'verify_otp'], true)) {
            return $this->authenticateOtp($action);
        }

        $name=$this->request->getPost('username');$password=$this->request->getPost('password');$ok=false;
        try{if(is_string($name)&&is_string($password)&&strlen($name)<=100&&strlen($password)<=4096)$ok=$this->sessions()->attempt($this->phoneLogin()->passwordIdentifier($name),$password,$this->request->getIPAddress());}
        catch(\Throwable $e){log_message('error','Dealer sign-in unavailable ({type}). Check dedicated dealer rate-limit key and security storage.',['type'=>get_class($e)]);}
        if(!$ok)return redirect()->to(site_url('dealer/login'))->with('dealer_error','Unable to sign in. Check your credentials or ask your agency for assistance.');
        $user=$this->sessions()->user();return redirect()->to(site_url(!empty($user['must_change_password'])?'dealer/change-password':'dealer/dashboard'));
    }
    public function password(){return view('dealer/auth',['pageTitle'=>'Change Dealer Password','mode'=>'password','dealer'=>$this->sessions()->user(),'error'=>session()->getFlashdata('dealer_error')]);}
    public function changePassword()
    {
        $user=$this->sessions()->user();if(!$user)return redirect()->to(site_url('dealer/login'));
        $input=[];foreach(['current_password','password','confirmation'] as $field){$value=$this->request->getPost($field);if(!is_string($value)||strlen($value)>4096)return redirect()->to(site_url('dealer/change-password'))->with('dealer_error','Enter valid password fields.');$input[$field]=$value;}
        try{
            $result=(new \App\Services\DealerCredentials(db_connect()))->mutate((int)$user['portal_agency_id'],(int)$user['agency_dealer_membership_id'],['role'=>'dealer','id'=>(int)$user['id'],'auth_version'=>(int)$user['auth_version']],'password',\App\Services\DealerCredentials::checkpoint($user),$input);
            session()->regenerate(true);session()->set('dealer_auth_version',(int)$result['account']['auth_version']);
            return redirect()->to(site_url('dealer/dashboard'));
        }catch(\DomainException $e){return redirect()->to(site_url('dealer/change-password'))->with('dealer_error',$e->getMessage());}
    }
    public function logout(){$this->sessions()->logout();session()->regenerate(true);return redirect()->to(site_url('dealer/login'));}
}
