<?php // Run every 10 minutes from cPanel Cron Jobs:  php /home/USER/public_html/cron.php
if(PHP_SAPI!=='cli'){ http_response_code(403); exit('CLI only'); }
require __DIR__.'/config.php';
$db=new PDO('sqlite:'.DB_FILE); $db->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION); $db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE,PDO::FETCH_ASSOC);
function q($s,$p=[]){ global $db; $x=$db->prepare($s); $x->execute($p); return $x; } function out($d){ echo json_encode($d); exit; }
require __DIR__.'/lib.php';
// warn owners 30, 7 and 1 days before a document expires
foreach(q("SELECT DISTINCT user_id FROM docs WHERE status='approved' AND expires IN(date('now','+30 day'),date('now','+7 day'),date('now','+1 day'))")->fetchAll() as $r)
  notify($r['user_id'],'One of your Halo Stack Transport documents expires soon. Please upload a renewed copy in your portal.');
// pause owners whose required documents have expired
foreach(q("SELECT id FROM users WHERE role='owner' AND verified=1")->fetchAll() as $o) if(!owner_ok($o['id'])){
  q('UPDATE users SET verified=0 WHERE id=?',[$o['id']]); notify($o['id'],'A required document has expired, so you cannot accept loads. Upload a renewed copy to continue.'); }

// v2: GPS signal lost during a trip
foreach(q("SELECT l.id,l.shipper_id,(SELECT MAX(strftime('%s',t)) FROM pings WHERE load_id=l.id) lp FROM loads l WHERE status='in_transit'")->fetchAll() as $x)
 if($x['lp'] && time()-$x['lp']>SIGNAL_LOST_MIN*60 && !q("SELECT 1 FROM events WHERE load_id=? AND kind='signal_lost' AND t>datetime('now','-1 hour')",[$x['id']])->fetch()){
  log_ev($x['id'],'signal_lost'); notify($x['shipper_id'],"Load #{$x['id']}: no GPS update for ".SIGNAL_LOST_MIN." minutes. We are contacting the driver."); notify_admin("Load #{$x['id']}: GPS signal lost."); }
// overdue customer invoices and owner payouts due
foreach(q("SELECT id FROM loads WHERE pay_status='invoiced' AND due_date<date('now')")->fetchAll() as $o) notify_admin("Invoice for load #{$o['id']} is overdue.");
$n=q("SELECT COUNT(*) c FROM payouts WHERE status='pending' AND due<=date('now')")->fetch()['c']; if($n) notify_admin("$n truck owner payout(s) are due.");

// v4: data retention (Cyber and Data Protection Act: keep personal data no longer than necessary)
q("DELETE FROM pings WHERE load_id IN(SELECT id FROM loads WHERE status='delivered' AND delivered_at IS NOT NULL AND delivered_at<datetime('now','-".(int)PING_RETENTION_DAYS." day'))");
q("DELETE FROM resets WHERE exp<?",[time()]); q("DELETE FROM audit WHERE t<datetime('now','-24 month')");

// v5: Express data minimisation + nudges
q("UPDATE parcels SET rec_id=NULL WHERE rec_id IS NOT NULL AND status IN('delivered','cancelled') AND COALESCE(delivered_at,created)<datetime('now','-".(int)PARCEL_PII_DAYS." day')");
q("UPDATE parcels SET rec_phone=NULL WHERE rec_phone IS NOT NULL AND status IN('delivered','cancelled') AND COALESCE(delivered_at,created)<datetime('now','-".(int)PING_RETENTION_DAYS." day')");
$n=q("SELECT COUNT(*) c FROM parcels WHERE status='open' AND pay_status='paid' AND created<datetime('now','-6 hour')")->fetch()['c']; if($n) notify_admin("$n paid parcel(s) have waited 6+ hours for a bus or minivan. Check the Express panel.");
$n=q("SELECT COUNT(*) c FROM vehicles WHERE status='pending' AND created<datetime('now','-1 day')")->fetch()['c']; if($n) notify_admin("$n bus/minivan registration(s) have waited over a day for approval.");
