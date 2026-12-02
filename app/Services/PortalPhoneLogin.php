<?php
declare(strict_types=1);

namespace App\Services;

use App\Libraries\AgencyPortalIdentity;
use App\Libraries\CustomerIdentity;
use App\Libraries\CustomerSecrets;
use CodeIgniter\Database\BaseConnection;

final class PortalPhoneLogin
{
    private const TTL = 300;
    private const MAX_ATTEMPTS = 5;

    public function __construct(private BaseConnection $db, private string $portal)
    {
        if (!in_array($portal, ['agency', 'dealer'], true)) {
            throw new \InvalidArgumentException('Unknown portal.');
        }
    }

    private function key(): string
    {
        return $this->portal . '_whatsapp_login';
    }

    private static function phone(string $value): ?string
    {
        try {
            return CustomerIdentity::mobile($value);
        } catch (\InvalidArgumentException) {
            return null;
        }
    }

    private function accountForPhone(string $phone, ?int $lockId = null): ?array
    {
        if ($this->portal === 'agency') {
            $sql = "SELECT p.id,p.portal_agency_id,p.username AS identifier,p.auth_version,p.must_change_password,a.phone
                FROM agency_portal_accounts p JOIN authorized_agencies a ON a.id=p.portal_agency_id
                WHERE p.enabled=1 AND a.portal_active=1
                  AND REGEXP_REPLACE(a.phone,'[^0-9]','') IN (?,?)";
        } else {
            $sql = "SELECT p.id,p.portal_agency_id,p.agency_dealer_membership_id,p.normalized_identifier AS identifier,
                    p.auth_version,p.must_change_password,d.erp_mobile AS phone
                FROM agency_dealer_portal_accounts p
                JOIN agency_dealer_memberships m ON m.id=p.agency_dealer_membership_id AND m.portal_agency_id=p.portal_agency_id
                JOIN agency_dealers d ON d.id=m.agency_dealer_id AND d.erp_source_id=m.erp_source_id
                WHERE p.enabled=1 AND p.revoked_at IS NULL AND m.membership_status='current'
                  AND REGEXP_REPLACE(d.erp_mobile,'[^0-9]','') IN (?,?)";
        }
        $params = [$phone, '0' . substr($phone, 2)];
        if ($lockId !== null) {
            $sql .= ' AND p.id=? FOR UPDATE';
            $params[] = $lockId;
        }
        $candidates = $this->db->query($sql, $params)->getResultArray();
        $match = null;
        foreach ($candidates as $row) {
            if (self::phone((string) $row['phone']) !== $phone) continue;
            $agencyId = (int) $row['portal_agency_id'];
            if ($this->portal === 'agency') {
                if (!(new AgencyPortalAccounts($this->db))->agencyEligible($agencyId)) continue;
            } else {
                try {
                    (new DealerCredentials($this->db))->membership($agencyId, (int) $row['agency_dealer_membership_id'], $lockId !== null);
                } catch (\DomainException) {
                    continue;
                }
            }
            if ($match !== null) return null;
            $match = $row;
        }
        return $match;
    }

    public function passwordIdentifier(string $identifier): string
    {
        $phone = self::phone($identifier);
        if ($phone === null) return $identifier;

        // Existing phone-shaped usernames keep their original password behavior.
        $agency = $this->portal === 'agency';
        $table = $agency ? 'agency_portal_accounts' : 'agency_dealer_portal_accounts';
        $normalized = $agency ? AgencyPortalIdentity::normalized($identifier) : strtolower(trim($identifier));
        if ($this->db->table($table)->where('normalized_identifier', $normalized)->countAllResults()) {
            return $identifier;
        }
        return $this->accountForPhone($phone)['identifier'] ?? $identifier;
    }

    public function challengePending(): bool
    {
        $challenge = session()->get($this->key());
        return is_array($challenge) && $challenge['expires_at'] > time();
    }

