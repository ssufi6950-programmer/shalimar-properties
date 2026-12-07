<?php
namespace App\Services;

use App\Libraries\AgencyPortalIdentity;
use CodeIgniter\Database\BaseConnection;
use App\Services\MetaWhatsappOtp;

final class AgencyPortalSession
{
    private bool $loaded = false;
    private ?array $account = null;
    private const IDLE_TIMEOUT = 1800;
    private const MAXIMUM_LIFETIME = 28800;
    private const LOGIN_WINDOW = 600;
    private const IP_ATTEMPTS = 10;
    private const ACCOUNT_ATTEMPTS = 5;
    private const OTP_TTL = 300;

    public function __construct(private BaseConnection $db) {}

    private static function hashPassword(string $password): string
    {
        return password_hash($password, defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT,
            defined('PASSWORD_ARGON2ID') ? ['memory_cost' => 65536, 'time_cost' => 3, 'threads' => 1] : ['cost' => 12]);
    }

    private static function dummyHash(): string
    {
        return defined('PASSWORD_ARGON2ID')
            ? '$argon2id$v=19$m=65536,t=3,p=1$Tm5yMkhmMVJPcG1XWGM1Vg$y4O78t/qwQ0pDlTaxlNRkgzs8V//ymdUhu7h7WuT8oA'
            : '$2y$12$obCB3sdXMfVEmwGyhBjaJ.3xBxAPOuleMZEJG8tPtFvlooY.wvn4i';
    }

    private function now(): string
    {
        return (new \DateTimeImmutable('now', new \DateTimeZone(config('App')->appTimezone)))->format('Y-m-d H:i:s');
    }

    private function accountIsEligible(int $agencyId): bool
    {
        return (new AgencyPortalAccounts($this->db))->agencyEligible($agencyId);
    }

    public function attempt(string $identifier, string $password, string $ip): bool
    {
        $normalized = AgencyPortalIdentity::normalized($identifier);
        $identifierHash = hash('sha256', $normalized);
        $ipHash = hash('sha256', $ip);
        // Serialize attempts for this IP across PHP workers, including unknown usernames.
        $lockName = 'agency_login_' . substr(hash('sha256', $this->db->getDatabase() . ':' . $ipHash), 0, 40);
        if ((int)$this->db->query('SELECT GET_LOCK(?, 5) AS acquired', [$lockName])->getRow('acquired') !== 1) return false;
        $since = (new \DateTimeImmutable('-' . self::LOGIN_WINDOW . ' seconds', new \DateTimeZone(config('App')->appTimezone)))->format('Y-m-d H:i:s');
        $this->db->transBegin();
        try {
            $row = $this->db->query('SELECT * FROM agency_portal_accounts WHERE normalized_identifier=? FOR UPDATE', [$normalized])->getRowArray();
            $blocked = $this->db->table('agency_login_attempts')->where('attempted_at >=', $since)->where('ip_hash', $ipHash)->countAllResults() >= self::IP_ATTEMPTS
                || $this->db->table('agency_login_attempts')->where('attempted_at >=', $since)->where('identifier_hash', $identifierHash)->countAllResults() >= self::ACCOUNT_ATTEMPTS;
            $matches = password_verify($password, $row['password_hash'] ?? self::dummyHash());
            $now = $this->now();
            $valid = !$blocked && $row && (int)$row['enabled'] === 1 && $matches && $this->accountIsEligible((int)$row['portal_agency_id']);
            if ($valid && (int)$row['must_change_password'] === 1 && (!$row['temporary_expires_at'] || $row['temporary_expires_at'] < $now)) $valid = false;
            if (!$valid) {
                if (!$blocked) $this->db->table('agency_login_attempts')->insert(['ip_hash' => $ipHash, 'identifier_hash' => $identifierHash, 'attempted_at' => $now]);
                if (!$this->db->transStatus() || !$this->db->transCommit()) throw new \RuntimeException('Agency login security storage failed.');
                return false;
            }
            $this->db->table('agency_portal_accounts')->where('id', $row['id'])->update(['last_login_at' => $now, 'updated_at' => $now]);
            $this->db->table('agency_login_attempts')->where('identifier_hash', $identifierHash)->delete();
            if (!$this->db->transStatus() || !$this->db->transCommit()) throw new \RuntimeException('Agency login transaction failed.');
            $this->establishSession($row);
            return true;
        } catch (\Throwable $e) {
            $this->db->transRollback(); $this->db->resetTransStatus(); throw $e;
        } finally {
            $this->db->query('SELECT RELEASE_LOCK(?)', [$lockName]);
        }
    }

