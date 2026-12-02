<?php
namespace App\Controllers\Customer;
abstract class PortalController extends \App\Controllers\BaseController
{
 protected $helpers=['url','form','customer'];
 protected function renderPortal(string $view,array $data=[]):string
 {
  $user=service('customerSession')->user();$customer=['name'=>'Property owner','initials'=>'SP','masked_mobile'=>'','id'=>null];$sources=[];
  if($user){$secret=new \App\Libraries\CustomerSecrets(config('CustomerPortal')->identityKey);$mobile=$secret->decrypt($user['verified_mobile'])['mobile'];$parts=preg_split('/\s+/',trim($user['display_name']));$customer=['name'=>$user['display_name'],'initials'=>mb_strtoupper(mb_substr($parts[0]??'P',0,1).mb_substr($parts[1]??'',0,1)),'masked_mobile'=>\App\Libraries\CustomerIdentity::mask($mobile),'id'=>(int)$user['id']];foreach(service('customerOtp')->links((int)$user['id'])as$link)$sources[]=['id'=>$link['id'],'source_id'=>$link['erp_source_id'],'name'=>$link['source_name'],'code'=>$link['source_code']];}
  return view('customer/'.$view,array_merge(['customer'=>$customer,'sources'=>$sources,'properties'=>[],'listings'=>[],'agents'=>[],'agencies'=>[],'activity'=>[],'pageTitle'=>'Your property, your possibilities','activeNav'=>'','authPage'=>false,'liveMode'=>true,'sourceWarnings'=>session()->get('customer_source_warnings')??[]],$data));
 }
 protected function input():array{$type=$this->request->getHeaderLine('Content-Type');if(str_contains($type,'application/json')){try{$value=$this->request->getJSON(true);return is_array($value)?$value:[];}catch(\Throwable $e){throw new \InvalidArgumentException('Send a valid request.');}}return $this->request->getPost();}
 protected function json(array $data,int $status=200){return $this->response->setStatusCode($status)->setHeader('Cache-Control','no-store, private')->setJSON($data+['csrf'=>['name'=>csrf_token(),'hash'=>csrf_hash()]]);}
 protected function action(callable $callback)
 {
  try{return $callback();}catch(\App\Exceptions\CustomerFlowException $e){return $this->json(['message'=>$e->getMessage(),'code'=>$e->reason],$e->httpStatus);}catch(\InvalidArgumentException $e){return $this->json(['message'=>$e->getMessage()],422);}catch(\Throwable $e){log_message('error','Customer operation unavailable ({exception_type}) at {origin_file}:{origin_line}.',['exception_type'=>get_class($e),'origin_file'=>basename($e->getFile()),'origin_line'=>$e->getLine()]);return $this->json(['message'=>'This service is temporarily unavailable. Please try again later.'],503);}
 }
 protected function currentProperty(string $reference,string $purpose='sale'):array
 {
  $purpose=\App\Services\ListingPolicy::purpose($purpose);$pointer=service('customerSession')->resolve($reference);if(!$pointer)throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
  $user=service('customerSession')->user();$links=service('customerOtp')->links((int)$user['id']);
  try{$property=service('customerPortfolio')->find($links,$pointer['source'],$pointer['customer'],$pointer['property'],null,$purpose);}catch(\Throwable $e){throw new \App\Exceptions\CustomerFlowException(503,'Current ownership could not be checked. Please try again shortly.','ownership_unavailable');}
  if(!$property)throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();$property['id']=$reference;return $property;
 }
}
