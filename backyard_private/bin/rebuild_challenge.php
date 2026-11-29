<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(403);exit;}
require_once dirname(__DIR__).'/app/sync.php';
require_once dirname(__DIR__).'/app/challenge_totals.php';
require_once dirname(__DIR__).'/app/challenge_score.php';

// Fetch authoritative history before replacing even finalized weekly results.
try{
    $locks=[];
    foreach(['sync.lock','challenge.lock'] as $name){
        $handle=fopen(dirname(__DIR__).'/'.$name,'c');
        if(!$handle||!flock($handle,LOCK_EX|LOCK_NB))throw new RuntimeException('Sync oder Challenge läuft bereits. Später erneut starten.');
        $locks[]=$handle;
    }
    $p=db();$users=$p->query("SELECT u.id,u.username,a.* FROM users u LEFT JOIN athletes a ON a.user_id=u.id WHERE u.username IN ('tim','jonas','noah') ORDER BY u.id")->fetchAll();
    if(count($users)!==3)throw new RuntimeException('Die Rückrechnung benötigt alle drei Teamkonten.');
    foreach($users as $user)if(empty($user['athlete_id']))throw new RuntimeException('Alle drei Läufer müssen mit Strava verbunden sein.');
    $utc=new DateTimeZone('UTC');$since=new DateTimeImmutable('2026-10-01 00:00:00',$utc);
    foreach($users as $user)echo syncOne($user,$since->getTimestamp()-1)."\n";
    $now=new DateTimeImmutable('now',$utc);$monday=$now->modify('monday this week')->setTime(0,0);
    $first=$since->modify('monday this week')->setTime(0,0);$rows=[];
    $select=$p->prepare('SELECT distance_m FROM activities WHERE user_id=? AND activity_date>=? AND activity_date<? AND activity_date>=? AND TIMESTAMPADD(SECOND,GREATEST(moving_seconds,0),activity_date)<=?');
    for($start=$first;$start<=$monday;$start=$start->modify('+7 days')){
        foreach($users as $user){
            $end=$start->modify('+7 days');
            $select->execute([$user['id'],$start->format('Y-m-d H:i:s'),$end->format('Y-m-d H:i:s'),$since->format('Y-m-d H:i:s'),$now->format('Y-m-d H:i:s')]);
            $distances=$select->fetchAll(PDO::FETCH_COLUMN);
            $final=$end<=$monday&&($end<$monday||$now>=$monday->modify('+2 days'));
            $rows[]=['user_id'=>(int)$user['id'],'username'=>$user['username'],'iso_year'=>(int)$start->format('o'),'iso_week'=>(int)$start->format('W'),'completed_loops'=>challengeLoops($distances),'run_count'=>count($distances),'finalized'=>(int)$final];
        }
    }
    $backupDir=dirname(__DIR__).'/backups';
    if(!is_dir($backupDir)&&!mkdir($backupDir,0700,true))throw new RuntimeException('Backup-Verzeichnis nicht erstellbar.');
    $old=$p->query('SELECT w.*,u.username FROM challenge_weekly w JOIN users u ON u.id=w.user_id')->fetchAll();
    $backup=$backupDir.'/challenge-before-'.gmdate('Ymd-His').'-'.bin2hex(random_bytes(4)).'.json';
    if(file_put_contents($backup,json_encode($old,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR),LOCK_EX)===false)throw new RuntimeException('Backup fehlgeschlagen.');
    chmod($backup,0600);
    $p->beginTransaction();
    $save=$p->prepare('INSERT INTO challenge_weekly(user_id,iso_year,iso_week,completed_loops,run_count,finalized,updated_at) VALUES(?,?,?,?,?,?,UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE completed_loops=VALUES(completed_loops),run_count=VALUES(run_count),finalized=VALUES(finalized),updated_at=UTC_TIMESTAMP()');
    foreach($rows as $row)$save->execute([$row['user_id'],$row['iso_year'],$row['iso_week'],$row['completed_loops'],$row['run_count'],$row['finalized']]);
    $p->commit();
    echo "Backup: $backup\nNeu berechnete Wochenwerte: ".count($rows)."\n";
    foreach(challengeScore($rows)['ranking'] as $runner)echo $runner['name'].': '.$runner['loops'].' Loop-Punkte + '.$runner['bonus'].' Bonus = '.$runner['points']." Punkte\n";
}catch(Throwable $e){if(isset($p)&&$p->inTransaction())$p->rollBack();fwrite(STDERR,$e->getMessage()."\n");exit(1);}
