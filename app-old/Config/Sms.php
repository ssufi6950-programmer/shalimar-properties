<?php
namespace Config;
class Sms extends \CodeIgniter\Config\BaseConfig
{
 public bool $enabled=false;
 public string $gatewayURL='https://www.jaageer.com/jazz-sms-api.php';
 public string $gatewayKey='';
 public string $phoneFormat='national';
 public bool $testMode=false;
 public string $testRecipient='';
 public array $testAllowedNetworks=[];
 public function __construct()
 {
  parent::__construct();$raw=env('sms.testAllowedNetworks');
  if($raw!==null){$networks=json_decode((string)$raw,true);$this->testAllowedNetworks=is_array($networks)&&array_is_list($networks)?$networks:[];}
 }
}
