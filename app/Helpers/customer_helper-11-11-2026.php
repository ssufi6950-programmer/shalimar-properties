<?php

function customer_asset(string $path): string
{
    return base_url('assets/customer/' . ltrim($path, '/'));
}

function customer_badge(string $status): string
{
    $class = strtolower(trim(preg_replace('/[^a-zA-Z0-9]+/', '-', $status), '-'));
    return '<span class="portal-badge badge-' . esc($class, 'attr') . '"><i></i>' . esc($status) . '</span>';
}

function customer_price(int $value): string
{
    return 'PKR ' . number_format($value);
}

function customer_public_url():string
{
 return \App\Libraries\PortalLinks::publicSite('index.php');
}

function customer_listing_status(array $record): array
{
    if(($record['status']??'')==='sold'||($record['deal']??'')==='sold')return ['label'=>'Sold','tone'=>'neutral','key'=>'sold'];
    if(!empty($record['customer_withdrawn']))return ['label'=>'Withdrawn','tone'=>'amber','key'=>'withdrawn'];
    if(\App\Services\ListingLifecycle::active($record))return ['label'=>'Active','tone'=>'green','key'=>'active'];
    $status=$record['status']??'';
    if(!in_array($status,['unlisted','cancelled','removed','rejected'],true)){
        $review=$record['review_state']??'under_review';
        if(in_array($review,['under_review','rejected','needs_changes'],true))return ['label'=>['under_review'=>'Under Review','rejected'=>'Rejected','needs_changes'=>'Needs Changes'][$review],'tone'=>$review==='rejected'?'red':'amber','key'=>$review];
    }
    return ['label'=>['unlisted'=>'Unpublished by admin','cancelled'=>'Cancelled','rejected'=>'Rejected','removed'=>'Removed'][$status]??ucfirst($status?:'Not recorded'),'tone'=>in_array($status,['rejected','unlisted'],true)?'red':'neutral','key'=>$status];
}

function customer_listing_purpose(array $record):string
{
    return ($record['listing_purpose']??'sale')==='rent'?'For Rent':'For Sale';
}

function customer_selling_method(array $record): string
{
    return ['self_sell'=>($record['listing_purpose']??'sale')==='rent'?'Direct Owner':'Self Sell','shalimar_agent'=>'Shalimar Agent','authorized_agency'=>'Authorized Agency'][$record['selling_method']??'']??'Not recorded';
}

function customer_date($value): string
{
    if(!is_string($value)||trim($value)==='')return 'Not recorded';
    try{return (new DateTimeImmutable($value,new DateTimeZone(config('App')->appTimezone)))->format('d M Y, g:i A');}
    catch(Throwable $e){return 'Not recorded';}
}
