<?php
declare(strict_types=1);
// Included only by the disposable CI HTTP harness, after its other account tests.
if(PHP_SAPI!=='cli'||getenv('GITHUB_ACTIONS')!=='true'||!isset($p,$env)||!function_exists('request')) exit("Run through supporter_integration.php.\n");
(static function() use($p,$env): void {
    global $cookies;
    $base=file_get_contents($env);
    $master='test-only-master-password';
    $configured=$base."\nMASTER_PASSWORD_HASH=".password_hash($master,PASSWORD_DEFAULT)."\n";
    $buckets=array_map(static fn($scope)=>hash_hmac('sha256',$scope,cfg('SUPPORTER_RATE_KEY',cfg('TOKEN_KEY'))),['password-reset-ip:127.0.0.1','password-reset-global']);
    $clear=$p->prepare('DELETE FROM supporter_limits WHERE bucket IN (?,?)');
    try {
        foreach(['runner','supporter'] as $role) {
            $reset=$role==='runner'?'reset-password.php':'supporter/reset-password.php';
            $login=$role==='runner'?'index.php':'supporter/login.php';
            $protected=$role==='runner'?'dashboard.php':'supporter/index.php';
            $username=$role==='runner'?'tim':'support_test';
            $oldPassword=$role==='runner'?'runner-password':'support-password';
            $table=$role==='runner'?'users':'supporters';
            $tokens=$role==='runner'?'remember_tokens':'supporter_tokens';
            $owner=$role==='runner'?'user_id':'supporter_id';
            $cookie=$role==='runner'?'llu27_remember':'llu27_supporter_remember';
            $clear->execute($buckets);
            [$status,$body]=request($login,null,$role.'-old-reset');
            [$status]=request($login,['csrf'=>token($body),'username'=>$username,'password'=>$oldPassword,'remember'=>1],$role.'-old-reset');test($status===302,$role.' login before reset');
            $cookies[$role.'-restore-reset']=[$cookie=>$cookies[$role.'-old-reset'][$cookie]];
            [$status]=request($protected,null,$role.'-restore-reset');test($status===200,$role.' remember restores before reset');
            $oldRemember=$cookies[$role.'-restore-reset'][$cookie];
            $q=$p->prepare('SELECT id,password_hash FROM '.$table.' WHERE username=?');$q->execute([$username]);$before=$q->fetch();
            foreach(['','invalid-hash'] as $disabled) {
                file_put_contents($env,$base."\nMASTER_PASSWORD_HASH=".$disabled."\n");
                [$status,$body]=request($reset,null,'reset');test(str_contains($body,'nicht eingerichtet')&&!str_contains($body,'name="master_password"'),$role.' reset disabled');
                [, $body]=request($login,null,'reset');
                [$status,$body]=request($reset,['csrf'=>token($body),'username'=>$username,'master_password'=>$master,'password'=>'replacement-password','confirm'=>'replacement-password'],'reset');
                test(str_contains($body,'nicht eingerichtet'),$role.' disabled POST');
            }
            file_put_contents($env,$configured);
            [, $body]=request($reset,null,'reset');
            $data=['csrf'=>token($body),'username'=>$username,'master_password'=>$master,'password'=>'replacement-password','confirm'=>'replacement-password'];
            foreach([['csrf'=>'bad'],['master_password'=>'wrong'],['password'=>'short','confirm'=>'short'],['confirm'=>'different'],['username'=>'unknown-user']] as $invalid) {
                [$status,$body]=request($reset,array_replace($data,$invalid),'reset');
                test($status===200&&str_contains($body,'role="alert"'),$role.' invalid reset rejected');
                $q->execute([$username]);test($q->fetch()['password_hash']===$before['password_hash'],$role.' invalid reset preserves hash');
            }
            [$status]=request($reset,$data,'reset');test($status===302,$role.' reset succeeds');
            $q->execute([$username]);$after=$q->fetch();
            test(password_verify('replacement-password',$after['password_hash'])&&!password_verify($oldPassword,$after['password_hash']),$role.' password changed');
            $count=$p->prepare('SELECT COUNT(*) FROM '.$tokens.' WHERE '.$owner.'=?');$count->execute([$before['id']]);test((int)$count->fetchColumn()===0,$role.' tokens revoked');
            foreach([$role.'-old-reset',$role.'-restore-reset','reset'] as $jar) {
                [$status]=request($protected,null,$jar);test($status===302,$role.' old sessions revoked and no automatic login');
            }
            $cookies[$role.'-replay-reset']=[$cookie=>$oldRemember];
            [$status]=request($protected,null,$role.'-replay-reset');test($status===302,$role.' remembered login revoked');
            [, $body]=request($login,null,$role.'-new-reset');
            foreach([$oldPassword,$master] as $wrong) {
                [$status,$body]=request($login,['csrf'=>token($body),'username'=>$username,'password'=>$wrong],$role.'-new-reset');test($status===200,$role.' old and master passwords cannot log in');
            }
            [$status]=request($login,['csrf'=>token($body),'username'=>$username,'password'=>'replacement-password'],$role.'-new-reset');test($status===302,$role.' new password login');
            [$status]=request($protected,null,$role.'-new-reset');test($status===200,$role.' new session works');
            if($role==='runner') {
                [, $body]=request('profile.php',null,$role.'-new-reset');
                [$status,$body]=request('profile.php',['csrf'=>token($body),'action'=>'password','old_password'=>'replacement-password','new_password'=>'profile-password-123','confirm_password'=>'profile-password-123'],$role.'-new-reset');
                test($status===200&&str_contains($body,'Passwort geändert'),'runner profile change still works');
                [$status]=request($protected,null,$role.'-new-reset');test($status===200,'runner profile change keeps current session');
            }
            [, $body]=request($reset,null,'reset');$data['csrf']=token($body);
            [$status,$body]=request($reset,$data,'reset');test(str_contains($body,'Zu viele Versuche'),$role.' attempt limit');
            $other=$role==='runner'?'supporter/reset-password.php':'reset-password.php';
            [, $body]=request($other,null,'other-reset');
            [$status,$body]=request($other,array_replace($data,['csrf'=>token($body)]),'other-reset');test(str_contains($body,'Zu viele Versuche'),$role.' shared limit across roles');
        }
        $clear->execute($buckets);
        $p->prepare('INSERT INTO supporter_limits(bucket,hits,expires_at) VALUES(?,50,DATE_ADD(UTC_TIMESTAMP(),INTERVAL 900 SECOND))')->execute([$buckets[1]]);
        [, $body]=request('reset-password.php',null,'global-reset');
        [$status,$body]=request('reset-password.php',['csrf'=>token($body),'username'=>'tim','master_password'=>$master,'password'=>'replacement-password','confirm'=>'replacement-password'],'global-reset');
        test(str_contains($body,'Zu viele Versuche'),'global reset limit');
    } finally { file_put_contents($env,$base);$clear->execute($buckets); }
})();
