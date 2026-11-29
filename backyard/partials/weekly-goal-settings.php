<?php
$planningCurrent=weeklyGoalPeriod();
$planningKey=$goalPeriod['start']->format('o-\WW');
$planningOffset=(int)round(($goalPeriod['start']->getTimestamp()-$planningCurrent['start']->getTimestamp())/604800);
$planningUrl=static fn(DateTimeImmutable $start):string=>'weekly-goals.php?week='.$start->format('o-\WW').'#weekly-goal-settings';
$planningEnd=$goalPeriod['end']->modify('-1 day');
?>
<section class="goal-planner" id="weekly-goal-settings" aria-labelledby="goal-planner-heading">
 <header class="goal-planner-heading"><div><p class="eyebrow">DEINE NÄCHSTE ETAPPE</p><h2 id="goal-planner-heading">Woche planen</h2><p class="muted">Wähle eine Woche und lege eure Ziele fest.</p></div><span class="goal-planner-badge"><?=$planningOffset===0?'Aktuelle Woche':'In '.$planningOffset.($planningOffset===1?' Woche':' Wochen')?></span></header>
 <nav class="goal-week-switcher" aria-label="Trainingswoche auswählen" data-week-switcher>
  <?php if($planningOffset>0):?><a class="goal-week-arrow" href="<?=h($planningUrl($goalPeriod['start']->modify('-7 days')))?>" aria-label="Vorherige Woche"><span aria-hidden="true">←</span></a><?php else:?><span class="goal-week-arrow is-disabled" aria-disabled="true" aria-label="Keine frühere Woche verfügbar"><span aria-hidden="true">←</span></span><?php endif;?>
  <div class="goal-week-selection"><label for="goal-planning-week">KALENDERWOCHE AUSWÄHLEN</label><select id="goal-planning-week" name="week" data-week-select aria-describedby="goal-week-range"><?php for($i=0;$i<=52;$i++):$option=weeklyGoalPeriod($planningCurrent['start']->modify('+'.$i.' weeks'));$key=$option['start']->format('o-\WW');?><option value="<?=h($key)?>" <?=$key===$planningKey?'selected':''?>><?=h('KW '.$option['week'].' · '.$option['year'])?></option><?php endfor;?></select><span id="goal-week-range"><?=h($goalPeriod['start']->format('d.m.'))?> – <?=h($planningEnd->format('d.m.Y'))?></span></div>
  <?php if($planningOffset<52):?><a class="goal-week-arrow" href="<?=h($planningUrl($goalPeriod['start']->modify('+7 days')))?>" aria-label="Nächste Woche"><span aria-hidden="true">→</span></a><?php else:?><span class="goal-week-arrow is-disabled" aria-disabled="true" aria-label="Keine weitere Woche verfügbar"><span aria-hidden="true">→</span></span><?php endif;?>
 </nav>
 <div class="goal-planner-hint"><p>Ziele sind bis Dienstag 00:00 Uhr (Berlin) der gewählten Woche änderbar.</p><?php if($planningOffset>0):?><a href="<?=h($planningUrl($planningCurrent['start']))?>">Zur aktuellen Woche</a><?php endif;?></div>
 <div class="goal-editor-grid">
  <article class="goal-editor"><p class="eyebrow">PERSÖNLICH</p><h3>Mein Wochenziel</h3>
   <?php if(!empty($weeklyGoalLocked)):?><p class="goal-editor-locked">Dein Wochenziel ist bis zum Ende dieser Woche gesperrt (Dienstag-Frist oder Supporter-Joker).</p><?php else:?>
   <form method="post" class="weekly-goal-form"><input type="hidden" name="csrf" value="<?=h(csrf())?>"><input type="hidden" name="action" value="weekly_goal_save">
    <label>Mein Ziel<input type="number" name="goal_value" min="0.01" max="10080" step="0.01" required value="<?=h($ownGoal?(string)(float)$ownGoal['target_value']:'')?>" placeholder="z. B. 50"></label>
    <label>Einheit<select name="goal_unit" required><?php foreach(['km'=>'Kilometer','minutes'=>'Minuten','hours'=>'Stunden','loops'=>'Loops'] as $unit=>$label):?><option value="<?=h($unit)?>" <?=($ownGoal['unit']??'km')===$unit?'selected':''?>><?=h($label)?></option><?php endforeach;?></select></label>
    <button class="btn" type="submit">Wochenziel speichern</button>
   </form>
   <?php if($ownGoal):?><form method="post" class="weekly-goal-remove" onsubmit="return confirm('Wochenziel für diese Woche wirklich löschen?')"><input type="hidden" name="csrf" value="<?=h(csrf())?>"><input type="hidden" name="action" value="weekly_goal_delete"><button class="outline" type="submit">Mein Ziel löschen</button></form><?php endif;?>
   <?php endif;?>
  </article>
  <article class="goal-editor"><p class="eyebrow">GEMEINSAM</p><h3>Unser Teamziel</h3>
   <?php if(!weeklyGoalEditable($goalPeriod)):?><p class="goal-editor-locked">Das Teamziel ist ab Dienstag 00:00 Uhr (Berlin) für diese Woche gesperrt.</p><?php else:?>
   <form method="post" class="weekly-goal-form"><input type="hidden" name="csrf" value="<?=h(csrf())?>"><input type="hidden" name="action" value="team_goal_save"><label>Teamziel<input type="number" name="goal_value" min="0.01" max="10080" step="0.01" required value="<?=h($teamWeeklyGoal?(string)(float)$teamWeeklyGoal['target_value']:'')?>" placeholder="z. B. 150"></label><label>Einheit<select name="goal_unit" required><?php foreach(['km'=>'Kilometer','minutes'=>'Minuten','hours'=>'Stunden','loops'=>'Loops'] as $unit=>$label):?><option value="<?=h($unit)?>" <?=($teamWeeklyGoal['unit']??'km')===$unit?'selected':''?>><?=h($label)?></option><?php endforeach;?></select></label><button class="btn" type="submit">Teamziel speichern</button></form>
   <?php if($teamWeeklyGoal):?><form method="post" class="weekly-goal-remove" onsubmit="return confirm('Gemeinsames Teamziel wirklich löschen?')"><input type="hidden" name="csrf" value="<?=h(csrf())?>"><input type="hidden" name="action" value="team_goal_delete"><button class="outline" type="submit">Teamziel löschen</button></form><?php endif;?>
   <?php endif;?>
  </article>
 </div>
</section>