    /** Send a short-lived code only to the phone stored on the matched agency record. */
    public function requestLoginCode(string $identifier, string $ip): void
    {
        // A new request invalidates any code already displayed in this session.
        session()->remove('agency_login_otp');
        $normalized = AgencyPortalIdentity::normalized($identifier);
        $identifierHash = hash('sha256', 'agency-otp-send:' . $normalized);
        $ipHash = hash('sha256', $ip);
        $lockName = 'agency_otp_' . substr(hash('sha256', $this->db->getDatabase() . ':' . $ipHash), 0, 40);
        if ((int)$this->db->query('SELECT GET_LOCK(?, 5) AS acquired', [$lockName])->getRow('acquired') !== 1) {
            return;
        }
        $now = $this->now();
        $since = (new \DateTimeImmutable('-1 hour', new \DateTimeZone(config('App')->appTimezone)))->format('Y-m-d H:i:s');
        $this->db->transBegin();
        $row = null;
        $phone = null;
        $canSend = false;
        try {
            $row = $this->db->query('SELECT a.*, g.phone AS agency_phone FROM agency_portal_accounts a JOIN authorized_agencies g ON g.id=a.portal_agency_id WHERE a.normalized_identifier=? FOR UPDATE', [$normalized])->getRowArray();
            $sendCount = $this->db->table('agency_login_attempts')->where('attempted_at >=', $since)->where('identifier_hash', $identifierHash)->countAllResults();
            $ipCount = $this->db->table('agency_login_attempts')->where('attempted_at >=', $since)->where('ip_hash', $ipHash)->countAllResults();
            // Record every attempt (even unknown identifiers) so the send limit is shared across sessions/workers.
            if (!$this->db->table('agency_login_attempts')->insert(['ip_hash'=>$ipHash,'identifier_hash'=>$identifierHash,'attempted_at'=>$now])) throw new \RuntimeException('Agency OTP throttle storage failed.');
            $phone = $row ? AgencyPortalIdentity::phone((string)$row['agency_phone']) : null;
            $valid = $row && (int)$row['enabled'] === 1 && $this->accountIsEligible((int)$row['portal_agency_id']) && $phone !== null
                && !((int)$row['must_change_password'] === 1 && (!$row['temporary_expires_at'] || $row['temporary_expires_at'] < $now));
            if (!$this->db->transStatus() || !$this->db->transCommit()) throw new \RuntimeException('Agency OTP throttle transaction failed.');
            $canSend = (bool)$valid && $sendCount < 3 && $ipCount < 10;
        } catch (\Throwable $e) {
            $this->db->transRollback(); $this->db->resetTransStatus();
            throw $e;
        } finally {
            $this->db->query('SELECT RELEASE_LOCK(?)', [$lockName]);
        }

        if (!$canSend || !$row || $phone === null) return;

        // Keep gateway I/O outside the DB transaction and IP lock.
        $code = (string) random_int(100000, 999999);
        try {
            (new MetaWhatsappOtp(config('Whatsapp')))->sendCode($phone, $code);
            $this->storeOtpChallenge((int)$row['id'], $code, true, $ip);
        } catch (\Throwable $e) {
            session()->remove('agency_login_otp');
            throw $e;
        }
    }

