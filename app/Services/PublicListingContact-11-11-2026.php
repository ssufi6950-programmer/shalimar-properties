<?php
namespace App\Services;

use App\Libraries\CustomerIdentity;
use PDO;

/** Read-only public contacts and linked seller display name. Never reads identity secrets, ERP mobile or OTP tables. */
final class PublicListingContact
{
    public function __construct(private PDO $pdo) {}

    public static function phone($value, bool $mobileOnly = false): ?string
    {
        if (!is_string($value) || strlen($value)>100) return null;
        if ($mobileOnly) {
            try { return CustomerIdentity::mobile($value); } catch (\InvalidArgumentException $e) { return null; }
        }
        $value=trim($value);
        if (!preg_match('/\A\+?[0-9 ()-]+\z/D',$value)) return null;
        $digits=preg_replace('/[^0-9]/','',$value);
        if (preg_match('/\A0[1-9][0-9]{8,10}\z/D',$digits)) return '92'.substr($digits,1);
        if (preg_match('/\A92[1-9][0-9]{7,11}\z/D',$digits)) return $digits;
        if (str_starts_with($value,'+') && preg_match('/\A[1-9][0-9]{7,14}\z/D',$digits)) return $digits;
        return null;
    }

    public function resolve(int $id): array
    {
        $empty=['available'=>false,'identity_available'=>false,'owner_name'=>'','phone'=>'','tel'=>'','whatsapp'=>'','email'=>'','mailto'=>'','name'=>'Seller unavailable','method'=>'','badge'=>'','subtitle'=>'','target'=>'Seller','description'=>'','notice'=>'Public contact details are currently unavailable.'];
        $query=$this->pdo->prepare('SELECT l.id,l.erp_source_id,l.portal_customer_id,seller.display_name AS owner_name,l.selling_method,l.portal_agent_id,l.agent_erp_link_id,l.agent_source_id,l.portal_agency_id,l.agency_erp_link_id,l.payload FROM portal_listings l LEFT JOIN portal_customers seller ON seller.id=l.portal_customer_id JOIN erp_project_mappings m ON m.id=l.mapping_id AND m.project_slug=l.project_slug'.ErpVisibility::joins()." WHERE l.id=? AND ".ErpVisibility::mappingSql().' AND '.ListingPolicy::publicSql());
        $query->execute([$id]);$listing=$query->fetch(PDO::FETCH_ASSOC);
        if (!$listing) return $empty;
        $empty['method']=in_array($listing['selling_method'],['self_sell','shalimar_agent','authorized_agency'],true)?$listing['selling_method']:'';
        $phone=null;$email=null;$name='';$notice='Business contact details.';$identity=false;
        switch ($listing['selling_method']) {
            case 'self_sell':
                // Explicit listing public contact only. No customer-profile/booking fallback.
                $payload=json_decode($listing['payload'],true);$poster=is_array($payload['poster']??null)?$payload['poster']:[];
                $phone=self::phone($poster['phone']??null,true);$email=($poster['email_public']??null)===true?PublicContactEmail::normalize($poster['email']??null):null;$name='Property Owner';$identity=true;
                $notice='Public contact supplied by the seller; this number is not OTP verified.';
                break;
            case 'shalimar_agent':
                $query=$this->pdo->prepare(ShalimarAgents::eligibleSql('a.name,a.mobile,a.email')." AND a.id=? AND l.id=? AND l.erp_source_id=? AND EXISTS (SELECT 1 FROM erp_sources property_source WHERE property_source.id=? AND property_source.is_active=1 AND property_source.code IN ('SGC','ZALMI'))");
                $query->execute([$listing['portal_agent_id'],$listing['agent_erp_link_id'],$listing['agent_source_id'],$listing['erp_source_id']]);
                $agent=$query->fetch(PDO::FETCH_ASSOC);
                if ($agent) {$name=$agent['name'];$identity=true;$phone=self::phone($agent['mobile']);$email=PublicContactEmail::normalize($agent['email']);}
                break;
            case 'authorized_agency':
                // The central directory contact is admin-confirmed; raw ERP contact_json is never public.
                $query=$this->pdo->prepare(AgencyDirectory::eligibleSql().' AND l.id=? AND a.id=?');
                $query->execute([$listing['erp_source_id'],$listing['agency_erp_link_id'],$listing['portal_agency_id']]);
                $agency=$query->fetch(PDO::FETCH_ASSOC);
                if ($agency) {$phone=self::phone($agency['phone']);$email=PublicContactEmail::normalize($agency['email']);$name=$agency['agency_name'];$identity=true;}
                break;
        }
        if (!$identity) return $empty;
        // Public seller-name display is explicitly requested. Only use this listing's linked customer.
        $empty['owner_name']=is_string($listing['owner_name'])?trim($listing['owner_name']):'';
        [$badge,$subtitle,$target,$description]=[
            'self_sell'=>['OWNER','Property Owner','Owner','Contact the property owner directly using the provided contact details.'],
            'shalimar_agent'=>['AGENT','Shalimar Properties · Resale Agent','Agent','Contact the resale agent directly.'],
            'authorized_agency'=>['AGENCY','Shalimar Properties · Resale Agency','Agency','Contact the resale agency directly.'],
        ][$empty['method']];
        return array_replace($empty,['available'=>$phone!==null||$email!==null,'identity_available'=>true,'phone'=>$phone!==null?'+'.$phone:'','tel'=>$phone!==null?'tel:+'.$phone:'','whatsapp'=>$phone!==null?'https://wa.me/'.$phone:'','email'=>$email??'','mailto'=>$email!==null?'mailto:'.str_replace('%40','@',rawurlencode($email)):'','name'=>$name,'badge'=>$badge,'subtitle'=>$subtitle,'target'=>$target,'description'=>$description,'notice'=>$phone!==null||$email!==null?$notice:$empty['notice']]);
    }
}
