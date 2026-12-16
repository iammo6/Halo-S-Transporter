<?php // Open /check.php in your browser to test the server, then DELETE this file.
require __DIR__.'/config.php'; header('Content-Type: text/plain'); header('X-Robots-Tag: noindex');
if(!DEBUG){ http_response_code(403); exit("Setup check is switched off. Set DEBUG = true in config.php to use it, then set it back to false and delete this file.\n"); } echo "Halo Stack Transport setup check\n\n";
function show($label,$good,$fix=''){ echo ($good?'[OK]   ':'[FAIL] ').$label.($good?'':'  -> '.$fix)."\n"; }
show('PHP 7.4 or newer (this server runs '.PHP_VERSION.')', version_compare(PHP_VERSION,'7.4.0','>='), 'ask your host to switch to PHP 7.4+ (8.x is best)');
show('pdo_sqlite extension', extension_loaded('pdo_sqlite'), 'enable pdo_sqlite in your hosting control panel');
show('curl extension (Paynow, SMS)', extension_loaded('curl'), 'enable curl');
show('fileinfo extension (document uploads)', extension_loaded('fileinfo'), 'enable fileinfo');
$d=dirname(__FILE__).'/data'; if(!is_dir($d)) @mkdir($d,0750,true);
show('data folder exists and is writable', is_dir($d)&&is_writable($d), 'make the data folder writable by the web server');
$db=false; if(extension_loaded('pdo_sqlite')&&is_writable($d)){ try{ $p=new PDO('sqlite:'.$d.'/iamtrucking.sqlite'); $db=true; }catch(Exception $e){ echo $e->getMessage()."\n"; } }
show('database can be opened', $db, 'fix the two items above first');
show('config.php exists', file_exists(dirname(__FILE__).'/config.php'), 'upload config.php');
show('GD/Imagick not required; HTTPS in use', (!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off'), 'install an SSL certificate (free AutoSSL in cPanel) - location data and passwords must travel over HTTPS');
show('lib.php exists', file_exists(dirname(__FILE__).'/lib.php'), 'upload lib.php');
echo "\nIf everything says OK but the portal is still blank, open the browser console (F12) and read the red error.\n";
