<?php
declare(strict_types=1);
require_once __DIR__.'/partials/private-path.php';

require_once lluPrivatePath('app/bootstrap.php');
require_once lluPrivatePath('app/weekly_goals.php');
require_once lluPrivatePath('app/jokers.php');
$u=requireUser();
$goalPeriod=weeklyGoalPeriod();
try{$goalPeriod=weeklyGoalSelectedPeriod((string)($_GET['week']??''));}catch(RuntimeException $e){http_response_code(400);exit(h($e->getMessage()));}
$err='';$weeklyGoalLocked=false;

if($_SERVER['REQUEST_METHOD']==='POST') try {
    verifyCsrf();
    $action=(string)($_POST['action']??'');
    if($action==='weekly_goal_save') {
        jokerAssertWeeklyGoalEditable((int)$u['id'],$goalPeriod);
        weeklyGoalSave((int)$u['id'],$goalPeriod,weeklyGoalInput((string)($_POST['goal_unit']??''),(string)($_POST['goal_value']??'')));
    } elseif($action==='weekly_goal_delete') {
        jokerAssertWeeklyGoalEditable((int)$u['id'],$goalPeriod);
        weeklyGoalDelete((int)$u['id'],$goalPeriod);
    } elseif($action==='team_goal_save') {
        teamWeeklyGoalSave((int)$u['id'],$goalPeriod,weeklyGoalInput((string)($_POST['goal_unit']??''),(string)($_POST['goal_value']??'')));
    } elseif($action==='team_goal_delete') {
        teamWeeklyGoalDelete($goalPeriod);
    } else {
        throw new RuntimeException('Unbekannte Aktion.');
    }
    redirect('weekly-goals.php?week='.$goalPeriod['start']->format('o-\WW').'#weekly-goal-settings');
} catch(Throwable $e) {
    $err=$e instanceof RuntimeException&&!($e instanceof PDOException)?$e->getMessage():'Aktion derzeit nicht möglich.';
}

$weeklyGoals=[];$weeklyGoalStreaks=[];$teamWeeklyGoal=null;$weeklyGoalError='';
try {
    jokerRefreshAll();
    $weeklyGoalLocked=!weeklyGoalEditable($goalPeriod)||jokerWeeklyGoalLocked((int)$u['id'],$goalPeriod);
    $weeklyGoals=weeklyGoalTeam($goalPeriod);
    $weeklyGoalStreaks=weeklyGoalStreaks($goalPeriod);
    $teamWeeklyGoal=teamWeeklyGoal($goalPeriod,$weeklyGoals);
} catch(PDOException $e) {
    $weeklyGoalError='Wochenziele sind noch nicht eingerichtet. Bitte die Datenbankmigration ausführen.';
}
?><!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Wochenziele · LLU 27</title><link rel="icon" href="assets/llu27-icon.png"><link rel="stylesheet" href="assets/style.css?v=weekly-goals-2"><link rel="stylesheet" href="assets/weekly-goals.css?v=1"><script src="assets/weekly-goals.js?v=1" defer></script><link rel="stylesheet" href="assets/llu-navigation.css?v=3"><script src="assets/llu-navigation.js?v=3" defer></script></head><body class="llu-layout">
<?php require __DIR__.'/partials/navigation.php'; ?>
<main class="shell"><header style="margin:30px 0 22px"><p class="eyebrow">LLU 27 · TRAININGSPLANUNG</p><h1 style="font-size:clamp(32px,5vw,54px);margin:7px 0">Wochenziele</h1><p class="muted">Konfiguriere dein persönliches Ziel und das gemeinsame Teamziel.</p></header>
<?php if($err):?><p class="error"><?=h($err)?></p><?php endif;?>
<form method="get"><label>Woche planen <select name="week"><?php $current=weeklyGoalPeriod();for($i=0;$i<=52;$i++):$option=weeklyGoalPeriod($current['start']->modify('+'.$i.' weeks'));$key=$option['start']->format('o-\WW');?><option value="<?=h($key)?>" <?=$key===$goalPeriod['start']->format('o-\WW')?'selected':''?>><?=h($option['label'])?></option><?php endfor;?></select></label><button type="submit">Woche anzeigen</button></form><p class="muted">Ziele können bis Dienstag 00:00 Uhr (Berlin) der jeweiligen Woche festgelegt und geändert werden.</p>
<?php $weeklyGoalConfigure=true; require __DIR__.'/partials/weekly-goals.php'; ?>
</main></body></html>
