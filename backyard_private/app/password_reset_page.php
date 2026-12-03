<?php
declare(strict_types=1);
require_once __DIR__.'/password_reset.php';
// The public entry point supplies the role; request data cannot change it.
if($resetRole==='supporter') supporterSession(); else safeSession();
header('Cache-Control: no-store');
header('Referrer-Policy: same-origin');
header('X-Content-Type-Options: nosniff');
$error=''; $username=''; $enabled=masterPasswordResetEnabled();
$login=$resetRole==='runner'?'index.php':'supporter/login.php';
if($_SERVER['REQUEST_METHOD']==='POST') {
    try {
        verifyCsrf();
        $username=trim((string)($_POST['username']??''));
        masterPasswordReset($resetRole,$username,(string)($_POST['master_password']??''),(string)($_POST['password']??''),(string)($_POST['confirm']??''));
        $_SESSION=[]; session_regenerate_id(true);
        if($resetRole==='runner') forgetRememberCookie(); else supporterCookie();
        redirect($login.'?reset=1');
    } catch(Throwable $e) {
        $error=$e instanceof RuntimeException&&!($e instanceof PDOException)?$e->getMessage():'Passwort konnte derzeit nicht zurückgesetzt werden.';
    }
}
?><!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Passwort zurücksetzen · LLU 27</title><link rel="stylesheet" href="<?=h(url('assets/style.css'))?>"></head>
<body><main class="login"><div class="brand">LLU <em>27</em> / BACKYARD RUNNING</div><section class="panel">
<p class="eyebrow"><?=$resetRole==='runner'?'LÄUFERKONTO':'SUPPORTER ZONE'?></p><h1>Passwort zurücksetzen</h1>
<?php if($error): ?><p class="error" role="alert"><?=h($error)?></p><?php endif; ?>
<?php if(!$enabled): ?><p>Passwort-Reset ist derzeit nicht eingerichtet. Bitte wende dich an den Betreiber.</p>
<?php else: ?>
<p>Der Betreiber kann mit dem Masterpasswort ein neues Passwort setzen. Das Konto wird dabei auf allen Geräten abgemeldet.</p>
<form method="post"><input type="hidden" name="csrf" value="<?=h(csrf())?>">
<label>Benutzername<input name="username" required maxlength="40" autocomplete="username" value="<?=h($username)?>"></label>
<label>Masterpasswort<input type="password" name="master_password" required autocomplete="off"></label>
<label>Neues Passwort<input type="password" name="password" required minlength="12" autocomplete="new-password" aria-describedby="password-help"></label>
<p id="password-help" class="muted">Mindestens 12 Zeichen und höchstens 72 Bytes.</p>
<label>Neues Passwort bestätigen<input type="password" name="confirm" required autocomplete="new-password"></label>
<button class="btn">Passwort zurücksetzen</button></form>
<?php endif; ?><p><a href="<?=h(url($login))?>">Zurück zur Anmeldung</a></p>
</section></main></body></html>
