<?php
foreach(["ALTER TABLE users ADD COLUMN phone TEXT","ALTER TABLE users ADD COLUMN verified INT DEFAULT 0","ALTER TABLE loads ADD COLUMN pay_status TEXT DEFAULT 'unpaid'",
 "ALTER TABLE loads ADD COLUMN pay_method TEXT","ALTER TABLE loads ADD COLUMN pod TEXT","ALTER TABLE loads ADD COLUMN rating INT","ALTER TABLE loads ADD COLUMN review TEXT"] as $s){ try{$db->exec($s);}catch(Exception $e){} }
$db->exec("CREATE TABLE IF NOT EXISTS docs(id INTEGER PRIMARY KEY,user_id INT,type TEXT,file TEXT,status TEXT DEFAULT 'pending',created TEXT DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE IF NOT EXISTS rate(k TEXT,t INT);CREATE TABLE IF NOT EXISTS resets(user_id INT,h TEXT,exp INT);UPDATE users SET verified=1 WHERE role!='owner';");

function csrf_check(){ if(!hash_equals($_SESSION['csrf']??'', $_SERVER['HTTP_X_CSRF_TOKEN']??'')) out(['error'=>'Session expired, refresh the page'],403); }
function throttle($key,$max,$win=60,$ip=true){ $k=$key.($ip?($_SERVER['REMOTE_ADDR']??''):'');
 q('DELETE FROM rate WHERE t<?',[time()-3600]);
 if(q('SELECT COUNT(*) c FROM rate WHERE k=? AND t>?',[$k,time()-$win])->fetch()['c']>=$max) out(['error'=>'Too many requests, please wait a minute'],429);
 q('INSERT INTO rate(k,t) VALUES(?,?)',[$k,time()]); }
function road_km($a,$b,$c,$d){ foreach([$a,$b,$c,$d] as $v) if(!is_numeric($v)) out(['error'=>'Bad coordinates'],422);
 $r=@json_decode(@file_get_contents("https://router.project-osrm.org/route/v1/driving/$b,$a;$d,$c?overview=simplified&geometries=geojson",false,stream_context_create(['http'=>['timeout'=>6]])),true);
 if(!empty($r['routes'][0]['distance'])){ $GLOBALS['route']=$r['routes'][0]['geometry']['coordinates']??null; return $r['routes'][0]['distance']/1000; }
 $h=sin(deg2rad($c-$a)/2)**2+cos(deg2rad($a))*cos(deg2rad($c))*sin(deg2rad($d-$b)/2)**2; return 1.3*2*6371*asin(sqrt($h)); } // fallback: straight line x1.3
function post($url,$data,$auth=null){ $c=curl_init($url); curl_setopt_array($c,[CURLOPT_POST=>1,CURLOPT_POSTFIELDS=>(is_array($data)?http_build_query($data):$data),CURLOPT_RETURNTRANSFER=>1,CURLOPT_TIMEOUT=>15]);
 if($auth) curl_setopt($c,CURLOPT_USERPWD,$auth); $r=curl_exec($c); curl_close($c); return $r; }
function send_mail($to,$msg){ @mail($to,'Halo Stack Transport update',$msg,'From: '.MAIL_FROM."\r\nContent-Type: text/plain; charset=utf-8"); }
function send_sms($to,$msg){ if(TWILIO_SID) post('https://api.twilio.com/2010-04-01/Accounts/'.TWILIO_SID.'/Messages.json',['To'=>$to,'From'=>TWILIO_FROM,'Body'=>$msg],TWILIO_SID.':'.TWILIO_TOKEN); }
function notify($uid,$msg){ if(!$uid) return; $r=q('SELECT email,phone FROM users WHERE id=?',[$uid])->fetch(); if(!$r) return;
 q('INSERT INTO notifs(user_id,msg) VALUES(?,?)',[$uid,substr($msg,0,400)]); send_mail($r['email'],$msg); if($r['phone']) send_sms($r['phone'],$msg); }
