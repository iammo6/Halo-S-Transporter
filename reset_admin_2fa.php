<?php // EMERGENCY ONLY. If the admin loses their authenticator phone, run in a terminal/cPanel cron:  php reset_admin_2fa.php
if(PHP_SAPI!=='cli'){ http_response_code(403); exit; }
require __DIR__.'/config.php'; $db=new PDO('sqlite:'.DB_FILE); $n=$db->exec("DELETE FROM totp WHERE user_id IN(SELECT id FROM users WHERE role='admin')");
$db->exec("INSERT INTO audit(user_id,action,target,ip) VALUES(NULL,'admin_2fa_reset','cli','cli')"); echo "Admin two-factor reset ($n). The admin sets it up again at next login.\n";
