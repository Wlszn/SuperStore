<?php
namespace config {
    function supa_request($method,$path,$query=null,$body=null) {
        $GLOBALS['calls'][]=[$method,$path,$query];
        if ($method==='POST') return $GLOBALS['rpc'];
        if ($GLOBALS['databaseFail'] ?? false) return [503, []];
        if (($query['order']??'')==='id.desc') return [200,[['id'=>9]]];
        preg_match('/id.gt.(\d+)/',$query['and'],$match);
        $cursor=(int)$match[1];
        // Deliberately cap responses below the requested page size, as PostgREST can.
        $rows=array_values(array_filter($GLOBALS['rows'],fn($row)=>$row['id']>$cursor));
        return [200,array_slice($rows,0,2)];
    }
}
namespace {
    require __DIR__.'/../app/services/SupaClient.php';
    require __DIR__.'/../app/services/CustomerActivitySource.php';
    function check($ok,$why){if(!$ok)throw new \RuntimeException($why);}
    $GLOBALS['rpc']=[404,['code'=>'PGRST202']];$GLOBALS['calls']=[];
    $GLOBALS['rows']=[
        ['id'=>1,'customer_id'=>1,'purchased_at'=>'2026-11-01T04:00:00Z'],
        ['id'=>2,'customer_id'=>1,'purchased_at'=>'2026-11-02T05:00:00Z'],
        ['id'=>3,'customer_id'=>1,'purchased_at'=>'2026-11-02T16:00:00Z'],
        ['id'=>4,'customer_id'=>2,'purchased_at'=>'2026-11-04T17:00:00Z'],
        ['id'=>5,'customer_id'=>3,'purchased_at'=>'2026-11-04T05:00:00Z'],
        ['id'=>6,'customer_id'=>3,'purchased_at'=>'2026-11-04T17:00:00Z'],
        ['id'=>7,'customer_id'=>null,'purchased_at'=>'2026-11-02T17:00:00Z'],
        ['id'=>8,'customer_id'=>null,'purchased_at'=>'2026-11-04T17:00:00Z'],
        // A backdated purchase with a newer ID must still make customer 2 returning.
        ['id'=>9,'customer_id'=>2,'purchased_at'=>'2026-11-02T04:59:59Z'],
    ];
    $zone=new \DateTimeZone('America/Toronto');
    $source=new \App\Services\CustomerActivitySource();
    $r=$source->load(new \DateTimeImmutable('2026-11-02',$zone),new \DateTimeImmutable('2026-11-04',$zone));
    check($r['purchases']===7 && $r['customers']===3 && $r['guest_purchases']===2,'Real-record totals');
    check($r['new_customers']===1 && $r['returning_customers']===2,'Lifetime history and backdated IDs');
    check(array_column($r['daily'],'purchases')===[3,0,4],'Daily zero gap');
    check(count($GLOBALS['calls'])===7,'All partial pages consumed');
    $r=$source->load(new \DateTimeImmutable('2026-11-04',$zone),new \DateTimeImmutable('2026-11-04',$zone));
    check($r['new_customers']===1 && $r['returning_customers']===1,'Single-day classification');
    $GLOBALS['rpc']=[503,['message'=>'outage']];$GLOBALS['calls']=[];
    try{$source->load(new \DateTimeImmutable('2026-11-02',$zone),new \DateTimeImmutable('2026-11-04',$zone));throw new \LogicException('Outage was hidden');}catch(\RuntimeException $e){}
    check(count($GLOBALS['calls'])===1,'No fallback for errors other than missing RPC');
    $GLOBALS['rpc']=[404,['code'=>'PGRST202']];$GLOBALS['databaseFail']=true;
    try{$source->load(new \DateTimeImmutable('2026-11-02',$zone),new \DateTimeImmutable('2026-11-04',$zone));throw new \LogicException('Database failure was hidden');}catch(\RuntimeException $e){}
    echo "PASS: live-record fallback, server pagination caps, history, backdated purchases, single days, zeros and outage handling\n";
}
