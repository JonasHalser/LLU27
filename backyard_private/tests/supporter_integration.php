<?php
declare(strict_types=1);
// CLI only, CI only, hard-coded disposable DB; never run against the private live .env.
if(PHP_SAPI!=='cli'||getenv('GITHUB_ACTIONS')!=='true') exit("Only available in disposable CI environment.\n");
$private=dirname(__DIR__); $env=$private.'/.env';
if(is_file($env)) throw new RuntimeException('Refusing to overwrite an existing configuration.');
file_put_contents($env,"DB_HOST=127.0.0.1\nDB_NAME=llu27_test\nDB_USER=root\nDB_PASS=test-only-password\nAPP_URL=http://127.0.0.1:8765/backyard\nTOKEN_KEY=".base64_encode(random_bytes(32))."\n");
register_shutdown_function(static function()use($env){unlink($env);});
require_once $private.'/app/supporter.php';
require_once $private.'/app/weekly_goals.php';
require_once $private.'/app/missions.php';
require_once $private.'/app/jokers.php';
$p=db(); if($p->query('SELECT DATABASE()')->fetchColumn()!=='llu27_test') throw new RuntimeException('Unsafe database.');
$checks=0;
$p->exec("UPDATE runner_notification_events SET created_at=UTC_TIMESTAMP()-INTERVAL 1 DAY WHERE event_key='system:enabled'");
function test(bool $ok,string $label): void {global $checks; if(!$ok) throw new RuntimeException('FAIL: '.$label); $checks++;}
foreach(['tim','jonas','noah'] as $name) $p->prepare('INSERT INTO users(username,display_name,password_hash,start_date) VALUES(?,?,?,?)')->execute([$name,ucfirst($name),password_hash('runner-password',PASSWORD_DEFAULT),'2026-01-01']);
// Keep the fixture compatible with both older and current base schemas.
$shareColumn=$p->prepare("SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='users' AND COLUMN_NAME='share_team_hr'");
$shareColumn->execute();
if((int)$shareColumn->fetchColumn()===0) $p->exec('ALTER TABLE users ADD COLUMN share_team_hr TINYINT NOT NULL DEFAULT 0');
$p->prepare('INSERT INTO supporters(username,display_name,password_hash) VALUES(?,?,?)')->execute(['support_test','Test Supporter',password_hash('support-password',PASSWORD_DEFAULT)]); $sid=(int)$p->lastInsertId();
try { $p->prepare('INSERT INTO supporters(username,display_name,password_hash) VALUES(?,?,?)')->execute(['SUPPORT_TEST','duplicate','hash']); test(false,'unique username'); } catch(PDOException $e) { test($e->getCode()==='23000','case insensitive unique username'); }
test((int)$p->query('SELECT COUNT(*) FROM users')->fetchColumn()===3,'supporter never becomes runner');
$team=supporterTeam(); $runner=(int)$team[0]['id'];
supporterCheer($sid,$runner,'ONE MORE LOOP! <script>');
test((int)$p->query('SELECT COUNT(*) FROM supporter_cheers')->fetchColumn()===1,'cheer saved');
test((int)$p->query('SELECT COUNT(*) FROM supporter_push_jobs')->fetchColumn()===1,'push queued');
try { supporterCheer($sid,$runner,'Spam'); test(false,'cooldown'); } catch(RuntimeException $e) { test(true,'cooldown'); }
test((int)$p->query('SELECT COUNT(*) FROM supporter_cheers')->fetchColumn()===1,'spam not saved');
try { supporterCheer($sid,99999,'Invalid'); test(false,'invalid recipient'); } catch(RuntimeException $e) { test(true,'invalid recipient'); }
$q=$p->prepare('INSERT INTO challenge_weekly(user_id,iso_year,iso_week,completed_loops,run_count,finalized,updated_at) VALUES(?,2026,40,?,1,1,UTC_TIMESTAMP())');
foreach($team as $i=>$r) $q->execute([$r['id'],$i===2?2:4]);
$score=supporterScore(); test(count($score['history'][0]['winners'])===2,'DB finalized tie');
$p->prepare('INSERT INTO supporter_tips(supporter_id,iso_year,iso_week,runner_id) VALUES(?,2026,40,?)')->execute([$sid,$runner]);
$p->prepare('INSERT INTO supporter_tips(supporter_id,iso_year,iso_week,runner_id) VALUES(?,2026,40,?) ON DUPLICATE KEY UPDATE runner_id=VALUES(runner_id)')->execute([$sid,$team[1]['id']]);
test((int)$p->query('SELECT COUNT(*) FROM supporter_tips')->fetchColumn()===1,'one prediction per week');
supporterLimit('test',1,30);
try {supporterLimit('test',1,30);test(false,'rate limit');}catch(RuntimeException $e){test(true,'rate limit');}
// Match Hostinger: public_html/backyard and backyard_private are siblings.
// Serving the repository's backyard directory directly breaks the production
// dirname(__DIR__, N) includes. Copy public files: symlinking them would cause
// PHP's __DIR__ to resolve back to the incompatible repository layout.
$fixture=sys_get_temp_dir().'/llu27-http-'.bin2hex(random_bytes(8));
$documentRoot=$fixture.'/public_html'; $web=$documentRoot.'/backyard';
mkdir($web,0700,true);
if(!symlink($private,$fixture.'/backyard_private')) throw new RuntimeException('Cannot link private test application.');
$source=dirname($private).'/backyard';
$iterator=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($source,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::SELF_FIRST);
foreach($iterator as $item) {
    $destination=$web.'/'.substr($item->getPathname(),strlen($source)+1);
    if($item->isDir()) mkdir($destination,0700,true);
    elseif(!copy($item->getPathname(),$destination)) throw new RuntimeException('Cannot copy public test file.');
}
$serverLog=$fixture.'/http.log';
$process=proc_open([PHP_BINARY,'-S','127.0.0.1:8765','-t',$documentRoot],[['pipe','r'],['file',$serverLog,'a'],['file',$serverLog,'a']],$pipes);
if(!is_resource($process)) throw new RuntimeException('HTTP server failed.');
register_shutdown_function(static function()use($process){proc_terminate($process);proc_close($process);});
$cookies=[];
function request(string $path,?array $data=null,string $jar='supporter'): array {
    global $cookies,$serverLog; $ch=curl_init('http://127.0.0.1:8765/backyard/'.$path); $headers=[];
    // Secure cookies cannot travel over HTTP; replay only in this local harness to test sessions.
    $cookie=implode('; ',array_map(static fn($k,$v)=>$k.'='.$v,array_keys($cookies[$jar]??[]),array_values($cookies[$jar]??[])));
    curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_CONNECTTIMEOUT=>3,CURLOPT_TIMEOUT=>15,CURLOPT_COOKIE=>$cookie,CURLOPT_HEADERFUNCTION=>static function($ch,$line)use(&$headers,$jar){global $cookies;$headers[]=$line;if(preg_match('/^Set-Cookie:\s*([^=]+)=([^;]*)/i',$line,$m))$cookies[$jar][$m[1]]=$m[2];return strlen($line);}]);
    if($data!==null) {curl_setopt($ch,CURLOPT_POST,true);curl_setopt($ch,CURLOPT_POSTFIELDS,http_build_query($data));}
    $body=curl_exec($ch);$status=curl_getinfo($ch,CURLINFO_HTTP_CODE);$error=curl_error($ch);curl_close($ch);
    if($body===false || $status>=500) throw new RuntimeException('HTTP request failed: '.$path.' status='.$status.' curl='.$error."\n".(is_file($serverLog)?file_get_contents($serverLog):'No server log available.'));
    return [$status,(string)$body,$headers];
}
function token(string $body): string { if(!preg_match('/name="csrf" value="([a-f0-9]+)"/',$body,$m))throw new RuntimeException('CSRF missing');return $m[1]; }
$ready=false;
for($i=0;$i<30;$i++){ $socket=@fsockopen('127.0.0.1',8765);if($socket){fclose($socket);$ready=true;break;}usleep(100000); }
if(!$ready) throw new RuntimeException('HTTP server did not start: '.(is_file($serverLog)?file_get_contents($serverLog):'No server log available.'));
[$status,$body]=request('supporter/register.php');test($status===200,'registration form');$csrf=token($body);
[$status,$registrationBody]=request('supporter/register.php',['csrf'=>$csrf,'username'=>'new_support','display_name'=>'New','password'=>'new-password-123','confirm'=>'new-password-123']);test($status===302,'registration succeeds (HTTP '.$status.'): '.substr(trim(strip_tags($registrationBody)),0,300));
$coinQuery=$p->prepare('SELECT coin_balance FROM supporters WHERE username=?');$coinQuery->execute(['new_support']);test((int)$coinQuery->fetchColumn()===100,'registration grants 100 coins');
[$status,$body]=request('supporter/register.php',['csrf'=>$csrf,'username'=>'new_support','password'=>'new-password-123','confirm'=>'new-password-123']);test($status===200&&str_contains($body,'bereits vergeben'),'duplicate registration');
[$status,$body]=request('supporter/login.php');$csrf=token($body);
[$status,$body]=request('supporter/login.php',['csrf'=>$csrf,'username'=>'new_support','password'=>'wrong']);test($status===200&&str_contains($body,'Passwort falsch'),'wrong password');
$old=$cookies['supporter']['llu27_supporter_session'];
[$status]=request('supporter/login.php',['csrf'=>$csrf,'username'=>'new_support','password'=>'new-password-123','remember'=>1]);test($status===302,'login succeeds');
test($old!==$cookies['supporter']['llu27_supporter_session'],'session rotation');
test(isset($cookies['supporter']['llu27_supporter_remember']),'remember issued');
[$status,$body]=request('supporter/index.php');test($status===200&&str_contains($body,'Anfeuern')&&str_contains($body,'supporter/cheers.php'),'authenticated dashboard links to cheering page');
[$status,$body]=request('supporter/cheers.php');test($status===200&&str_contains($body,'Team anfeuern')&&str_contains($body,'Letzte Anfeuerungen'),'supporter cheering page');
[$status,$body]=request('supporter/profile.php');test($status===200&&str_contains($body,'Push-Benachrichtigungen'),'supporter profile and push partial');
[$status,$missionPage]=request('supporter/missions.php');test($status===200&&str_contains($missionPage,'Missionen vergeben')&&str_contains($missionPage,'value="exclusive"'),'supporter mission form');
$sub=$p->prepare('INSERT INTO push_subscriptions(runner_id,endpoint_hash,subscription) VALUES(?,?,?)');
foreach($team as $member)$sub->execute([$member['id'],hash('sha256','fixture-'.$member['id']),enc('{}')]);
$p->prepare('INSERT INTO push_subscriptions(supporter_id,endpoint_hash,subscription) VALUES(?,?,?)')->execute([$sid,hash('sha256','supporter-fixture'),enc('{}')]);
$missionCsrf=token($missionPage);$missionDeadline=(new DateTimeImmutable('+3 days',new DateTimeZone('Europe/Berlin')))->setTime(23,0)->format('Y-m-d\TH:i');
[$status]=request('supporter/missions.php',['csrf'=>$missionCsrf,'action'=>'create','title'=>'20 Kilometer exklusiv','description'=>'Nur der erste Läufer darf starten.','unit'=>'km','target_value'=>'20','points'=>'3','acceptance_mode'=>'exclusive','deadline_at'=>$missionDeadline]);test($status===302,'exclusive mission created');
[$status,$missionPage]=request('supporter/missions.php');$missionCsrf=token($missionPage);
[$status]=request('supporter/missions.php',['csrf'=>$missionCsrf,'action'=>'create','title'=>'Ein Loop für alle','description'=>'Jeder darf diese Mission annehmen.','unit'=>'loops','target_value'=>'1','points'=>'2','acceptance_mode'=>'all','deadline_at'=>$missionDeadline]);test($status===302,'open mission created');
[$status,$missionPage]=request('supporter/missions.php');$missionCsrf=token($missionPage);
[$status]=request('supporter/missions.php',['csrf'=>$missionCsrf,'action'=>'create','title'=>'60 Minuten laufen','description'=>'Bewegungszeit sammeln.','unit'=>'minutes','target_value'=>'60','points'=>'1','acceptance_mode'=>'all','deadline_at'=>$missionDeadline]);test($status===302,'time mission created');
test((int)$p->query('SELECT COUNT(*) FROM supporter_missions')->fetchColumn()===3,'missions persisted');
test((int)$p->query("SELECT COUNT(*) FROM runner_notification_deliveries WHERE event_key LIKE 'mission:%'")->fetchColumn()===9,'mission notifications target three runner devices only');
[$status,$body]=request('supporter/index.php');test($status===200&&!str_contains($body,'20 Kilometer exklusiv'),'supporter dashboard has no mission content');
[$status]=request('dashboard.php');test($status===302,'supporter denied runner dashboard');
[$status,$body]=request('index.php'); $runnerCsrf=token($body);
[$status]=request('index.php',['csrf'=>$runnerCsrf,'username'=>'tim','password'=>'runner-password']);test($status===302,'runner login while supporter logged in');
[$status,$body]=request('dashboard.php');
test($status===200&&substr_count(strtolower($body),'<!doctype html>')===1&&str_contains($body,'Letzte Läufe im Team'),'runner dashboard renders completely');
test(str_contains($body,'href="weekly-goals.php"')&&!str_contains($body,'value="weekly_goal_save"')&&!str_contains($body,'value="team_goal_save"')&&!str_contains($body,'Wochenziele konfigurieren'),'dashboard weekly goals are read only');
test(str_contains($body,'href="competition.php"')&&!str_contains($body,'20 Kilometer exklusiv')&&!str_contains($body,'value="accept"'),'runner dashboard links to combined competition page only');
[$status,$goalPage]=request('weekly-goals.php');
test($status===200,'weekly goal settings page');
$period=weeklyGoalPeriod();$future=weeklyGoalPeriod($period['start']->modify('+7 days'));$futurePath='weekly-goals.php?week='.$future['start']->format('o-\WW');
[$status,$goalPage]=request($futurePath);$goalCsrf=token($goalPage);
test(str_contains($goalPage,'value="weekly_goal_save"')&&str_contains($goalPage,'value="team_goal_save"'),'future weekly goal settings available');
[$status]=request($futurePath,['csrf'=>$goalCsrf,'action'=>'weekly_goal_save','goal_unit'=>'hours','goal_value'=>'3.5']);test($status===302,'future weekly goal saved');
if(!weeklyGoalEditable($period)){
    [$status,$lockedPage]=request('weekly-goals.php',['csrf'=>$goalCsrf,'action'=>'weekly_goal_save','goal_unit'=>'km','goal_value'=>'1']);
    test($status===200&&str_contains($lockedPage,'ab Dienstag'),'current weekly goal rejects late edits');
}
// Seed current-week fixtures directly: production edits are closed after Monday.
$seed=$p->prepare('INSERT INTO weekly_goals(user_id,iso_year,iso_week,unit,target_value,updated_at) VALUES(?,?,?,?,?,UTC_TIMESTAMP())');
$seed->execute([$runner,$period['year'],$period['week'],'hours',3.5]);
$seed->execute([(int)$team[1]['id'],$period['year'],$period['week'],'loops',4]);
test((int)$p->query('SELECT COUNT(*) FROM weekly_goals')->fetchColumn()===3,'current and future weekly goals persisted');
$newSupporter=(int)$p->query("SELECT id FROM supporters WHERE username='new_support'")->fetchColumn();
[$status,$jokerPage]=request('supporter/jokers.php');test($status===200&&str_contains($jokerPage,'Punkte unter Druck')&&str_contains($jokerPage,'value="weekly_boost"'),'supporter joker form');$jokerCsrf=token($jokerPage);
[$status]=request('supporter/jokers.php',['csrf'=>$jokerCsrf,'action'=>'create','runner_id'=>$team[1]['id'],'joker_type'=>'weekly_boost']);test($status===302,'monthly weekly goal joker created');
test((float)$p->query('SELECT target_value FROM weekly_goals WHERE user_id='.(int)$team[1]['id'].' AND iso_year='.$period['year'].' AND iso_week='.$period['week'])->fetchColumn()===5.0,'weekly goal joker raises target and rounds loops up');
test((int)$p->query("SELECT COUNT(*) FROM runner_notification_deliveries WHERE event_key LIKE 'joker:%'")->fetchColumn()===3,'joker notification reaches all subscribed runners');
[$status,$duplicateJoker]=request('supporter/jokers.php',['csrf'=>$jokerCsrf,'action'=>'create','runner_id'=>$runner,'joker_type'=>'next_run_150']);test($status===200&&str_contains($duplicateJoker,'bereits eingesetzt'),'one joker per supporter and month');
try{jokerAssertWeeklyGoalEditable((int)$team[1]['id'],$period);test(false,'boosted weekly goal locked');}catch(RuntimeException $e){test(true,'boosted weekly goal locked');}
$p->prepare('INSERT INTO activities(id,user_id,name,activity_date,distance_m,moving_seconds,elevation_m,cache_updated_at) VALUES(?,?,?,?,?,?,0,UTC_TIMESTAMP())')->execute([99001,$runner,'Goal test',$period['start']->modify('+1 day')->format('Y-m-d H:i:s'),12000,14400]);
[$status,$body]=request('dashboard.php');test($status===200&&str_contains($body,'Wochenziele im Team')&&str_contains($body,'3,5 Std.')&&str_contains($body,'5 Loops'),'boosted weekly goal visible');
test((bool)$p->query('SELECT achieved_at FROM weekly_goals WHERE user_id='.$runner.' AND iso_year='.$period['year'].' AND iso_week='.$period['week'])->fetchColumn(),'weekly goal achievement persisted');
$history=$p->prepare('INSERT INTO weekly_goals(user_id,iso_year,iso_week,unit,target_value,progress_value,achieved_at,updated_at) VALUES(?,?,?,?,?,?,UTC_TIMESTAMP(),UTC_TIMESTAMP())');
foreach([-1,-2] as $offset){$past=weeklyGoalPeriod($period['start']->modify($offset.' week'));$history->execute([$runner,$past['year'],$past['week'],'km',10,10]);}
[$status,$body]=request('dashboard.php');test($status===200&&str_contains($body,'3 Wochen in Folge'),'weekly goal streak visible');
[$status,$goalPage]=request('weekly-goals.php');$teamCsrf=token($goalPage);
[$status]=request($futurePath,['csrf'=>$teamCsrf,'action'=>'team_goal_save','goal_unit'=>'km','goal_value'=>'100']);test($status===302,'future team goal saved');
$p->prepare('INSERT INTO team_weekly_goals(iso_year,iso_week,unit,target_value,updated_at) VALUES(?,?,\'km\',100,UTC_TIMESTAMP())')->execute([$period['year'],$period['week']]);
test((int)$p->query('SELECT COUNT(*) FROM team_weekly_goals')->fetchColumn()===2,'team goals persisted');
[$status,$body]=request('dashboard.php');test($status===200&&str_contains($body,'GEMEINSAME MISSION')&&str_contains($body,'100,0 km'),'team goal visible');
test((float)$p->query('SELECT MAX(progress_value) FROM team_weekly_goals')->fetchColumn()===12.0,'team goal progress persisted');
[$status,$missionPage]=request('competition.php');test($status===200&&str_contains($missionPage,'20 Kilometer exklusiv')&&str_contains($missionPage,'Ein Loop für alle'),'combined runner competition page');$runnerMissionCsrf=token($missionPage);
$exclusiveMission=(int)$p->query("SELECT id FROM supporter_missions WHERE title='20 Kilometer exklusiv'")->fetchColumn();
$openMission=(int)$p->query("SELECT id FROM supporter_missions WHERE title='Ein Loop für alle'")->fetchColumn();
$timeMission=(int)$p->query("SELECT id FROM supporter_missions WHERE title='60 Minuten laufen'")->fetchColumn();
[$status]=request('competition.php',['csrf'=>$runnerMissionCsrf,'action'=>'accept','mission_id'=>$exclusiveMission]);test($status===302,'runner accepts exclusive mission');
[$status]=request('competition.php',['csrf'=>$runnerMissionCsrf,'action'=>'accept','mission_id'=>$openMission]);test($status===302,'runner accepts open mission');
[$status]=request('competition.php',['csrf'=>$runnerMissionCsrf,'action'=>'accept','mission_id'=>$timeMission]);test($status===302,'runner accepts time mission');
[$status,$runner2Login]=request('index.php',null,'runner2');$runner2Csrf=token($runner2Login);
[$status]=request('index.php',['csrf'=>$runner2Csrf,'username'=>'jonas','password'=>'runner-password'], 'runner2');test($status===302,'second runner login');
[$status,$runner2Goals]=request('weekly-goals.php',null,'runner2');test($status===200&&str_contains($runner2Goals,'bis zum Ende dieser Woche gesperrt')&&!str_contains($runner2Goals,'value="weekly_goal_save"'),'joker locks runner weekly goal settings');
[$status,$runner2Missions]=request('competition.php',null,'runner2');$runner2Csrf=token($runner2Missions);
[$status,$blocked]=request('competition.php',['csrf'=>$runner2Csrf,'action'=>'accept','mission_id'=>$exclusiveMission],'runner2');test($status===200&&str_contains($blocked,'bereits von einem anderen Läufer angenommen'),'exclusive mission blocks second runner');
[$status]=request('competition.php',['csrf'=>$runner2Csrf,'action'=>'accept','mission_id'=>$openMission],'runner2');test($status===302,'second runner accepts open mission');
$p->exec('UPDATE supporter_mission_entries SET accepted_at=UTC_TIMESTAMP()-INTERVAL 3 HOUR');
$p->prepare('INSERT INTO activities(id,user_id,name,activity_date,distance_m,moving_seconds,elevation_m,cache_updated_at) VALUES(?,?,?,UTC_TIMESTAMP()-INTERVAL 2 HOUR,?,?,0,UTC_TIMESTAMP())')->execute([99002,$runner,'Mission test',21000,7200]);
$p->prepare('INSERT INTO activities(id,user_id,name,activity_date,distance_m,moving_seconds,elevation_m,cache_updated_at) VALUES(?,?,?,UTC_TIMESTAMP()-INTERVAL 1 HOUR,?,?,0,UTC_TIMESTAMP())')->execute([99003,(int)$team[1]['id'],'Open mission test',7000,3000]);
$p->prepare('INSERT INTO activities(id,user_id,name,activity_date,distance_m,moving_seconds,elevation_m,cache_updated_at) VALUES(?,?,?,UTC_TIMESTAMP()+INTERVAL 1 HOUR,?,?,0,UTC_TIMESTAMP())')->execute([99004,$runner,'Future mission test',50000,60]);
runnerNotifyNewRuns($runner);runnerNotifyNewRuns($runner);
test((int)$p->query("SELECT COUNT(*) FROM runner_notification_events WHERE event_key='run:99002'")->fetchColumn()===1,'run event deduplicated across syncs');
test((int)$p->query("SELECT COUNT(*) FROM runner_notification_deliveries WHERE event_key='run:99002'")->fetchColumn()===3,'new run notifies all runner devices');
test((int)$p->query("SELECT COUNT(*) FROM runner_notification_events WHERE event_key='run:99004'")->fetchColumn()===0,'future unfinished run does not notify');
$p->prepare("UPDATE supporter_jokers SET deadline_at=UTC_TIMESTAMP()-INTERVAL 1 MINUTE WHERE supporter_id=? AND joker_type='weekly_boost'")->execute([$newSupporter]);
jokerRefreshAll();
test($p->query("SELECT status FROM supporter_jokers WHERE supporter_id=$newSupporter")->fetchColumn()==='failed','expired weekly joker fails');
jokerCreate($sid,$runner,'run_30h');
$p->prepare("UPDATE supporter_jokers SET issued_at=UTC_TIMESTAMP()-INTERVAL 3 HOUR,deadline_at=UTC_TIMESTAMP()-INTERVAL 1 MINUTE WHERE supporter_id=? AND joker_type='run_30h'")->execute([$sid]);
$p->prepare('INSERT INTO supporters(username,display_name,password_hash) VALUES(?,?,?)')->execute(['joker_next','Next Joker',password_hash('support-password',PASSWORD_DEFAULT)]);$nextJokerSupporter=(int)$p->lastInsertId();
jokerCreate($nextJokerSupporter,$runner,'next_run_150');
$p->prepare("UPDATE supporter_jokers SET issued_at=UTC_TIMESTAMP()-INTERVAL 3 HOUR WHERE supporter_id=? AND joker_type='next_run_150'")->execute([$nextJokerSupporter]);
jokerRefreshAll();
test($p->query("SELECT status FROM supporter_jokers WHERE supporter_id=$sid")->fetchColumn()==='succeeded','thirty hour joker succeeds with qualifying run');
test((int)$p->query("SELECT TIMESTAMPDIFF(SECOND,issued_at,deadline_at) FROM supporter_jokers WHERE supporter_id=$sid")->fetchColumn()===108000,'shortened active joker repaired before expiry evaluation');
test($p->query("SELECT status FROM supporter_jokers WHERE supporter_id=$nextJokerSupporter")->fetchColumn()==='failed','next run joker fails on short next run');
[$status,$runnerCompetition]=request('competition.php');test($status===200&&str_contains($runnerCompetition,'Joker für dich')&&str_contains($runnerCompetition,'Joker nicht geschafft'),'combined page shows joker results');
test(str_contains($runnerCompetition,'Geschafft · +3 Punkte'),'exclusive mission completed');
[$status,$runner2Competition]=request('competition.php',null,'runner2');test($status===200&&str_contains($runner2Competition,'Geschafft · +2 Punkte'),'open mission completed independently');
$futureCredit=$p->prepare('SELECT COUNT(*) FROM supporter_mission_activities WHERE activity_id=?');$futureCredit->execute([99004]);test((int)$futureCredit->fetchColumn()===0,'future activity not credited');
$missionEntries=$p->query('SELECT m.title,u.username,e.progress_value,e.completed_at FROM supporter_mission_entries e JOIN supporter_missions m ON m.id=e.mission_id JOIN users u ON u.id=e.runner_id ORDER BY m.id,u.id')->fetchAll();
test(count(array_filter($missionEntries,static fn($entry)=>$entry['completed_at']!==null))===4,'mission completions persisted: '.json_encode($missionEntries,JSON_UNESCAPED_UNICODE));
$missionPoints=missionPointsBoard();$pointsByRunner=array_column($missionPoints,'points','username');test((int)$pointsByRunner['tim']===3&&(int)$pointsByRunner['jonas']===-1,'joker penalties deducted from mission points');
[$status,$missionPage]=request('supporter/missions.php');$missionCsrf=token($missionPage);
[$status,$missionPage]=request('supporter/missions.php',['csrf'=>$missionCsrf,'action'=>'cancel','mission_id'=>$exclusiveMission]);test($status===200&&str_contains($missionPage,'nicht mehr abgesagt'),'completed mission cannot be cancelled');
[$status,, $challengeHeaders]=request('challenge.php');test($status===302&&str_contains(implode('', $challengeHeaders),'competition.php#challenge'),'legacy challenge route redirects to combined competition page');
[$status]=request('performance.php');test($status===200,'runner performance');
[$status,$body]=request('supporter/index.php');test($status===200&&str_contains($body,'Hallo New'),'supporter session independent');
test(isset($cookies['supporter']['backyard_session'])&&isset($cookies['supporter']['llu27_supporter_session']),'separate session cookies');
[$status,$body]=request('supporter/cheers.php',['csrf'=>'bad','action'=>'cheer','runner'=>$runner,'message'=>'no']);test(str_contains($body,'Formularanfrage'),'CSRF protection');
$remember=$cookies['supporter']['llu27_supporter_remember'];
$cookies['restore']=['llu27_supporter_remember'=>$remember];
[$status]=request('supporter/index.php',null,'restore');test($status===200,'remember restoration');
test(($cookies['restore']['llu27_supporter_remember']??'')!==$remember,'remember rotation');
[$status,$body]=request('supporter/logout.php');$csrf=token($body);$remember=$cookies['supporter']['llu27_supporter_remember'];
[$status]=request('supporter/logout.php',['csrf'=>$csrf]);test($status===302,'logout');
$cookies['replay']=['llu27_supporter_remember'=>$remember];[$status]=request('supporter/index.php',null,'replay');test($status===302,'remember revoked');
require __DIR__.'/password_reset_integration.php';
$p->prepare('DELETE FROM supporters WHERE id=?')->execute([$sid]);
test((int)$p->query('SELECT COUNT(*) FROM supporter_tips')->fetchColumn()===0,'tips cascade');
test((int)$p->query('SELECT COUNT(*) FROM users')->fetchColumn()===3,'runner accounts preserved');
echo "OK: $checks integration checks\n";
