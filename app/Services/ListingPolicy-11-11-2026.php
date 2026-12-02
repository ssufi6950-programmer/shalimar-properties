<?php
declare(strict_types=1);
namespace App\Services;

/** Sale/Rent identity and admin review are independent of lifecycle and ERP ownership. */
final class ListingPolicy
{
    public static function purpose($value='sale'):string
    {
        if(!is_string($value)||!in_array($value,['sale','rent'],true))throw new \InvalidArgumentException('Choose a valid listing purpose: Sale or Rent.');return $value;
    }
    public static function key(int $source,string $property,string $purpose='sale'):string
    {
        if($source<1||!preg_match('/\A[1-9][0-9]{0,17}\z/D',$property))throw new \InvalidArgumentException('A verified ERP property identity is required.');
        return $source.':'.$property.':'.self::purpose($purpose);
    }
    public static function publicSql(string $alias='l'):string
    {
        if(!preg_match('/\A[a-z][a-z0-9_]*\z/D',$alias))throw new \InvalidArgumentException('Invalid listing alias.');
        return "BINARY $alias.review_state=BINARY 'approved' AND $alias.listing_purpose IN ('sale','rent') AND $alias.status IN ('live','approved','active') AND $alias.deal IN ('available','active')";
    }
    public static function active(array $row):bool
    {
        return ($row['review_state']??null)==='approved'&&in_array($row['listing_purpose']??null,['sale','rent'],true)
            &&in_array($row['status']??null,['live','approved','active'],true)&&in_array($row['deal']??null,['available','active'],true);
    }
}
