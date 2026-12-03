<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli') exit;
$fixture=sys_get_temp_dir().'/llu27-master-'.bin2hex(random_bytes(8));
mkdir($fixture.'/bin',0700,true);
copy(dirname(__DIR__).'/bin/setup_master_password.php',$fixture.'/bin/setup_master_password.php');
function setupRun(string $fixture,bool $rotate=false): array {
    $command=[PHP_BINARY,$fixture.'/bin/setup_master_password.php'];if($rotate)$command[]='--rotate';
    $p=proc_open($command,[['pipe','r'],['pipe','w'],['pipe','w']],$pipes);
    if(!is_resource($p)) throw new RuntimeException('Cannot run setup.');
    fclose($pipes[0]);$output=stream_get_contents($pipes[1]);fclose($pipes[1]);$error=stream_get_contents($pipes[2]);fclose($pipes[2]);
    return [proc_close($p),$output,$error];
}
function setupCheck(bool $ok,string $label): void { if(!$ok)throw new RuntimeException('FAIL: '.$label); }
try {
    [$status]=setupRun($fixture);setupCheck($status!==0&&!is_file($fixture.'/.env'),'missing config is not created');
    $original="DB_NAME=test\r\n# Keep this comment\r\nTOKEN_KEY=test-value\r\n";
    file_put_contents($fixture.'/.env',$original);
    [$status,$output]=setupRun($fixture);setupCheck($status===0,'initial setup');
    preg_match('/eingerichtet: ([a-f0-9]{32})/',$output,$password);
    $contents=file_get_contents($fixture.'/.env');preg_match('/^MASTER_PASSWORD_HASH=(.+)$/m',$contents,$hash);
    setupCheck(isset($password[1],$hash[1])&&password_verify($password[1],$hash[1]),'displayed password matches stored hash');
    setupCheck(!str_contains($contents,$password[1])&&str_starts_with($contents,rtrim($original,"\r\n")),'only hash saved and existing settings preserved');
    [$status,$output]=setupRun($fixture);setupCheck($status!==0&&$output===''&&file_get_contents($fixture.'/.env')===$contents,'existing master is not overwritten');
    [$status,$output]=setupRun($fixture,true);setupCheck($status===0,'explicit rotation');
    preg_match('/eingerichtet: ([a-f0-9]{32})/',$output,$next);
    $contents=file_get_contents($fixture.'/.env');preg_match('/^MASTER_PASSWORD_HASH=(.+)$/m',$contents,$hash);
    setupCheck(password_verify($next[1],$hash[1])&&!password_verify($password[1],$hash[1])&&substr_count($contents,'MASTER_PASSWORD_HASH=')===1,'rotation replaces old master');
    echo "OK: master password setup checks\n";
} finally {
    foreach(glob($fixture.'/.master-password-*')?:[] as $temp) unlink($temp);
    foreach([$fixture.'/.env',$fixture.'/.env.master-password.lock',$fixture.'/bin/setup_master_password.php'] as $file) if(is_file($file))unlink($file);
    rmdir($fixture.'/bin');rmdir($fixture);
}
