<?php
declare(strict_types=1);

namespace App\Services;

use App\Libraries\CustomerIdentity;
use CodeIgniter\Database\BaseConnection;
use Config\Sms;
use Config\Whatsapp;
use Throwable;

/** Sends the agency's assigned dealer a template notice after the local assignment commits. */
final class AgencyDealerAssignmentWhatsapp
{
    public function __construct(
        private BaseConnection $db,
        private ?Whatsapp $settings = null,
        private ?Sms $smsSettings = null,
    ) {
        $this->settings ??= config('Whatsapp');
        $this->smsSettings ??= config('Sms');
    }

    /** @return array{status:string} */
    public function send(int $agencyId, int $listingId, int $membershipId): array
    {
        try {
            $row = (new AgencyPortalListings($this->db))->assignmentQuery($agencyId)
                ->join('portal_listing_dealer_assignments x', "x.portal_listing_id=pl.id AND x.portal_agency_id=pl.portal_agency_id AND x.erp_source_id=pl.erp_source_id AND x.agency_erp_link_id=pl.agency_erp_link_id AND x.assignment_status='active'")
                ->join('agency_dealer_memberships m', "m.id=x.agency_dealer_membership_id AND m.portal_agency_id=x.portal_agency_id AND m.erp_source_id=x.erp_source_id AND m.agency_erp_link_id=x.agency_erp_link_id AND m.membership_status='current'")
                ->join('agency_dealers d', 'd.id=m.agency_dealer_id AND d.erp_source_id=m.erp_source_id')
                ->where('pl.id', $listingId)->where('m.id', $membershipId)
                ->select('pl.id,pl.payload,pl.listing_purpose,pl.erp_property_id,d.erp_name AS dealer_name,d.erp_mobile AS dealer_mobile,ag.agency_name,al.erp_agency_id')
                ->get()->getRowArray();

            if (!$row) return $this->failed('assignment_no_longer_current');
            if (!$this->configured()) return $this->failed('whatsapp_not_configured');

            $mobile = CustomerIdentity::mobile((string) $row['dealer_mobile']);
            $recipient = (new \App\Services\JazzCustomerSms($this->smsSettings))->resolveNotificationRecipient($mobile);
            $payloadData = json_decode((string) $row['payload'], true);
            if (!is_array($payloadData)) $payloadData = [];

            $propertyNo = $this->clean($payloadData['plot_no'] ?? '', 100);
            if ($propertyNo === '') $propertyNo = 'Property ' . (string) $row['erp_property_id'];
            $reference = ListingReference::display($row);
            $property = $propertyNo . ($reference !== '' ? ' (' . $reference . ')' : '');
        $project = $this->clean($row['project_name'] ?? '', 160);
        if ($project === '') {
            $project = $this->clean($payloadData['project_name'] ?? '', 160);
        }
            if ($project === '') $project = $this->clean($payloadData['project'] ?? '', 160);
            if ($project === '') $project = $this->clean($row['project_slug'] ?? '', 160);

            $this->sendTemplate($recipient, [
                $this->clean($row['dealer_name'] ?? '', 180),
                $this->clean($row['agency_name'] ?? '', 180),
                $property,
                $project,
                $row['listing_purpose'] === 'rent' ? 'Rent' : 'Sale',
            ], $listingId);
            return ['status' => 'accepted'];
        } catch (Throwable $e) {
            log_message('error', 'Agency dealer assignment WhatsApp failed: listing={listing} type={type}.', [
                'listing' => $listingId,
                'type' => get_class($e),
            ]);
            return ['status' => 'failed'];
        }
    }

    private function configured(): bool
    {
        return $this->settings->enabled
            && $this->settings->accessToken !== ''
            && !preg_match('/[\x00-\x20\x7f]/', $this->settings->accessToken)
            && preg_match('/\A[0-9]{5,25}\z/D', $this->settings->phoneNumberId)
            && preg_match('/\Av[0-9]{1,3}\.[0-9]{1,2}\z/D', $this->settings->apiVersion)
            && preg_match('/\A[a-z0-9_]{1,512}\z/D', $this->settings->agencyDealerAssignmentTemplateName)
            && preg_match('/\A[a-z]{2,3}(?:_[A-Z]{2})?\z/D', $this->settings->agencyDealerAssignmentLanguageCode);
    }

    /** @param list<string> $variables */
    private function sendTemplate(string $recipient, array $variables, int $listingId): void
    {
        $payload = [
            'messaging_product' => 'whatsapp',
            'to' => $recipient,
            'type' => 'template',
            'template' => [
                'name' => $this->settings->agencyDealerAssignmentTemplateName,
                'language' => ['code' => $this->settings->agencyDealerAssignmentLanguageCode],
                'components' => [[
                    'type' => 'body',
                    'parameters' => array_map(static fn(string $text): array => ['type' => 'text', 'text' => $text], $variables),
                ]],
            ],
        ];
        $url = 'https://graph.facebook.com/' . $this->settings->apiVersion . '/' . $this->settings->phoneNumberId . '/messages';
        $handle = curl_init($url);
        if ($handle === false) throw new \RuntimeException('WhatsApp transport unavailable.');
        $body = '';
        curl_setopt_array($handle, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => false,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $this->settings->accessToken, 'Content-Type: application/json'],
            CURLOPT_POSTFIELDS => json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            CURLOPT_WRITEFUNCTION => static function ($curl, string $chunk) use (&$body): int {
                if (strlen($body) + strlen($chunk) > 16384) return 0;
                $body .= $chunk;
                return strlen($chunk);
            },
        ]);
        try {
            $ok = curl_exec($handle);
            $http = (int) curl_getinfo($handle, CURLINFO_HTTP_CODE);
            $errno = curl_errno($handle);
        } finally {
            curl_close($handle);
        }
        if ($ok === false || $errno !== 0 || $http >= 500) throw new \RuntimeException('WhatsApp provider result is uncertain.');
        $data = json_decode($body, true);
        if ($http < 200 || $http >= 300) {
            $code = is_array($data) && is_numeric($data['error']['code'] ?? null) ? (int) $data['error']['code'] : 0;
            log_message('error', 'Agency dealer assignment WhatsApp rejected: http_status={status} meta_code={code}.', ['status' => $http, 'code' => $code]);
            throw new \RuntimeException('WhatsApp provider rejected the notification.');
        }
        $wamid = is_array($data) ? ($data['messages'][0]['id'] ?? null) : null;
        if (!is_string($wamid) || !preg_match('/\Awamid\.[A-Za-z0-9+\/_=-]{1,252}\z/D', $wamid)) {
            throw new \RuntimeException('WhatsApp provider response was not an accepted message.');
        }
        log_message('info', 'Agency dealer assignment WhatsApp accepted: listing={listing} wamid={wamid}.', ['listing' => $listingId, 'wamid' => $wamid]);
    }

    private function failed(string $reason): array
    {
        log_message('error', 'Agency dealer assignment WhatsApp skipped: reason={reason}.', ['reason' => $reason]);
        return ['status' => 'failed'];
    }

    private function clean(mixed $value, int $limit): string
    {
        $value = is_scalar($value) ? (string) $value : '';
        return mb_substr(trim(preg_replace('/[\x00-\x20\x7f]+/u', ' ', $value) ?? ''), 0, $limit, 'UTF-8');
    }
}
