<?php
declare(strict_types=1);
// Run manually in a private terminal, never from a web request or deployment log.
if(PHP_SAPI!=='cli') { http_response_code(404); exit; }
if($argc>2 || ($argc===2 && $argv[1]!=='--rotate')) {
    fwrite(STDERR,"Aufruf: php setup_master_password.php [--rotate]\n"); exit(1);
}
$path=dirname(__DIR__).'/.env'; $temporary=null; $lock=null; $exitCode=0;
try {
    if(!is_file($path)) throw new RuntimeException('Die private .env fehlt. Zuerst die Anwendung konfigurieren.');
    $lock=fopen($path.'.master-password.lock','c');
    if($lock===false || !flock($lock,LOCK_EX)) throw new RuntimeException('Konfiguration konnte nicht gesperrt werden.');
    $contents=file_get_contents($path);
    if($contents===false) throw new RuntimeException('Konfiguration konnte nicht gelesen werden.');
    if(preg_match('/^\h*MASTER_PASSWORD_HASH\h*=/m',$contents) && $argc!==2) {
        throw new RuntimeException('Masterpasswort bereits konfiguriert. Zum Ersetzen --rotate verwenden. Das bisherige Passwort kann aus dem Hash nicht ausgelesen werden.');
    }
    $password=bin2hex(random_bytes(16));
    $line='MASTER_PASSWORD_HASH='.password_hash($password,PASSWORD_DEFAULT);
    // Remove every previous assignment; keep all other configuration intact.
    $updated=preg_replace('/^\h*MASTER_PASSWORD_HASH\h*=[^\r\n]*(?:\r?\n|$)/m','',$contents);
    if($updated===null) throw new RuntimeException('Konfiguration konnte nicht verarbeitet werden.');
    $updated=rtrim($updated,"\r\n")."\n".$line."\n";
    $temporary=tempnam(dirname($path),'.master-password-');
    if($temporary===false) throw new RuntimeException('Temporäre Konfiguration konnte nicht angelegt werden.');
    if(!chmod($temporary,0600) || file_put_contents($temporary,$updated)!==strlen($updated)) throw new RuntimeException('Konfiguration konnte nicht gespeichert werden.');
    if(!rename($temporary,$path)) throw new RuntimeException('Konfiguration konnte nicht ersetzt werden.');
    $temporary=null;
    fwrite(STDOUT,"Masterpasswort eingerichtet: ".$password."\nJetzt im Passwortmanager speichern. In der .env steht nur der Hash.\n");
} catch(Throwable $e) {
    fwrite(STDERR,$e->getMessage()."\n"); $exitCode=1;
} finally {
    if(is_string($temporary) && is_file($temporary)) unlink($temporary);
    if(is_resource($lock)) { flock($lock,LOCK_UN); fclose($lock); }
}
exit($exitCode);