    public function issue(string $input, string $ip): void
    {
        $phone = self::phone($input);
        if ($phone === null) {
            throw new \InvalidArgumentException('Enter a valid mobile number, e.g. 03XXXXXXXXX.');
        }

        $now = time();
        $secrets = new CustomerSecrets(config('CustomerPortal')->identityKey);
        $limiter = new CustomerRateLimiter($this->db, $secrets);
        $previous = session()->get($this->key());
        if (is_array($previous) && $previous['issued_at'] > $now - 60) {
            throw new \DomainException('Wait one minute before requesting another code.');
        }
        $limiter->consume(['portal_issue_ip' => [$ip, 10], 'portal_issue_phone' => [$phone, 3]], $now);
        session()->remove($this->key());
        $account = $this->accountForPhone($phone);
        $eligible = $account && !(int) $account['must_change_password'];
        $code = (string) random_int(100000, 999999);
        $nonce = bin2hex(random_bytes(24));

        if ($eligible) {
            try {
                $limiter->consumeOtpDelivery($phone, $now);
                (new MetaWhatsappOtp(config('Whatsapp')))->sendCode($phone, $code);
            } catch (\Throwable $error) {
                $eligible = false;
                log_message('error', 'Portal WhatsApp code delivery unavailable ({type}).', ['type' => get_class($error)]);
            }
        }
        session()->set($this->key(), [
            'phone' => $phone,
            'account_id' => $eligible ? (int) $account['id'] : null,
            'auth_version' => $eligible ? (int) $account['auth_version'] : null,
            'nonce' => $nonce,
            'digest' => $secrets->digest('portal_login:' . $this->portal, $nonce . ':' . $code),
            'issued_at' => $now,
            'expires_at' => $now + self::TTL,
            'attempts' => 0,
        ]);
    }

    public function verify(string $code, string $ip): bool
    {
        $secrets = new CustomerSecrets(config('CustomerPortal')->identityKey);
        (new CustomerRateLimiter($this->db, $secrets))->consume(['portal_verify_ip' => [$ip, 30]], time());
        $session = session();
        $challenge = $session->get($this->key());
        if (!$this->challengePending() || !preg_match('/\A[0-9]{6}\z/D', $code)) return false;

        $digest = $secrets->digest('portal_login:' . $this->portal, $challenge['nonce'] . ':' . $code);
        if (!hash_equals($challenge['digest'], $digest)) {
            $challenge['attempts']++;
            if ($challenge['attempts'] >= self::MAX_ATTEMPTS) {
                $session->remove($this->key());
            } else {
                $session->set($this->key(), $challenge);
            }
            return false;
        }
        $session->remove($this->key());
        if ($challenge['account_id'] === null) return false;
        $match = $this->accountForPhone($challenge['phone']);
        if (!$match || (int) $match['id'] !== $challenge['account_id']) return false;

        $this->db->transBegin();
        try {
            if ($this->portal === 'dealer') {
                // Credential writers lock membership before touching the linked account.
                (new DealerCredentials($this->db))->membership(
                    (int) $match['portal_agency_id'], (int) $match['agency_dealer_membership_id'], true
                );
            }
            $account = $this->accountForPhone($challenge['phone'], $challenge['account_id']);
            if (!$account || (int) $account['id'] !== $challenge['account_id'] ||
                (int) $account['auth_version'] !== $challenge['auth_version'] || (int) $account['must_change_password']) {
                $this->db->transRollback();
                return false;
            }

            $agency = $this->portal === 'agency';
            $table = $agency ? 'agency_portal_accounts' : 'agency_dealer_portal_accounts';
            $this->db->table($table)->where('id', $account['id'])->update(['last_login_at' => date('Y-m-d H:i:s')]);
            if (!$this->db->transStatus() || !$this->db->transCommit()) {
                throw new \RuntimeException('Portal sign-in transaction failed.');
            }
        } catch (\Throwable $error) {
            $this->db->transRollback();
            $this->db->resetTransStatus();
            throw $error;
        }

        if ($agency) {
            service('agencyPortalSession')->establish($account);
        } else {
            (new DealerPortalSession($this->db))->establish($account);
        }
        return true;
    }
}