    private function storeOtpChallenge(int $accountId, string $code, bool $sent, string $ip): void
    {
        $secret = bin2hex(random_bytes(32));
        session()->set('agency_login_otp', [
            'account_id'=>$accountId, 'sent'=>$sent, 'secret'=>$secret,
            'code_hash'=>$sent ? hash_hmac('sha256', $code, $secret) : '',
            'expires_at'=>time() + self::OTP_TTL, 'attempts'=>0,
            'ip_hash'=>hash('sha256', $ip),
        ]);
    }

    public function verifyLoginCode(string $code, string $ip): bool
    {
        $challenge = session()->get('agency_login_otp');
        $ipHash = hash('sha256', $ip);
        if (!is_array($challenge) || empty($challenge['sent']) || (int)($challenge['account_id'] ?? 0) < 1
            || (int)($challenge['expires_at'] ?? 0) < time() || (int)($challenge['attempts'] ?? 0) >= 5
            || !hash_equals((string)($challenge['ip_hash'] ?? ''), $ipHash)
            || !preg_match('/\A[0-9]{6}\z/D', $code)) {
            if (is_array($challenge)) {
                $challenge['attempts'] = (int)($challenge['attempts'] ?? 0) + 1;
                if ($challenge['attempts'] >= 5 || (int)($challenge['expires_at'] ?? 0) < time()) session()->remove('agency_login_otp');
                else session()->set('agency_login_otp', $challenge);
            }
            return false;
        }
        $expected = hash_hmac('sha256', $code, (string)$challenge['secret']);
        if (!hash_equals((string)$challenge['code_hash'], $expected)) {
            $challenge['attempts'] = (int)$challenge['attempts'] + 1;
            if ($challenge['attempts'] >= 5) session()->remove('agency_login_otp');
            else session()->set('agency_login_otp', $challenge);
            $identifierHash = hash('sha256', 'agency-otp-verify:' . (int)$challenge['account_id']);
            $this->db->table('agency_login_attempts')->insert(['ip_hash'=>$ipHash,'identifier_hash'=>$identifierHash,'attempted_at'=>$this->now()]);
            return false;
        }

        $this->db->transBegin();
        try {
            $row = $this->db->query('SELECT * FROM agency_portal_accounts WHERE id=? FOR UPDATE', [(int)$challenge['account_id']])->getRowArray();
            $now = $this->now();
            $valid = $row && (int)$row['enabled'] === 1 && $this->accountIsEligible((int)$row['portal_agency_id'])
                && !((int)$row['must_change_password'] === 1 && (!$row['temporary_expires_at'] || $row['temporary_expires_at'] < $now));
            if (!$valid) {
                $this->db->transRollback(); $this->db->resetTransStatus();
                session()->remove('agency_login_otp');
                return false;
            }
            $this->db->table('agency_portal_accounts')->where('id', $row['id'])->update(['last_login_at'=>$now,'updated_at'=>$now]);
            if (!$this->db->transStatus() || !$this->db->transCommit()) throw new \RuntimeException('Agency OTP login transaction failed.');
            session()->remove('agency_login_otp');
            $this->establishSession($row, (int)$row['must_change_password'] === 1);
            return true;
        } catch (\Throwable $e) {
            $this->db->transRollback(); $this->db->resetTransStatus(); throw $e;
        }
    }

    private function establishSession(array $row, bool $otpVerifiedPasswordChange = false): void
    {
        $this->clear(); session()->regenerate(true);
        session()->set([
            'agency_portal_account_id'=>(int)$row['id'], 'agency_portal_auth_version'=>(int)$row['auth_version'],
            'agency_portal_authenticated_at'=>time(), 'agency_portal_last_activity'=>time(),
        ]);
        if ($otpVerifiedPasswordChange) session()->set('agency_portal_password_verified_by_otp', true);
        $this->loaded = false; $this->account = null;
    }