function notify_admin($msg){ send_mail(ADMIN_EMAIL,$msg); }
function save_upload($f){ if(!$f||$f['error']!==0||$f['size']>5242880) return null;
 $ext=['image/jpeg'=>'jpg','image/png'=>'png','application/pdf'=>'pdf'][(new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name'])]??null; if(!$ext) return null;
 $d=dirname(DB_FILE).'/uploads'; @mkdir($d,0750,true); $n=bin2hex(random_bytes(12)).".$ext"; return move_uploaded_file($f['tmp_name'],"$d/$n")?$n:null; }
function paynow_hash($vals){ return strtoupper(hash('sha512',implode('',$vals).PAYNOW_KEY)); }
function paynow_init($l,$email,$pre='LOAD'){ $v=['id'=>PAYNOW_ID,'reference'=>$pre.$l['id'],'amount'=>number_format($l['price'],2,'.',''),'additionalinfo'=>'Halo Stack Transport '.($pre==='LOAD'?'load ':'parcel ').$l['id'],
 'returnurl'=>SITE_URL.'/app.html','resulturl'=>SITE_URL.'/api.php?action=paynow_result','authemail'=>$email,'status'=>'Message'];
 $v['hash']=paynow_hash($v); parse_str((string)post('https://www.paynow.co.zw/interface/initiatetransaction',$v),$r);
 return (strtolower($r['status']??'')==='ok')?$r['browserurl']:null; }
try{$db->exec("ALTER TABLE docs ADD COLUMN expires TEXT");}catch(Exception $e){}

foreach(["mode TEXT DEFAULT 'fixed'","floor_payout REAL","cargo_type TEXT","border INT DEFAULT 0","value REAL","premium REAL DEFAULT 0","route TEXT","alert_at INT","share_token TEXT","pickup_time TEXT","notes TEXT","due_date TEXT"] as $c){ try{$db->exec("ALTER TABLE loads ADD COLUMN $c");}catch(Exception $e){} }
$db->exec("CREATE TABLE IF NOT EXISTS bids(id INTEGER PRIMARY KEY,load_id INT,owner_id INT,payout REAL,price REAL);
CREATE TABLE IF NOT EXISTS events(id INTEGER PRIMARY KEY,load_id INT,kind TEXT,note TEXT,lat REAL,lng REAL,t TEXT DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE IF NOT EXISTS trucks(id INTEGER PRIMARY KEY,owner_id INT,plate TEXT,type TEXT,capacity_t REAL);
CREATE TABLE IF NOT EXISTS ldocs(id INTEGER PRIMARY KEY,load_id INT,kind TEXT,file TEXT,by_id INT,created TEXT DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE IF NOT EXISTS claims(id INTEGER PRIMARY KEY,load_id INT,user_id INT,descr TEXT,amount REAL,status TEXT DEFAULT 'open',note TEXT);
CREATE TABLE IF NOT EXISTS payouts(id INTEGER PRIMARY KEY,load_id INT,owner_id INT,amount REAL,due TEXT,status TEXT DEFAULT 'pending');");
function log_ev($id,$k,$n='',$lat=null,$lng=null){ q('INSERT INTO events(load_id,kind,note,lat,lng) VALUES(?,?,?,?,?)',[$id,$k,$n,$lat,$lng]); }
function own_load($id){ global $u; return q('SELECT * FROM loads WHERE id=? AND (shipper_id=? OR owner_id=? OR ?)',[$id,$u['id'],$u['id'],$u['role']==='admin'?1:0])->fetch(); }
function mk_payout($id){ q("INSERT INTO payouts(load_id,owner_id,amount,due) SELECT id,owner_id,payout,date('now','+".PAYOUT_DAYS." day') FROM loads WHERE id=? AND owner_id IS NOT NULL AND id NOT IN(SELECT load_id FROM payouts WHERE COALESCE(kind,'load')='load')",[$id]); }
function border_ready($id){ return q("SELECT COUNT(DISTINCT kind) c FROM ldocs WHERE load_id=? AND kind IN('commercial_invoice','customs_declaration')",[$id])->fetch()['c']>=2; }
function can_haul($uid,$L){ $t=q('SELECT id,type FROM trucks WHERE owner_id=? AND capacity_t>=?',[$uid,(float)$L['weight']])->fetchAll();
 if(!$t) return 'Register a truck that can carry '.$L['weight'].' tonnes first';
 $t=array_values(array_filter($t,fn($x)=>q('SELECT 1 FROM truck_photos WHERE truck_id=?',[$x['id']])->fetch()));
 if(!$t) return 'Add at least one photo of your truck first. Cargo owners need to see it before they deal with you.';
 if($L['cargo_type']==='perishable' && !array_filter($t,fn($x)=>$x['type']==='refrigerated')) return 'Perishable cargo needs a refrigerated truck';
 if($L['cargo_type']==='hazardous' && !q("SELECT 1 FROM docs WHERE user_id=? AND type='hazmat_permit' AND status='approved' AND expires>=date('now')",[$uid])->fetch()) return 'Hazardous cargo needs an approved, valid hazmat permit';
 if($L['border']) foreach(BORDER_DOCS as $d) if(!doc_valid($uid,$d)) return 'Border loads need your approved '.str_replace('_',' ',$d).'. Upload it under your documents first.';
 return ''; }
function seg_km($p,$a,$b){ $k=cos(deg2rad($p[1]))*111.32; $x=fn($q)=>[($q[0]-$p[0])*$k,($q[1]-$p[1])*110.57]; [$ax,$ay]=$x($a); [$bx,$by]=$x($b);
 $dx=$bx-$ax; $dy=$by-$ay; $l=$dx*$dx+$dy*$dy; $t=$l?max(0,min(1,-($ax*$dx+$ay*$dy)/$l)):0; return hypot($ax+$t*$dx,$ay+$t*$dy); }
function dev_check($id,$lat,$lng){ $l=q('SELECT route,shipper_id,owner_id,alert_at FROM loads WHERE id=?',[$id])->fetch(); $rt=json_decode($l['route']??'',true); if(!$rt||count($rt)<2) return;
 $m=1e9; for($i=1;$i<count($rt);$i++) $m=min($m,seg_km([$lng,$lat],$rt[$i-1],$rt[$i]));
 if($m>DEVIATION_KM && time()-(int)$l['alert_at']>1800){ q('UPDATE loads SET alert_at=? WHERE id=?',[time(),$id]);
  $msg="ALERT load #$id: truck is ".round($m,1)." km off the planned route. https://www.google.com/maps?q=$lat,$lng"; log_ev($id,'deviation',round($m,1).' km off route',$lat,$lng);
  notify($l['shipper_id'],$msg); notify($l['owner_id'],$msg); notify_admin($msg); } }
function commission(){ return date('Y-m-d')<=FREE_LAUNCH_UNTIL ? 0.0 : COMMISSION_AFTER; }
function is_pro($uid){ return (bool)q("SELECT 1 FROM users WHERE id=? AND pro_until>=date('now')",[$uid])->fetch(); }
foreach(["ALTER TABLE users ADD COLUMN pro_until TEXT","ALTER TABLE payouts ADD COLUMN fee REAL DEFAULT 0","ALTER TABLE payouts ADD COLUMN fast INT DEFAULT 0"] as $s){ try{$db->exec($s);}catch(Exception $e){} }

// ===== v3: notifications table + indexes (speeds up every screen as data grows) =====
$db->exec("CREATE TABLE IF NOT EXISTS notifs(id INTEGER PRIMARY KEY,user_id INT,msg TEXT,seen INT DEFAULT 0,t TEXT DEFAULT CURRENT_TIMESTAMP);
CREATE INDEX IF NOT EXISTS i_loads_shipper ON loads(shipper_id);CREATE INDEX IF NOT EXISTS i_loads_owner ON loads(owner_id);
CREATE INDEX IF NOT EXISTS i_loads_status ON loads(status);CREATE INDEX IF NOT EXISTS i_loads_token ON loads(token);CREATE INDEX IF NOT EXISTS i_loads_share ON loads(share_token);
CREATE INDEX IF NOT EXISTS i_pings_load ON pings(load_id);CREATE INDEX IF NOT EXISTS i_events_load ON events(load_id);
CREATE INDEX IF NOT EXISTS i_bids_load ON bids(load_id);CREATE INDEX IF NOT EXISTS i_docs_user ON docs(user_id);
CREATE INDEX IF NOT EXISTS i_payouts_owner ON payouts(owner_id);CREATE INDEX IF NOT EXISTS i_notifs_user ON notifs(user_id,seen);CREATE INDEX IF NOT EXISTS i_rate_k ON rate(k,t);");

// ===== v3: AI layer (Claude API). Every AI feature falls back to plain rules when no key is set. =====
function ai_key(){ return (defined('ANTHROPIC_API_KEY')&&ANTHROPIC_API_KEY!=='')?ANTHROPIC_API_KEY:(string)getenv('ANTHROPIC_API_KEY'); }
function ai_on(){ return ai_key()!=='' && function_exists('curl_init'); }
function ai_call($system,array $messages,$max=500,$model=null){
 if(!ai_on()) return null;
 $c=curl_init('https://api.anthropic.com/v1/messages');
 curl_setopt_array($c,[CURLOPT_POST=>1,CURLOPT_RETURNTRANSFER=>1,CURLOPT_TIMEOUT=>25,
  CURLOPT_HTTPHEADER=>['content-type: application/json','x-api-key: '.ai_key(),'anthropic-version: 2023-06-01'],
  CURLOPT_POSTFIELDS=>json_encode(['model'=>$model?:AI_MODEL_FAST,'max_tokens'=>$max,'system'=>$system,'messages'=>$messages])]);
 $r=curl_exec($c); $code=curl_getinfo($c,CURLINFO_HTTP_CODE); curl_close($c); $j=json_decode((string)$r,true);
 if($code!==200||empty($j['content'][0]['text'])){ if(DEBUG) error_log('Halo Stack Transport AI error '.$code.' '.substr((string)$r,0,300)); return null; }
 return trim($j['content'][0]['text']); }
function ai_json($system,$user,$max=500){ $t=ai_call($system,[['role'=>'user','content'=>$user]],$max); if(!$t) return null;
 if(preg_match('/\{.*\}/s',$t,$m)) $t=$m[0]; $j=json_decode($t,true); return is_array($j)?$j:null; }
function platform_facts(){ $pay=array_filter([PAYNOW_ID?'EcoCash/OneMoney/ZimSwitch/cards via Paynow':'',PAYPAL_EMAIL?'PayPal':'','invoice (bank transfer or cash)']);
 return "Halo Stack Transport is a freight marketplace in Zimbabwe/SADC. Cargo owners (shippers) post loads; verified truck owners accept fixed-price loads or bid; a driver shares live GPS from a private phone link; admin handles payments and payouts.\n".
 "Prices: ".CURRENCY." ".RATE_PER_KM." per km, minimum ".MIN_PRICE.". Freight commission is ".(commission()*100)."% (free launch until ".FREE_LAUNCH_UNTIL."). Optional goods-in-transit insurance: ".(INSURANCE_RATE*100)."% of declared value. A service fee of ".(SERVICE_FEE_PCT*100)."% (minimum ".SERVICE_FEE_MIN.") is added on top of freight; it is reduced for a first booking, a flexible pickup window, booking ".(ADVANCE_HOURS/24)."+ days ahead, and loyalty (Silver and Gold), but the truck owner's pay is never reduced.\n".
 "Express: small goods up to ".EXPRESS_MAX_KG." kg travel by registered buses and minivans between drop-off zones. The sender gives the receiver's name, ID and phone. The bus driver needs only the vehicle registration number, driver name and phone. The receiver collects with a code and their ID. Service fee on parcels: ".(EXPRESS_SERVICE_FEE_PCT*100)."%.\n".
 "Truckers: the first ".FOUNDING_LIMIT." verified truck owners and bus/minivan drivers get ".FOUNDING_PRO_MONTHS." months of free Pro; inviting another trucker earns both ".REFERRAL_PRO_MONTHS." free Pro month after the invited person's first trip.\n".
 "Payment methods: ".implode(', ',$pay).". Invoices are due in ".CREDIT_DAYS." days. Truck owners are paid ".PAYOUT_DAYS." days after delivery, or same day for a ".(FAST_PAYOUT_FEE*100)."% fee (free for Pro).\n".
 "Pro membership: owners ".CURRENCY." ".PRO_OWNER_PRICE."/month (free fast payouts, Pro badge), shippers ".CURRENCY." ".PRO_SHIPPER_PRICE."/month (CSV export, priority support).\n".
 "Truck owners must have approved, unexpired driver's licence, vehicle registration and national ID, plus a registered truck big enough for the load. Perishables need a refrigerated truck; hazardous cargo needs a hazmat permit. Border loads need a commercial invoice and customs declaration before the trip starts.\n".
 "Safety: drivers have an SOS button; alerts fire if the truck leaves the route by ".DEVIATION_KM." km or GPS is silent for ".SIGNAL_LOST_MIN." minutes."; }
function faq_answer($t){ $t=strtolower($t); $m=[
 ['/express|parcel|minivan|bus\b|buses|zone|small goods|small load/',"Express carries small goods (up to ".EXPRESS_MAX_KG." kg) by registered buses and minivans. Drop the parcel at a drop-off zone, the receiver collects at the destination zone with a code and their ID. Bus drivers only register the vehicle registration number, driver name and phone. Parcel price depends on size and distance, plus a ".(EXPRESS_SERVICE_FEE_PCT*100)."% service fee."],
 ['/discount|loyal|referral|refer|founding|founder|perk/',"Cargo owners get a lower service fee for a first booking, a flexible pickup window, booking ".(ADVANCE_HOURS/24)."+ days ahead, and loyalty after 3 (Silver) and 10 (Gold) deliveries. Truckers: the first ".FOUNDING_LIMIT." verified owners get ".FOUNDING_PRO_MONTHS." free months of Pro, and inviting a trucker earns you both ".REFERRAL_PRO_MONTHS." free month."],
 ['/price|cost|rate|how much|fee|commission/',"Freight costs ".CURRENCY." ".RATE_PER_KM." per km (minimum ".MIN_PRICE."). A service fee of ".(SERVICE_FEE_PCT*100)."% (minimum ".SERVICE_FEE_MIN.") is added on top and shown before you pay; it is lower for a first booking, flexible pickup, early booking and loyal customers. Truck owners are paid the full freight price. Optional insurance is ".(INSURANCE_RATE*100)."% of the declared cargo value."],
 ['/pay|ecocash|paynow|paypal|invoice/',"Cargo owners can pay by Paynow (EcoCash, OneMoney, ZimSwitch, cards), PayPal or an invoice (bank transfer/cash, due in ".CREDIT_DAYS." days). A load is released to truck owners once payment is confirmed."],
 ['/verify|document|licen|registration|approve/',"Truck owners upload a driver's licence, vehicle registration and national ID with expiry dates. When an admin approves all three, you can accept loads. Expired documents pause your account until renewed."],
 ['/track|gps|where|location/',"After a truck owner accepts, the driver opens a private link on their phone and shares GPS. You watch the truck live on the map and can share a no-login tracking link."],
 ['/bid|auction/',"With bidding, verified truck owners offer prices (never below the minimum). You compare price, rating and trips completed, then accept one."],
 ['/sos|emergency|safe|insur/',"Drivers have an SOS button that alerts the owner, the customer and admin with a map link. You can add goods-in-transit insurance when posting a load."],
 ['/pro|member|fast payout/',"Pro is ".CURRENCY." ".PRO_OWNER_PRICE."/month for truck owners (free same-day payouts, Pro badge) and ".CURRENCY." ".PRO_SHIPPER_PRICE."/month for cargo owners (CSV export, priority support)."],
 ['/border|customs|zambia|botswana|south africa|mozambique/',"For border loads, tick 'crosses a border' when posting. A commercial invoice and customs declaration must be uploaded before the driver can start the trip."]];
 foreach($m as $x) if(preg_match($x[0],$t)) return $x[1];
 return "I can help with pricing, payments, verification, bidding, tracking and safety on Halo Stack Transport. Ask me about any of those, or contact support through your portal.";}
function ai_parse_cargo($t){ $s=strtolower($t); $type='general';
 $map=['perishable'=>'/fresh|frozen|fridge|refrigerat|milk|meat|fish|vegetable|fruit|dairy|chilled/','hazardous'=>'/fuel|diesel|petrol|chemical|acid|gas|explosive|paint|pesticide|hazard/','livestock'=>'/cattle|cow|goat|sheep|pig|chicken|livestock|animals/','fragile'=>'/glass|electronic|tv|fragile|ceramic|computer|solar panel|furniture/','bulk'=>'/sand|gravel|coal|grain|maize|wheat|cement|stone|bulk|fertili[sz]er|ore/'];
 foreach($map as $k=>$re) if(preg_match($re,$s)){ $type=$k; break; }
 $w=null; if(preg_match('/(\d+(?:\.\d+)?)\s*(?:t\b|ton|tonne)/',$s,$m)) $w=(float)$m[1]; elseif(preg_match('/(\d+(?:\.\d+)?)\s*kg/',$s,$m)) $w=round($m[1]/1000,2);
 $truck=['perishable'=>'refrigerated','hazardous'=>'tanker','livestock'=>'curtain-side','fragile'=>'box','bulk'=>'tipper','general'=>'flatbed'][$type];
 $border=(bool)preg_match('/zambia|botswana|south africa|mozambique|malawi|beira|johannesburg|lusaka|gaborone|maputo|durban|tanzania|dar es salaam|border|namibia|beitbridge|chirundu|plumtree|forbes|nyamapanda|kazungula|victoria falls/',$s);
 $tips=[]; if($type=='perishable') $tips[]='Needs a refrigerated truck; set a firm pickup time.'; if($type=='hazardous') $tips[]='The truck owner must hold a valid hazmat permit.'; if($border) $tips[]='Border trip: have the commercial invoice and customs declaration ready before departure.'; if($type=='fragile') $tips[]='Add goods-in-transit insurance for fragile or high-value items.';
 $from=$to=''; if(preg_match('/from\s+([a-z][a-z .\'-]{1,28}?)\s+to\s+([a-z][a-z .\'-]{1,28}?)(?=[,.;!]|\s+(?:on|by|with|pickup|pick|next|this|tomorrow|today|before|at)\b|$)/i',$t,$m)){ $from=trim($m[1]); $to=trim($m[2]); }
 return ['from'=>$from,'to'=>$to,'cargo'=>trim(substr($t,0,120)),'ctype'=>$type,'weight_t'=>$w,'truck_type'=>$truck,'border'=>$border,'insure'=>in_array($type,['fragile','hazardous','perishable']),'tips'=>$tips]; }

// ===== v3.1: truck photos (visible to a cargo owner only once they have dealt with that truck owner) =====
$db->exec("CREATE TABLE IF NOT EXISTS truck_photos(id INTEGER PRIMARY KEY,truck_id INT,owner_id INT,file TEXT,created TEXT DEFAULT CURRENT_TIMESTAMP);CREATE INDEX IF NOT EXISTS i_tp_truck ON truck_photos(truck_id);");
function truck_photos($tid){ return array_map('intval',array_column(q('SELECT id FROM truck_photos WHERE truck_id=? ORDER BY id',[$tid])->fetchAll(),'id')); }
function shipper_deals_with($shipper,$owner){ return (bool)q('SELECT 1 FROM loads l WHERE l.shipper_id=? AND (l.owner_id=? OR EXISTS(SELECT 1 FROM bids b WHERE b.load_id=l.id AND b.owner_id=?))',[$shipper,$owner,$owner])->fetch(); }

// ===== v4: schema =====
foreach(["ALTER TABLE pings ADD COLUMN acc REAL","ALTER TABLE pings ADD COLUMN spd REAL","ALTER TABLE pings ADD COLUMN hdg REAL","ALTER TABLE pings ADD COLUMN flag INT DEFAULT 0",
 "ALTER TABLE loads ADD COLUMN pickup_pin TEXT","ALTER TABLE loads ADD COLUMN delivery_pin TEXT","ALTER TABLE loads ADD COLUMN gps_consent_at TEXT","ALTER TABLE loads ADD COLUMN picked_at TEXT","ALTER TABLE loads ADD COLUMN delivered_at TEXT",
 "ALTER TABLE users ADD COLUMN consent_at TEXT","ALTER TABLE users ADD COLUMN consent_ver TEXT","ALTER TABLE users ADD COLUMN deleted INT DEFAULT 0"] as $s){ try{$db->exec($s);}catch(Exception $e){} }
$db->exec("CREATE TABLE IF NOT EXISTS audit(id INTEGER PRIMARY KEY,user_id INT,action TEXT,target TEXT,ip TEXT,t TEXT DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE IF NOT EXISTS totp(user_id INTEGER PRIMARY KEY,secret TEXT,enabled INT DEFAULT 0,last_step INT DEFAULT 0);
CREATE INDEX IF NOT EXISTS i_audit_t ON audit(t);CREATE INDEX IF NOT EXISTS i_pings_flag ON pings(load_id,flag,id);");

// ===== v4: required documents (configurable in config.php) =====
function owner_ok($id){ $in="'".implode("','",REQUIRED_DOCS)."'"; return q("SELECT COUNT(DISTINCT type) c FROM docs WHERE user_id=? AND status='approved' AND expires>=date('now') AND type IN($in)",[$id])->fetch()['c']>=count(REQUIRED_DOCS); }
function doc_valid($uid,$type){ return (bool)q("SELECT 1 FROM docs WHERE user_id=? AND type=? AND status='approved' AND expires>=date('now')",[$uid,$type])->fetch(); }
function load_docs_missing($id){ $L=q('SELECT border,cargo_type FROM loads WHERE id=?',[$id])->fetch(); $m=[];
 if(!empty($L['border']) && !border_ready($id)) $m[]='commercial invoice and customs declaration';
 if(in_array($L['cargo_type']??'',['hazardous','livestock']) && !q("SELECT 1 FROM ldocs WHERE load_id=? AND kind='permit'",[$id])->fetch()) $m[]=$L['cargo_type']==='hazardous'?'hazardous cargo permit':'veterinary movement permit';
 return $m; }

// ===== v4: security helpers =====
function audit($a,$t='',$uid=null){ global $u; try{ q('INSERT INTO audit(user_id,action,target,ip) VALUES(?,?,?,?)',[$uid??($u['id']??null),$a,substr((string)$t,0,120),substr($_SERVER['REMOTE_ADDR']??'cli',0,45)]); }catch(Exception $e){} }
function lf_key($s){ return 'lf:'.hash('sha256',strtolower((string)$s)); }
function lf_count($s){ return q('SELECT COUNT(*) c FROM rate WHERE k=? AND t>?',[lf_key($s),time()-900])->fetch()['c']; }
function lf_add($s){ q('INSERT INTO rate(k,t) VALUES(?,?)',[lf_key($s),time()]); }
function pw_error($pw,$email='',$admin=false){ $min=$admin?12:8; $pw=(string)$pw; $l=strtolower($pw);
 if(strlen($pw)<$min) return "Password must be at least $min characters"; if(strlen($pw)>128) return 'Password is too long';
 if(!preg_match('/[A-Za-z]/',$pw)||!preg_match('/\d/',$pw)) return 'Password needs both letters and numbers';
 if(in_array($l,['password','password1','password123','12345678','123456789','1234567890','qwerty123','qwertyuiop','iloveyou1','admin123','welcome1','letmein123','zimbabwe1','harare123','abc12345','11111111','trucking1','Halo Stack Transport','Halo Stack Transport1','changeme1','passw0rd','p@ssw0rd'])) return 'That password is too common. Choose something harder to guess';
 $n=strtolower(explode('@',(string)$email)[0]); if(strlen($n)>=4 && strpos($l,$n)!==false) return 'Password must not contain your email name'; return ''; }
function pin(){ return str_pad((string)random_int(0,9999),4,'0',STR_PAD_LEFT); }
function pin_check($id,$given,$real){ $k='pin:'.$id;
 if(q('SELECT COUNT(*) c FROM rate WHERE k=? AND t>?',[$k,time()-1800])->fetch()['c']>=5) out(['error'=>'Too many wrong codes. Try again in 30 minutes or contact support.'],429);
 if(!$real||!hash_equals((string)$real,preg_replace('/\D/','',(string)$given))){ q('INSERT INTO rate(k,t) VALUES(?,?)',[$k,time()]); log_ev($id,'pin_fail'); out(['error'=>'That code is not correct'],422); } }
// TOTP (RFC 6238) for admin two-factor login: works with Google Authenticator, Microsoft Authenticator, Authy
function b32enc($s){ $a='ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'; $b=''; foreach(str_split($s) as $c) $b.=str_pad(decbin(ord($c)),8,'0',STR_PAD_LEFT); $o=''; foreach(str_split($b,5) as $x) $o.=$a[bindec(str_pad($x,5,'0'))]; return $o; }
function b32dec($s){ $a='ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'; $b=''; foreach(str_split(strtoupper($s)) as $c){ $p=strpos($a,$c); if($p!==false) $b.=str_pad(decbin($p),5,'0',STR_PAD_LEFT); } $o=''; foreach(str_split($b,8) as $x) if(strlen($x)==8) $o.=chr(bindec($x)); return $o; }
function totp_at($sec,$step){ $h=hash_hmac('sha1',pack('N*',0,$step),b32dec($sec),true); $o=ord($h[19])&15; $v=((ord($h[$o])&127)<<24)|((ord($h[$o+1])&255)<<16)|((ord($h[$o+2])&255)<<8)|(ord($h[$o+3])&255); return str_pad((string)($v%1000000),6,'0',STR_PAD_LEFT); }
function totp_ok($uid,$sec,$code){ $now=intdiv(time(),30); $row=q('SELECT last_step FROM totp WHERE user_id=?',[$uid])->fetch(); $last=(int)($row['last_step']??0); $code=preg_replace('/\D/','',(string)$code);
 for($d=-1;$d<=1;$d++){ $s=$now+$d; if($s>$last && hash_equals(totp_at($sec,$s),$code)){ q('UPDATE totp SET last_step=? WHERE user_id=?',[$s,$uid]); return true; } } return false; }
function begin_2fa($r){ $_SESSION['pre']=['id'=>$r['id'],'name'=>$r['name'],'role'=>$r['role'],'t'=>time()]; unset($_SESSION['u']);
 $t=q('SELECT enabled FROM totp WHERE user_id=?',[$r['id']])->fetch(); if($t&&$t['enabled']) out(['step'=>'totp']);
 $sec=b32enc(random_bytes(10)); q('INSERT OR REPLACE INTO totp(user_id,secret,enabled,last_step) VALUES(?,?,0,0)',[$r['id'],$sec]);
 out(['step'=>'totp_setup','secret'=>$sec,'uri'=>'otpauth://totp/'.rawurlencode(BRAND).':'.rawurlencode($r['email']??'admin').'?secret='.$sec.'&issuer='.rawurlencode(CO_NAME)]); }

// ===== v4: live GPS engine (inDrive / Bolt style) =====
function hav_km($a,$b,$c,$d){ $h=sin(deg2rad($c-$a)/2)**2+cos(deg2rad($a))*cos(deg2rad($c))*sin(deg2rad($d-$b)/2)**2; return 2*6371*asin(min(1,sqrt($h))); }
function route_left($rt,$lat,$lng){ if(!is_array($rt)||count($rt)<2) return null; $best=1e9; $bi=0; foreach($rt as $i=>$p){ $d=hav_km($lat,$lng,$p[1],$p[0]); if($d<$best){ $best=$d; $bi=$i; } }
 $tot=0; $rem=0; for($i=1;$i<count($rt);$i++){ $s=hav_km($rt[$i-1][1],$rt[$i-1][0],$rt[$i][1],$rt[$i][0]); $tot+=$s; if($i>$bi) $rem+=$s; } return [$rem+$best,$tot]; }
function once_ev($id,$kind,$note,$lat,$lng,$who,$msg){ if(q('SELECT 1 FROM events WHERE load_id=? AND kind=?',[$id,$kind])->fetch()) return; log_ev($id,$kind,$note,$lat,$lng); foreach($who as $w) notify($w,$msg); }
function ingest_pings($L,array $pts){ $prev=q('SELECT lat,lng,strftime(\'%s\',t) ts FROM pings WHERE load_id=? AND flag=0 ORDER BY id DESC LIMIT 1',[$L['id']])->fetch(); $last=null; $n=0;
 foreach(array_slice($pts,0,30) as $p){ if(!is_array($p)) continue;
  $lat=filter_var($p['lat']??null,FILTER_VALIDATE_FLOAT); $lng=filter_var($p['lng']??null,FILTER_VALIDATE_FLOAT); if($lat===false||$lng===false||abs($lat)>90||abs($lng)>180) continue;
  $acc=isset($p['acc'])&&is_numeric($p['acc'])?min(9999,max(0,(float)$p['acc'])):null; if($acc!==null&&$acc>1500) continue;
  $spd=isset($p['spd'])&&is_numeric($p['spd'])?max(0,min(80,(float)$p['spd'])):null; $hdg=isset($p['hdg'])&&is_numeric($p['hdg'])?fmod(abs((float)$p['hdg']),360):null;
  $ts=time(); if(!empty($p['t'])&&is_numeric($p['t'])){ $c=(int)round($p['t']/1000); if($c>time()-86400&&$c<=time()+60) $ts=$c; }
  $flag=($lat<-36||$lat>6||$lng<8||$lng>60)?1:0;
  if(!$flag&&$prev){ $dt=max(1,$ts-(int)$prev['ts']); $d=hav_km($prev['lat'],$prev['lng'],$lat,$lng); if($d>0.5&&$d/$dt*3600>MAX_SPEED_KMH) $flag=1; }
  q("INSERT INTO pings(load_id,lat,lng,acc,spd,hdg,flag,t) VALUES(?,?,?,?,?,?,?,datetime(?,'unixepoch'))",[$L['id'],$lat,$lng,$acc,$spd,$hdg,$flag,$ts]); $n++;
  if($flag){ if(!q("SELECT 1 FROM events WHERE load_id=? AND kind='gps_anomaly' AND t>datetime('now','-1 hour')",[$L['id']])->fetch()){ log_ev($L['id'],'gps_anomaly','impossible GPS jump ignored',$lat,$lng); notify_admin("Load #{$L['id']}: suspicious GPS jump ignored (possible location spoofing)."); } }
  else{ $prev=['lat'=>$lat,'lng'=>$lng,'ts'=>$ts]; $last=[$lat,$lng]; } }
 if($last){ $r=q('SELECT status,plat,plng,dlat,dlng,shipper_id,owner_id FROM loads WHERE id=?',[$L['id']])->fetch();
  if($r['status']==='in_transit'){ dev_check($L['id'],$last[0],$last[1]);
   if(hav_km($last[0],$last[1],$r['dlat'],$r['dlng'])<ARRIVE_KM) once_ev($L['id'],'near_drop','',$last[0],$last[1],[$r['shipper_id']],"Load #{$L['id']}: the truck is arriving at the drop-off. Share your delivery code with the receiver."); }
  elseif($r['status']==='assigned' && hav_km($last[0],$last[1],$r['plat'],$r['plng'])<ARRIVE_KM) once_ev($L['id'],'near_pickup','',$last[0],$last[1],[$r['shipper_id']],"Load #{$L['id']}: the driver is arriving at the pickup. Have your pickup code ready."); }
 return $n; }
function live_state($id,$since=0){ $l=q('SELECT status,route,dlat,dlng,plat,plng FROM loads WHERE id=?',[$id])->fetch(); if(!$l) return null;
 $cols="id,lat,lng,acc,spd,hdg,CAST(strftime('%s',t) AS INT) ts";
 $p=array_reverse(q("SELECT $cols FROM pings WHERE load_id=? AND flag=0 AND id>? ORDER BY id DESC LIMIT 400",[$id,(int)$since])->fetchAll());
 $last=q("SELECT $cols FROM pings WHERE load_id=? AND flag=0 ORDER BY id DESC LIMIT 1",[$id])->fetch();
 $o=['status'=>$l['status'],'pings'=>$p,'last'=>$last?:null,'age'=>null,'target'=>$l['status']==='assigned'?'pickup':'drop','remaining_km'=>null,'eta_min'=>null,'progress'=>null,'route'=>$l['status']==='delivered'?null:(json_decode($l['route']??'',true)?:null),'pickup'=>[(float)$l['plat'],(float)$l['plng']],'drop'=>[(float)$l['dlat'],(float)$l['dlng']],'now'=>time()];
 if($last&&$l['status']!=='delivered'){ $o['age']=time()-(int)$last['ts'];
  $sp=q('SELECT AVG(spd) a FROM (SELECT spd FROM pings WHERE load_id=? AND flag=0 AND spd>1.5 ORDER BY id DESC LIMIT 6)',[$id])->fetch()['a']; $kmh=$sp?max(25,min(90,$sp*3.6)):50;
  if($l['status']==='in_transit'){ $rl=route_left(json_decode($l['route']??'',true),$last['lat'],$last['lng']); if($rl){ $rem=$rl[0]; $o['progress']=$rl[1]>0?round(max(0,min(1,1-$rem/$rl[1]))*100):null; } else $rem=hav_km($last['lat'],$last['lng'],$l['dlat'],$l['dlng'])*1.25; }
  else $rem=hav_km($last['lat'],$last['lng'],$l['plat'],$l['plng'])*1.25;
  $o['remaining_km']=round($rem,1); $o['eta_min']=(int)round($rem/$kmh*60); }
 return $o; }

// ===== v4: privacy rights (Cyber and Data Protection Act) =====
function forget_user($id){ $dir=dirname(DB_FILE).'/uploads/';
 foreach(q('SELECT file FROM docs WHERE user_id=?',[$id])->fetchAll() as $f) @unlink($dir.basename($f['file']));
 foreach(q('SELECT file FROM truck_photos WHERE owner_id=?',[$id])->fetchAll() as $f) @unlink($dir.basename($f['file']));
 q('DELETE FROM docs WHERE user_id=?',[$id]); q('DELETE FROM truck_photos WHERE owner_id=?',[$id]); q('DELETE FROM trucks WHERE owner_id=?',[$id]); q('DELETE FROM bids WHERE owner_id=?',[$id]);
 q('DELETE FROM notifs WHERE user_id=?',[$id]); q('DELETE FROM resets WHERE user_id=?',[$id]); q('DELETE FROM totp WHERE user_id=?',[$id]);
 q('DELETE FROM vehicles WHERE user_id=?',[$id]); q('DELETE FROM lanes WHERE user_id=?',[$id]); q('DELETE FROM feedback WHERE user_id=?',[$id]);
 q("UPDATE parcels SET status='cancelled' WHERE sender_id=? AND status='open' AND pay_status!='paid'",[$id]); q('UPDATE parcels SET rec_name=NULL,rec_id=NULL,rec_phone=NULL WHERE sender_id=? OR courier_id=?',[$id,$id]);
 q("UPDATE loads SET status='cancelled' WHERE shipper_id=? AND status='open' AND pay_status!='paid'",[$id]);
 q("UPDATE users SET name='Deleted user',email=?,phone=NULL,pass=?,verified=0,deleted=1 WHERE id=?",['deleted-'.$id.'@invalid.local',password_hash(bin2hex(random_bytes(16)),PASSWORD_DEFAULT),$id]); }

// ===== v5: schema =====
foreach(["ALTER TABLE loads ADD COLUMN service_fee REAL DEFAULT 0","ALTER TABLE loads ADD COLUMN fee_discount REAL DEFAULT 0","ALTER TABLE loads ADD COLUMN flex INT DEFAULT 0",
 "ALTER TABLE users ADD COLUMN ref_code TEXT","ALTER TABLE users ADD COLUMN referred_by INT","ALTER TABLE users ADD COLUMN ref_done INT DEFAULT 0","ALTER TABLE users ADD COLUMN founder INT DEFAULT 0",
 "ALTER TABLE payouts ADD COLUMN kind TEXT DEFAULT 'load'"] as $s){ try{$db->exec($s);}catch(Exception $e){} }
$db->exec("CREATE TABLE IF NOT EXISTS zones(id INTEGER PRIMARY KEY,town TEXT,name TEXT,address TEXT,lat REAL,lng REAL,active INT DEFAULT 1);
CREATE TABLE IF NOT EXISTS zone_km(a INT,b INT,km REAL,PRIMARY KEY(a,b));
CREATE TABLE IF NOT EXISTS vehicles(id INTEGER PRIMARY KEY,user_id INT,plate TEXT,kind TEXT DEFAULT 'bus',driver_name TEXT,driver_phone TEXT,route_from TEXT,route_to TEXT,status TEXT DEFAULT 'pending',created TEXT DEFAULT CURRENT_TIMESTAMP);
CREATE UNIQUE INDEX IF NOT EXISTS u_veh_plate ON vehicles(plate);
CREATE TABLE IF NOT EXISTS parcels(id INTEGER PRIMARY KEY,sender_id INT,courier_id INT,vehicle_id INT,from_zone INT,to_zone INT,descr TEXT,size TEXT,weight_kg REAL,value REAL DEFAULT 0,distance REAL,base REAL,service_fee REAL DEFAULT 0,fee_discount REAL DEFAULT 0,price REAL,payout REAL,
 status TEXT DEFAULT 'open',pay_status TEXT DEFAULT 'unpaid',pay_method TEXT,rec_name TEXT,rec_id TEXT,rec_phone TEXT,ready_time TEXT,pickup_pin TEXT,delivery_pin TEXT,rating INT,review TEXT,created TEXT DEFAULT CURRENT_TIMESTAMP,picked_at TEXT,delivered_at TEXT);
CREATE TABLE IF NOT EXISTS pevents(id INTEGER PRIMARY KEY,parcel_id INT,kind TEXT,note TEXT,t TEXT DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE IF NOT EXISTS lanes(id INTEGER PRIMARY KEY,user_id INT,from_town TEXT,to_town TEXT,created TEXT DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE IF NOT EXISTS feedback(id INTEGER PRIMARY KEY,user_id INT,kind TEXT,ref_id INT,fair INT,wait INT,note TEXT,created TEXT DEFAULT CURRENT_TIMESTAMP,UNIQUE(user_id,kind,ref_id));
CREATE TABLE IF NOT EXISTS corridor_adj(id INTEGER PRIMARY KEY,from_town TEXT,to_town TEXT,mult REAL,UNIQUE(from_town,to_town));
CREATE TABLE IF NOT EXISTS interest(id INTEGER PRIMARY KEY,name TEXT,phone TEXT UNIQUE,town TEXT,vehicle TEXT,route TEXT,created TEXT DEFAULT CURRENT_TIMESTAMP);
CREATE INDEX IF NOT EXISTS i_parcels_sender ON parcels(sender_id);CREATE INDEX IF NOT EXISTS i_parcels_courier ON parcels(courier_id);CREATE INDEX IF NOT EXISTS i_parcels_status ON parcels(status,pay_status);
CREATE INDEX IF NOT EXISTS i_lanes_user ON lanes(user_id);CREATE INDEX IF NOT EXISTS i_veh_user ON vehicles(user_id);CREATE UNIQUE INDEX IF NOT EXISTS u_users_ref ON users(ref_code) WHERE ref_code IS NOT NULL;");
// Starter drop-off zones (one per town, at the town centre). ADMIN: open the Zones panel and replace each with the real spot (a bus terminus, a partner shop...).
if(!$db->query('SELECT 1 FROM zones LIMIT 1')->fetch()){
 foreach([['Harare','Main bus terminus','Harare',-17.8292,31.0522],['Harare','Mbare Musika (south)','Mbare, Harare',-17.8575,31.0436],['Chitungwiza','Town centre bus stop','Chitungwiza',-18.0127,31.0756],['Bulawayo','Main bus terminus','Bulawayo',-20.1325,28.6265],
  ['Mutare','Main bus terminus','Mutare',-18.9707,32.6709],['Gweru','Main bus terminus','Gweru',-19.45,29.8167],['Masvingo','Main bus terminus','Masvingo',-20.0744,30.8328],['Kwekwe','Main bus terminus','Kwekwe',-18.9281,29.8149],
  ['Kadoma','Main bus terminus','Kadoma',-18.3333,29.9167],['Chinhoyi','Main bus terminus','Chinhoyi',-17.3667,30.2],['Marondera','Main bus terminus','Marondera',-18.1853,31.5519],['Bindura','Main bus terminus','Bindura',-17.3019,31.3306],
  ['Victoria Falls','Main bus terminus','Victoria Falls',-17.9243,25.8572],['Beitbridge','Main bus terminus','Beitbridge',-22.2167,30.0]] as $z)
  $db->prepare('INSERT INTO zones(town,name,address,lat,lng) VALUES(?,?,?,?,?)')->execute($z); }

// ===== v5: service fee + convenience discounts =====
function town_of($s){ return strtolower(trim(explode(',',(string)$s)[0])); }
function corridor_mult($from,$to){ $r=q('SELECT mult FROM corridor_adj WHERE from_town=? AND to_town=?',[town_of($from),town_of($to)])->fetch(); return $r?(float)$r['mult']:1.0; }
function fee_calc($uid,$base,$kind='load',$flex=false,$ptime='',$self=0){ $par=$kind==='parcel'; $pct=$par?EXPRESS_SERVICE_FEE_PCT:SERVICE_FEE_PCT; $min=$par?EXPRESS_SERVICE_FEE_MIN:SERVICE_FEE_MIN;
 $gross=round(max($min,$base*$pct),2); $d=0.0; $why=[];
 $c=q("SELECT (SELECT COUNT(*) FROM loads WHERE shipper_id=? AND status!='cancelled' AND id!=?)+(SELECT COUNT(*) FROM parcels WHERE sender_id=? AND status!='cancelled' AND id!=?) prior,
  (SELECT COUNT(*) FROM loads WHERE shipper_id=? AND status='delivered')+(SELECT COUNT(*) FROM parcels WHERE sender_id=? AND status='delivered') done",[$uid,$par?0:$self,$uid,$par?$self:0,$uid,$uid])->fetch();
 if((int)$c['prior']===0){ $d+=DISC_WELCOME; $why[]=['First booking',DISC_WELCOME]; }
 if(!$par){ if($flex){ $d+=DISC_FLEX; $why[]=['Flexible pickup window',DISC_FLEX]; }
  $ts=$ptime!==''?strtotime($ptime):false; if($ts && $ts>=time()+ADVANCE_HOURS*3600){ $d+=DISC_ADVANCE; $why[]=['Booked '.(ADVANCE_HOURS/24).'+ days ahead',DISC_ADVANCE]; } }
 foreach(LOYALTY_TIERS as $tier) if((int)$c['done']>=$tier[0]){ $d+=$tier[1]; $why[]=[$tier[2].' loyalty',$tier[1]]; break; }
 $d=min(DISC_MAX,$d); $fee=round($gross*(1-$d),2);
 return ['gross'=>$gross,'fee'=>$fee,'saved'=>round($gross-$fee,2),'pct'=>(int)round($d*100),'why'=>$why]; }
function bid_rows($L,$rows){ foreach($rows as $i=>$x){ $f=fee_calc($L['shipper_id'],$x['price'],'load',!empty($L['flex']),(string)$L['pickup_time'],$L['id']); $rows[$i]['base']=$x['price']; $rows[$i]['fee']=$f['fee']; $rows[$i]['price']=round($x['price']+$f['fee']+(float)$L['premium'],2); } return $rows; }

// ===== v5: express parcels (buses / minivans) =====
function norm_phone($p){ $d=preg_replace('/\D/','',(string)$p); if($d==='') return ''; if($d[0]==='0'&&strlen($d)==10) return '+263'.substr($d,1); if(strpos($d,'263')===0) return '+'.$d; return '+'.$d; }
function norm_id($s){ return strtoupper(preg_replace('/[^A-Za-z0-9]/','',(string)$s)); }
function norm_plate($s){ return strtoupper(preg_replace('/[^A-Za-z0-9]/','',(string)$s)); }
function pev($id,$k,$n=''){ q('INSERT INTO pevents(parcel_id,kind,note) VALUES(?,?,?)',[$id,$k,$n]); }
function parcel_price($size,$km){ $r=EXPRESS_PRICING[$size]; return max(EXPRESS_MIN,round($r[0]+$r[1]*$km,2)); }
function zone_row($id){ return q('SELECT * FROM zones WHERE id=? AND active=1',[(int)$id])->fetch(); }
function zone_km($a,$b){ $r=q('SELECT km FROM zone_km WHERE a=? AND b=?',[$a['id'],$b['id']])->fetch(); if($r) return (float)$r['km']; $km=road_km($a['lat'],$a['lng'],$b['lat'],$b['lng']); q('INSERT OR REPLACE INTO zone_km(a,b,km) VALUES(?,?,?)',[$a['id'],$b['id'],$km]); return $km; }
function ppin_check($id,$given,$real){ $k='ppin:'.$id; if(q('SELECT COUNT(*) c FROM rate WHERE k=? AND t>?',[$k,time()-1800])->fetch()['c']>=5) out(['error'=>'Too many wrong codes. Try again in 30 minutes or contact support.'],429);
 if(!$real||!hash_equals((string)$real,preg_replace('/\D/','',(string)$given))){ q('INSERT INTO rate(k,t) VALUES(?,?)',[$k,time()]); pev($id,'pin_fail'); out(['error'=>'That code is not correct'],422); } }
function mk_parcel_payout($id){ q("INSERT INTO payouts(load_id,owner_id,amount,due,kind) SELECT id,courier_id,payout,date('now','+".PAYOUT_DAYS." day'),'parcel' FROM parcels WHERE id=? AND courier_id IS NOT NULL AND id NOT IN(SELECT load_id FROM payouts WHERE kind='parcel')",[$id]); }
function sms_only($phone,$msg){ if($phone) send_sms($phone,$msg); }

// ===== v5: truckers: lanes (routes they run), alerts, founding membership, referrals =====
function lane_users($from,$to,$role){ $f=town_of($from); $t=town_of($to);
 return array_column(q("SELECT DISTINCT l.user_id FROM lanes l JOIN users u ON u.id=l.user_id WHERE u.role=? AND COALESCE(u.deleted,0)=0 AND ((lower(l.from_town)=? AND lower(l.to_town)=?) OR (lower(l.from_town)=? AND lower(l.to_town)=?)) LIMIT 30",[$role,$f,$t,$t,$f])->fetchAll(),'user_id'); }
function lane_alert($id){ $L=q('SELECT pickup,dropoff FROM loads WHERE id=?',[$id])->fetch(); if(!$L||q("SELECT 1 FROM events WHERE load_id=? AND kind='lane_alert'",[$id])->fetch()) return; log_ev($id,'lane_alert');
 foreach(lane_users($L['pickup'],$L['dropoff'],'owner') as $o) notify($o,'New load on your route: '.ucwords(town_of($L['pickup'])).' to '.ucwords(town_of($L['dropoff'])).'. Open your portal to see it.'); }
function parcel_alert($id){ $P=q('SELECT fz.town f,tz.town t FROM parcels p JOIN zones fz ON fz.id=p.from_zone JOIN zones tz ON tz.id=p.to_zone WHERE p.id=?',[$id])->fetch(); if(!$P||q("SELECT 1 FROM pevents WHERE parcel_id=? AND kind='lane_alert'",[$id])->fetch()) return; pev($id,'lane_alert');
 foreach(lane_users($P['f'],$P['t'],'courier') as $o) notify($o,'New parcel on your route: '.$P['f'].' to '.$P['t'].'. Open your portal to take it.'); }
function ensure_ref($uid){ $r=q('SELECT ref_code FROM users WHERE id=?',[$uid])->fetch(); if($r&&$r['ref_code']) return $r['ref_code'];
 for($i=0;$i<8;$i++){ $c='T'.strtoupper(substr(bin2hex(random_bytes(3)),0,6)); try{ q('UPDATE users SET ref_code=? WHERE id=?',[$c,$uid]); return $c; }catch(Exception $e){} } return ''; }
function give_pro($uid,$months){ $x=q('SELECT pro_until FROM users WHERE id=?',[$uid])->fetch(); $to=date('Y-m-d',strtotime(max(date('Y-m-d'),(string)($x['pro_until']??''))." +$months month")); q('UPDATE users SET pro_until=? WHERE id=?',[$to,$uid]); return $to; }
function grant_founder($uid,$role){ $r=q('SELECT founder FROM users WHERE id=?',[$uid])->fetch(); if(!$r||$r['founder']) return;
 if(q('SELECT COUNT(*) c FROM users WHERE founder=1 AND role=?',[$role])->fetch()['c']>=FOUNDING_LIMIT) return;
 q('UPDATE users SET founder=1 WHERE id=?',[$uid]); $to=give_pro($uid,FOUNDING_PRO_MONTHS); notify($uid,"Welcome, Founding member! You get free Pro membership until $to (free same-day payouts and a Pro badge)."); }
function after_first_delivery($uid){ if(!$uid) return; $r=q('SELECT referred_by,ref_done FROM users WHERE id=?',[$uid])->fetch(); if(!$r||!$r['referred_by']||$r['ref_done']) return;
 q('UPDATE users SET ref_done=1 WHERE id=?',[$uid]); $a=give_pro($r['referred_by'],REFERRAL_PRO_MONTHS); $b=give_pro($uid,REFERRAL_PRO_MONTHS);
 notify($r['referred_by'],"A trucker you invited completed their first trip. Thank you! Your free Pro is extended to $a."); notify($uid,"You completed your first trip. As a thank you, your free Pro is extended to $b."); }
function parcel_paid($id,$how){ $p=q('SELECT sender_id,pay_status,status FROM parcels WHERE id=?',[$id])->fetch(); if(!$p||$p['pay_status']==='paid') return;
 q("UPDATE parcels SET pay_status='paid' WHERE id=?",[$id]); pev($id,'paid',$how); notify($p['sender_id'],"Payment received for parcel #$id. We are finding a bus or minivan for it."); notify_admin("Parcel #$id paid ($how)."); if($p['status']==='open') parcel_alert($id); }
function shipper_counts($uid){ return q("SELECT (SELECT COUNT(*) FROM loads WHERE shipper_id=? AND status!='cancelled')+(SELECT COUNT(*) FROM parcels WHERE sender_id=? AND status!='cancelled') prior,
 (SELECT COUNT(*) FROM loads WHERE shipper_id=? AND status='delivered')+(SELECT COUNT(*) FROM parcels WHERE sender_id=? AND status='delivered') done",[$uid,$uid,$uid,$uid])->fetch(); }
function id_tail($s){ $d=preg_replace('/\D/','',(string)$s); return strlen($d)>=4?substr($d,-4):substr(norm_id($s),-4); }
function id_tail_in($given,$real){ $g=ctype_digit($real)?preg_replace('/\D/','',(string)$given):norm_id($given); return strlen($g)>=4?substr($g,-4):$g; }
