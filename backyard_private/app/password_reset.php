<?php
declare(strict_types=1);
require_once __DIR__.'/supporter.php';

function masterPasswordResetEnabled(): bool {
    $hash=cfg('MASTER_PASSWORD_HASH');
    return $hash!=='' && password_get_info($hash)['algoName']!=='unknown';
}

function masterPasswordReset(string $role,string $username,string $master,string $password,string $confirm): void {
    if(!in_array($role,['runner','supporter'],true)) throw new RuntimeException('Ungültiger Kontotyp.');
    if(!masterPasswordResetEnabled()) throw new RuntimeException('Passwort-Reset ist derzeit nicht eingerichtet.');
    supporterLimit('password-reset-ip:'.($_SERVER['REMOTE_ADDR']??''),5,900);
    supporterLimit('password-reset-global',50,900);
    if(strlen($master)>1024 || !password_verify($master,cfg('MASTER_PASSWORD_HASH'))) throw new RuntimeException('Benutzername oder Masterpasswort falsch.');
    supporterPassword($password,$confirm);
    if(str_contains($password,"\0")) throw new RuntimeException('Das Passwort enthält ein ungültiges Zeichen.');
    $hash=password_hash($password,PASSWORD_DEFAULT);
    $p=db(); $p->beginTransaction();
    try {
        $table=$role==='runner'?'users':'supporters';
        $q=$p->prepare('SELECT id FROM '.$table.' WHERE username=? FOR UPDATE');
        $q->execute([strtolower(trim($username))]); $id=$q->fetchColumn();
        if($id===false) throw new RuntimeException('Benutzername oder Masterpasswort falsch.');
        if($role==='runner') {
            $p->prepare('UPDATE users SET password_hash=? WHERE id=?')->execute([$hash,$id]);
            $p->prepare('DELETE FROM remember_tokens WHERE user_id=?')->execute([$id]);
        } else {
            $p->prepare('UPDATE supporters SET password_hash=?,session_version=session_version+1 WHERE id=?')->execute([$hash,$id]);
            $p->prepare('DELETE FROM supporter_tokens WHERE supporter_id=?')->execute([$id]);
        }
        $p->commit();
    } catch(Throwable $e) { if($p->inTransaction()) $p->rollBack(); throw $e; }
}
