<?php
namespace config {
    function supa_request($method, $path, $query, $body) { return $GLOBALS['rpcResult']; }
}
namespace {
    define('APP_ROOT', dirname(__DIR__));
    require APP_ROOT . '/app/services/ReportPeriod.php';
    require APP_ROOT . '/app/services/SupaClient.php';
    require APP_ROOT . '/app/services/CustomerActivitySource.php';
    require APP_ROOT . '/app/models/CustomerActivityModel.php';
    require APP_ROOT . '/app/controllers/ReportController.php';
    require APP_ROOT . '/app/controllers/CustomerActivityController.php';
    function jsonResponse($status, $body) { http_response_code($status); echo json_encode($body); }
    function check($condition, $message) { if (!$condition) throw new \RuntimeException($message); }
    foreach ([['from'=>'2026-02-30'],['from'=>[]],['mode'=>'bad'],['from'=>'2026-11-04','to'=>'2026-11-02'],['from'=>'2024-01-01','to'=>'2026-01-01']] as $query) {
        try { \App\Services\ReportPeriod::read($query); throw new \RuntimeException('Invalid filter accepted'); } catch (\InvalidArgumentException $e) {}
    }
    [$filters, $from, $to] = \App\Services\ReportPeriod::read(['from'=>'2026-11-02','to'=>'2026-11-04']);
    check($from->getTimezone()->getName()==='America/Toronto','Timezone');
    [, $singleFrom, $singleTo] = \App\Services\ReportPeriod::read(['mode'=>'day','day'=>'2026-11-03']);
    check($singleFrom==$singleTo,'Single day');
    [, $defaultFrom, $defaultTo] = \App\Services\ReportPeriod::read([]);
    check($defaultFrom->diff($defaultTo)->days===29,'30 day default');
    $GLOBALS['rpcResult']=[200,['from'=>'2026-11-02','to'=>'2026-11-04','customers'=>3,'guest_purchases'=>2,'purchases'=>7,'new_customers'=>1,'returning_customers'=>2,'daily'=>[
        ['date'=>'2026-11-02','purchases'=>3,'customers'=>1,'guest_purchases'=>1],
        ['date'=>'2026-11-03','purchases'=>0,'customers'=>0,'guest_purchases'=>0],
        ['date'=>'2026-11-04','purchases'=>4,'customers'=>2,'guest_purchases'=>1],
    ]]];
    $fixture = $GLOBALS['rpcResult'];
    $model = new \App\Models\CustomerActivityModel();
    $r=$model->activity($from,$to);
    check($r['busiest'][0]['date']==='2026-11-04','Busiest'); check($r['quietest'][0]['date']==='2026-11-03','Zero quiet day');
    $GLOBALS['rpcResult'][1]['purchases']++;
    try { $model->activity($from,$to); throw new \LogicException('Inconsistent totals accepted'); } catch (\RuntimeException $e) {}
    $GLOBALS['rpcResult']=$fixture;
    $GLOBALS['rpcResult'][1]['new_customers']=1.5;
    try { $model->activity($from,$to); throw new \LogicException('Fractional customer accepted'); } catch (\RuntimeException $e) {}
    $GLOBALS['rpcResult']=$fixture;
    foreach (['purchases','customers','guest_purchases','new_customers','returning_customers'] as $key) $GLOBALS['rpcResult'][1][$key]=0;
    foreach ($GLOBALS['rpcResult'][1]['daily'] as &$d) { $d['purchases']=0; $d['customers']=0; $d['guest_purchases']=0; } unset($d);
    $r=$model->activity($from,$to); check(count($r['busiest'])===3 && count($r['quietest'])===3,'All ties');
    $controller=new \App\Controllers\CustomerActivityController();
    $_SESSION=[]; $_GET=['from'=>'2026-11-02','to'=>'2026-11-04'];
    ob_start(); $controller->report(); $body=json_decode(ob_get_clean(),true); check(http_response_code()===403,'Anonymous denied');
    $_SESSION=['customer_id'=>1,'is_admin'=>false]; ob_start(); $controller->export(); ob_end_clean(); check(http_response_code()===403,'Customer export denied');
    $_SESSION['is_admin']=true; $_GET['from']=[]; ob_start(); $controller->report(); ob_end_clean(); check(http_response_code()===422,'Array filter returns 422');
    $_GET=['from'=>'2026-11-02','to'=>'2026-11-04'];
    $GLOBALS['rpcResult']=[503,['message'=>'private database diagnostic']];
    ob_start(); $controller->report(); $body=ob_get_clean(); check(http_response_code()===503,'Outage status'); check(!str_contains($body,'private database'),'Private diagnostics hidden');
    ob_start(); $controller->page(); $html=ob_get_clean();
    check(str_contains($html,'Your selected dates are saved.'),'Outage keeps filters and explains retry');
    check(str_contains($html,'from=2026-11-02&amp;to=2026-11-04'),'Retry preserves selected period');
    check(!str_contains($html,'Check the dates above'),'Outage does not blame date input');
    $GLOBALS['rpcResult']=$fixture; http_response_code(200);
    ob_start(); $controller->export(); $csv=ob_get_clean();
    $lines=explode("\n",trim($csv));
    check(count($lines)===4,'CSV one row per day plus header');
    check(str_getcsv($lines[2], ',', '"', '')===['2026-11-03','0','0','0'],'CSV includes zero day');
    $_GET=['from'=>'2026-11-04','to'=>'2026-11-02'];
    ob_start(); $controller->page(); $html=ob_get_clean();
    check(http_response_code()===422 && str_contains($html,'Check the dates above'),'Filter error has date guidance');
    echo "PASS: PHP filters, defaults, member/guest access, zero-day ties, safe failure responses, retry and CSV\n";
}
