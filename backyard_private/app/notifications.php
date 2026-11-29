<?php
declare(strict_types=1);
require_once __DIR__.'/bootstrap.php';

// Persist event keys as well as delivery state so repeated imports never send twice.
function runnerNotify(string $key,string $title,string $body,string $path,?int $runnerId=null): void {
    $p=db();$ownsTransaction=!$p->inTransaction();
    if($ownsTransaction)$p->beginTransaction();
    try{
    $q=$p->prepare('INSERT IGNORE INTO runner_notification_events(event_key,runner_id,title,body,target_path) VALUES(?,?,?,?,?)');
    $q->execute([$key,$runnerId,$title,mb_substr($body,0,500),$path]);
    if($q->rowCount()===1){
        $q=$p->prepare("INSERT IGNORE INTO runner_notification_deliveries(event_key,subscription_id)
        SELECT ?,s.id FROM push_subscriptions s JOIN users u ON u.id=s.runner_id
        WHERE u.username IN ('tim','jonas','noah') AND (? IS NULL OR s.runner_id=?)");
        $q->execute([$key,$runnerId,$runnerId]);
    }
    if($ownsTransaction)$p->commit();
    }catch(Throwable $e){if($ownsTransaction&&$p->inTransaction())$p->rollBack();throw $e;}
}

function runnerNotifyNewRuns(int $runnerId): void {
    $p=db();$q=$p->prepare("SELECT a.id,a.distance_m,u.display_name FROM activities a JOIN users u ON u.id=a.user_id
        WHERE a.user_id=? AND u.username IN ('tim','jonas','noah') AND TIMESTAMPADD(SECOND,GREATEST(a.moving_seconds,0),a.activity_date)>=(SELECT created_at FROM runner_notification_events WHERE event_key='system:enabled')
        AND TIMESTAMPADD(SECOND,GREATEST(a.moving_seconds,0),a.activity_date)<=UTC_TIMESTAMP()
        AND a.cache_updated_at>=UTC_TIMESTAMP()-INTERVAL 7 DAY");
    $q->execute([$runnerId]);
    foreach($q->fetchAll() as $run)runnerNotify('run:'.$run['id'],'Neuer Lauf im Team',$run['display_name'].' hat einen Lauf über '.number_format((float)$run['distance_m']/1000,1,',','.').' km abgeschlossen.','dashboard.php');
}