    public function user(): ?array
    {
        if ($this->loaded) return $this->account;
        $this->loaded = true;
        $session = session(); $id = (int)$session->get('agency_portal_account_id');
        if (!$id) return null;
        $row = $this->db->table('agency_portal_accounts a')->select('a.*,g.agency_name,g.portal_active,g.agency_type,g.is_shalimar_agency')
            ->join('authorized_agencies g', 'g.id=a.portal_agency_id')->where('a.id', $id)->get()->getRowArray();
        $now = $this->now();
        if (!$row || (int)$row['enabled'] !== 1 || (int)$row['portal_active'] !== 1
            || (int)$row['auth_version'] !== (int)$session->get('agency_portal_auth_version')
            || (int)$session->get('agency_portal_authenticated_at') <= time() - self::MAXIMUM_LIFETIME
            || (int)$session->get('agency_portal_last_activity') <= time() - self::IDLE_TIMEOUT
            || ((int)$row['must_change_password'] === 1 && (!$row['temporary_expires_at'] || $row['temporary_expires_at'] < $now))
            || !$this->accountIsEligible((int)($row['portal_agency_id'] ?? 0))) {
            $this->logout(); return null;
        }
        $session->set('agency_portal_last_activity', time());
        unset($row['password_hash'], $row['normalized_identifier']);
        $this->account = $row;
        return $row;
    }

    public function changePassword(string $current, string $password, string $confirmation): void
    {
        $account = $this->user();
        if (!$account) throw new \DomainException('Your agency session expired. Please sign in again.');
        if (strlen($password) < 12 || strlen($password) > 72 || !preg_match('/[a-z]/', $password) || !preg_match('/[A-Z]/', $password) || !preg_match('/\d/', $password) || !preg_match('/[^A-Za-z0-9]/', $password)) throw new \DomainException('Use 12–72 characters with uppercase, lowercase, a number and a symbol.');
        if (!hash_equals($password, $confirmation)) throw new \DomainException('The password confirmation does not match.');
        $this->db->transBegin();
        try {
            $row = $this->db->query('SELECT * FROM agency_portal_accounts WHERE id=? FOR UPDATE', [$account['id']])->getRowArray();
            $otpVerified = session()->get('agency_portal_password_verified_by_otp') === true;
            if (!$row || (int)$row['enabled'] !== 1 || (int)$row['auth_version'] !== (int)session()->get('agency_portal_auth_version') || !$this->accountIsEligible((int)$row['portal_agency_id']) || (!$otpVerified && !password_verify($current, $row['password_hash']))) throw new \DomainException('Enter your current password to continue.');
            if (password_verify($password, $row['password_hash'])) throw new \DomainException('Choose a new password different from the temporary password.');
            $version = (int)$row['auth_version'] + 1; $now = $this->now();
            $this->db->table('agency_portal_accounts')->where('id', $row['id'])->update(['password_hash' => self::hashPassword($password), 'must_change_password' => 0, 'temporary_expires_at' => null, 'auth_version' => $version, 'updated_at' => $now]);
            if (!$this->db->transStatus() || !$this->db->transCommit()) throw new \RuntimeException('Agency password update failed.');
            session()->regenerate(true); session()->set('agency_portal_auth_version', $version); session()->set('agency_portal_authenticated_at', time()); session()->set('agency_portal_last_activity', time()); session()->remove('agency_portal_password_verified_by_otp');
            $this->loaded = false; $this->account = null;
        } catch (\Throwable $e) { $this->db->transRollback(); $this->db->resetTransStatus(); throw $e; }
    }

    private function clear(): void
    {
        session()->remove(['agency_portal_account_id','agency_portal_auth_version','agency_portal_authenticated_at','agency_portal_last_activity','agency_portal_password_verified_by_otp','agency_login_otp']);
    }

    public function logout(): void
    {
        $this->clear(); session()->regenerate(true); $this->loaded = true; $this->account = null;
    }
}
