<?php
namespace config {
 function supa_request($method,$table,$query=null,$body=null) {
  $GLOBALS['queries'][]=$query;
  if ($GLOBALS['fail'] ?? false) return [503, ['message'=>'private diagnostic']];
  if (($query['select'] ?? '')==='recorded_at') return [200,[['recorded_at'=>'2026-11-28T12:00:00Z']]];
  return [200,$GLOBALS['rows']];
 }
}
namespace {
 require __DIR__.'/../app/services/SupaClient.php';
 require __DIR__.'/../app/models/BleReading.php';
 require __DIR__.'/../app/controllers/BleApiController.php';
 function jsonResponse($status,$body) { http_response_code($status);echo json_encode($body); }
 function check($condition,$why){if(!$condition) throw new \RuntimeException($why);}
 $_ENV['BLE_SENSOR_MAC']='C3:00:45:5D:A5:12';$_GET=[];
 $GLOBALS['rows']=[['id'=>1,'mac'=>'c300455da512','temperature'=>0,'humidity'=>0,'illuminance'=>0,'motion'=>false,'battery'=>0,'recorded_at'=>'2026-11-29T15:00:00Z']];
 $controller=new \App\Controllers\BleApiController();
 ob_start();$controller->latest();$data=json_decode(ob_get_clean(),true);
 check($data['reading']['temperature']===0,'Zero temperature');check($data['reading']['motion']===false,'False motion');
 check($data['last_motion_at']==='2026-11-28T12:00:00Z','Historical last motion');check($GLOBALS['queries'][0]['mac']==='eq.c300455da512','Configured sensor');
 check($GLOBALS['queries'][1]['motion']==='eq.true','Positive observations only');
 $GLOBALS['rows']=[];ob_start();$controller->latest();$data=json_decode(ob_get_clean(),true);check($data['reading']===null && $data['last_motion_at']===null,'No readings');
 $_GET=['mac'=>[]];ob_start();$controller->latest();ob_end_clean();check(http_response_code()===422,'Invalid mac');
 $_GET=[];$GLOBALS['fail']=true;ob_start();$controller->latest();$body=ob_get_clean();check(http_response_code()===500 && !str_contains($body,'private'),'Database failure');
 echo "PASS: BLE configured sensor, historical motion, null/zero values, invalid MAC, safe API errors\n";
}
