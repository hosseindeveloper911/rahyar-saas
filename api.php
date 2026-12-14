<?php
require __DIR__.'/config.php';
ini_set('display_errors','0');
date_default_timezone_set(TIMEZONE);
set_exception_handler(function($e){http_response_code(500);header('Content-Type: application/json; charset=utf-8');echo json_encode(['error'=>'خطای سرور'.(DEBUG?': '.$e->getMessage().' @'.basename($e->getFile()).':'.$e->getLine():'')],JSON_UNESCAPED_UNICODE);});
function early(string $m){http_response_code(500);header('Content-Type: application/json; charset=utf-8');echo json_encode(['error'=>$m],JSON_UNESCAPED_UNICODE);exit;}
if(PHP_VERSION_ID<80000)early('نسخهٔ PHP باید ۸ یا بالاتر باشد.');
if(!extension_loaded('pdo_sqlite'))early('افزونهٔ pdo_sqlite در PHP فعال نیست.');
$life=2592000;ini_set('session.gc_maxlifetime',(string)$life);
session_set_cookie_params(['lifetime'=>$life,'httponly'=>true,'samesite'=>'Lax','secure'=>!empty($_SERVER['HTTPS'])]);
if(!@session_start())early('نشست PHP شروع نشد؛ مسیر ذخیرهٔ session قابل نوشتن نیست.');
header('Content-Type: application/json; charset=utf-8');header('X-Content-Type-Options: nosniff');header('X-Frame-Options: DENY');header('Referrer-Policy: same-origin');
function out($d,int $c=200){http_response_code($c);echo json_encode($d,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);exit;}
function fail(string $m,int $c=400){out(['error'=>$m],$c);}
if(!is_dir(dirname(DB_PATH)))@mkdir(dirname(DB_PATH),0750,true);
if(!is_writable(dirname(DB_PATH)))early('پوشهٔ data قابل نوشتن نیست؛ دسترسی نوشتن بدهید.');
$db=new PDO('sqlite:'.DB_PATH);
$db->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
$db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE,PDO::FETCH_ASSOC);
$db->exec('PRAGMA foreign_keys=ON;PRAGMA journal_mode=WAL;PRAGMA busy_timeout=5000;');
// ---------- ابزارها ----------
function now():string{return date('Y-m-d H:i:s');}
function ip():string{return $_SERVER['REMOTE_ADDR']??'';}
function body():array{static $b;return $b??=(json_decode(file_get_contents('php://input')?:'[]',true)?:[]);}
function q(string $sql,array $p=[]):PDOStatement{global $db;$s=$db->prepare($sql);$s->execute($p);return $s;}
function one(string $sql,array $p=[]){return q($sql,$p)->fetch()?:null;}
function all(string $sql,array $p=[]):array{return q($sql,$p)->fetchAll();}
function val(string $sql,array $p=[]){$r=q($sql,$p)->fetch(PDO::FETCH_NUM);return $r?$r[0]:null;}
function lastid():int{global $db;return (int)$db->lastInsertId();}
function hascol(string $t,string $c):bool{foreach(all("PRAGMA table_info($t)") as $r)if($r['name']===$c)return true;return false;}
function addcol(string $t,string $c,string $d){global $db;if(!hascol($t,$c))$db->exec("ALTER TABLE $t ADD COLUMN $c $d");}
// ---------- مهاجرت دیتابیس (با داده‌های نسخهٔ ۱ سازگار است) ----------
if((int)$db->query('PRAGMA user_version')->fetchColumn()<2){
 $db->exec("CREATE TABLE IF NOT EXISTS users(id INTEGER PRIMARY KEY,name TEXT,email TEXT UNIQUE,pass TEXT,role TEXT DEFAULT 'user',plan TEXT DEFAULT 'free',plan_expires TEXT,active INTEGER DEFAULT 1,created TEXT);
CREATE TABLE IF NOT EXISTS orders(id INTEGER PRIMARY KEY,code TEXT UNIQUE,user_id INTEGER,plan TEXT,amount INTEGER,method TEXT,ref TEXT,authority TEXT,status TEXT DEFAULT 'pending',note TEXT,created TEXT,decided TEXT);
CREATE TABLE IF NOT EXISTS tasks(id INTEGER PRIMARY KEY,user_id INTEGER,title TEXT,notes TEXT,due TEXT,priority TEXT DEFAULT 'medium',category TEXT,tags TEXT,status TEXT DEFAULT 'todo',created TEXT,done_at TEXT);
CREATE TABLE IF NOT EXISTS habits(id INTEGER PRIMARY KEY,user_id INTEGER,name TEXT,emoji TEXT,target INTEGER DEFAULT 7,created TEXT);
CREATE TABLE IF NOT EXISTS habit_logs(habit_id INTEGER,user_id INTEGER,day TEXT,PRIMARY KEY(habit_id,day));
CREATE TABLE IF NOT EXISTS goals(id INTEGER PRIMARY KEY,user_id INTEGER,title TEXT,target_value REAL DEFAULT 100,current_value REAL DEFAULT 0,deadline TEXT,created TEXT);
CREATE TABLE IF NOT EXISTS notes(id INTEGER PRIMARY KEY,user_id INTEGER,title TEXT,body TEXT,color TEXT DEFAULT '#fff3b0',pinned INTEGER DEFAULT 0,created TEXT,updated TEXT);
CREATE TABLE IF NOT EXISTS pomodoro(id INTEGER PRIMARY KEY,user_id INTEGER,minutes INTEGER,label TEXT,created TEXT);
CREATE TABLE IF NOT EXISTS attempts(ip TEXT,ts INTEGER);
CREATE TABLE IF NOT EXISTS settings(k TEXT PRIMARY KEY,v TEXT);
CREATE TABLE IF NOT EXISTS plans(k TEXT PRIMARY KEY,name TEXT,price INTEGER,limits TEXT,sort INTEGER DEFAULT 0,active INTEGER DEFAULT 1,featured INTEGER DEFAULT 0);
CREATE TABLE IF NOT EXISTS coupons(id INTEGER PRIMARY KEY,code TEXT UNIQUE,type TEXT,value INTEGER,max_uses INTEGER DEFAULT 0,used INTEGER DEFAULT 0,expires TEXT,plans TEXT,active INTEGER DEFAULT 1,created TEXT);
CREATE TABLE IF NOT EXISTS tickets(id INTEGER PRIMARY KEY,user_id INTEGER,subject TEXT,status TEXT DEFAULT 'open',priority TEXT DEFAULT 'normal',created TEXT,updated TEXT);
CREATE TABLE IF NOT EXISTS ticket_msgs(id INTEGER PRIMARY KEY,ticket_id INTEGER,user_id INTEGER,is_admin INTEGER DEFAULT 0,body TEXT,created TEXT);
CREATE TABLE IF NOT EXISTS notifs(id INTEGER PRIMARY KEY,user_id INTEGER,title TEXT,body TEXT,seen INTEGER DEFAULT 0,created TEXT);
CREATE TABLE IF NOT EXISTS audit(id INTEGER PRIMARY KEY,user_id INTEGER,action TEXT,detail TEXT,ip TEXT,created TEXT);");
 addcol('users','last_login','TEXT');addcol('users','admin_note','TEXT');
 addcol('orders','months','INTEGER DEFAULT 1');addcol('orders','coupon','TEXT');addcol('orders','discount','INTEGER DEFAULT 0');
 addcol('tasks','sub',"TEXT DEFAULT '[]'");addcol('tasks','repeat',"TEXT DEFAULT ''");addcol('attempts','k',"TEXT DEFAULT 'login'");
 $db->exec('CREATE INDEX IF NOT EXISTS i_tasks ON tasks(user_id,status);CREATE INDEX IF NOT EXISTS i_tasks_done ON tasks(user_id,done_at);CREATE INDEX IF NOT EXISTS i_orders ON orders(user_id,status);CREATE INDEX IF NOT EXISTS i_notifs ON notifs(user_id,seen);CREATE INDEX IF NOT EXISTS i_audit ON audit(created);CREATE INDEX IF NOT EXISTS i_pomo ON pomodoro(user_id,created);CREATE INDEX IF NOT EXISTS i_hl ON habit_logs(user_id,day);CREATE INDEX IF NOT EXISTS i_tm ON ticket_msgs(ticket_id)');
 foreach(DEFAULT_SETTINGS as $k=>$v)q('INSERT OR IGNORE INTO settings(k,v) VALUES(?,?)',[$k,$v]);
 $i=0;foreach(DEFAULT_PLANS as $k=>$p)q('INSERT OR IGNORE INTO plans(k,name,price,limits,sort,featured) VALUES(?,?,?,?,?,?)',[$k,$p[0],$p[1],json_encode($p[2]),$i++,$p[3]]);
 if(!(int)val('SELECT COUNT(*) FROM users'))q("INSERT INTO users(name,email,pass,role,plan,created) VALUES('مدیر',?,?,'admin','business',?)",[ADMIN_EMAIL,password_hash(ADMIN_PASSWORD,PASSWORD_DEFAULT),now()]);
 $db->exec('PRAGMA user_version=2');
}
function setting(string $k,$d=''){static $c=null;if($c===null){$c=[];foreach(all('SELECT k,v FROM settings') as $r)$c[$r['k']]=$r['v'];}return $c[$k]??$d;}
function plans(bool $all=false):array{static $c=null;if($c===null){$c=[];foreach(all('SELECT * FROM plans ORDER BY sort,price') as $r)$c[$r['k']]=['key'=>$r['k'],'name'=>$r['name'],'price'=>(int)$r['price'],'limits'=>json_decode((string)$r['limits'],true)?:[],'active'=>(int)$r['active'],'featured'=>(int)$r['featured']];}return $all?$c:array_filter($c,fn($p)=>$p['active']);}
function plan_of(string $k){$p=plans(true);return $p[$k]??$p['free'];}
function user(){static $u=false;if($u===false)$u=isset($_SESSION['uid'])?one('SELECT * FROM users WHERE id=? AND active=1',[$_SESSION['uid']]):null;return $u;}
function need(){$u=user();if(!$u)fail('ابتدا وارد شوید.',401);return $u;}
function admin(){$u=need();if($u['role']!=='admin')fail('دسترسی ندارید.',403);return $u;}
function plan_key(array $u):string{return($u['plan']!=='free'&&$u['plan_expires']&&$u['plan_expires']<now())?'free':$u['plan'];}
function limits(array $u):array{return plan_of(plan_key($u))['limits'];}
function feature(array $u,string $f){if(empty(limits($u)[$f]))fail('این قابلیت در پلن فعلی شما فعال نیست. پلن را ارتقا دهید.',402);}
function audit(string $a,string $d='',$uid=null){q('INSERT INTO audit(user_id,action,detail,ip,created) VALUES(?,?,?,?,?)',[$uid??(user()['id']??null),$a,mb_substr($d,0,300),ip(),now()]);}
function notify(int $uid,string $t,string $b=''){q('INSERT INTO notifs(user_id,title,body,created) VALUES(?,?,?,?)',[$uid,mb_substr($t,0,120),mb_substr($b,0,600),now()]);}
function uiuser(?array $u):?array{if(!$u)return null;$use=[];foreach(['tasks','habits','goals','notes'] as $t)$use[$t]=(int)val("SELECT COUNT(*) FROM $t WHERE user_id=?",[$u['id']]);
 return['id'=>(int)$u['id'],'name'=>$u['name'],'email'=>$u['email'],'role'=>$u['role'],'plan'=>plan_key($u),'plan_expires'=>$u['plan_expires'],'limits'=>limits($u),'usage'=>$use,'unread'=>(int)val('SELECT COUNT(*) FROM notifs WHERE user_id=? AND seen=0',[$u['id']])];}
function site_info():array{return['name'=>setting('site_name','راهیار'),'registration'=>(int)setting('registration','1'),'maintenance'=>(int)setting('maintenance','0'),'banner'=>setting('banner_on','0')==='1'?setting('banner',''):'','support'=>setting('support_email',''),'disc3'=>(int)setting('disc_3','10'),'disc12'=>(int)setting('disc_12','25'),'gateway'=>gw_on()];}
function gw_on():bool{return setting('gateway','manual')==='zarinpal'&&setting('zarinpal_merchant','')!=='';}
function csv(string $name,array $rows){header('Content-Type: text/csv; charset=utf-8');header("Content-Disposition: attachment; filename=$name");echo "\xEF\xBB\xBF";$o=fopen('php://output','w');if($rows){fputcsv($o,array_keys($rows[0]),',','"','\\');foreach($rows as $r)fputcsv($o,$r,',','"','\\');}exit;}
function page_args(int $per=40):array{$p=max(1,(int)($_GET['page']??1));return[$p,$per,($p-1)*$per];}
function paged(string $from,string $where,array $p,string $cols,string $order,int $per=40):array{[$pg,$per,$off]=page_args($per);$t=(int)val("SELECT COUNT(*) FROM $from WHERE $where",$p);
 return['rows'=>all("SELECT $cols FROM $from WHERE $where ORDER BY $order LIMIT $per OFFSET $off",$p),'total'=>$t,'page'=>$pg,'pages'=>max(1,(int)ceil($t/$per))];}
function like(string $s):string{return '%'.str_replace(['%','_'],['\\%','\\_'],$s).'%';}
$a=$_GET['a']??'';
if(!isset($_SESSION['csrf']))$_SESSION['csrf']=bin2hex(random_bytes(16));
if($_SERVER['REQUEST_METHOD']==='POST'&&!hash_equals($_SESSION['csrf'],$_SERVER['HTTP_X_CSRF']??''))fail('نشست نامعتبر است؛ صفحه را تازه کنید.',419);
// ---------- عمومی و احراز هویت ----------
if($a==='public')out(['plans'=>array_values(plans()),'site'=>site_info()]);
if($a==='me'){$u=user();out(['csrf'=>$_SESSION['csrf'],'user'=>uiuser($u),'plans'=>array_values(plans()),'site'=>site_info(),'pay'=>$u?['card'=>setting('card'),'owner'=>setting('card_owner'),'gateway'=>gw_on()]:null]);}
if($a==='track'){$o=one('SELECT code,plan,status,created,decided,note FROM orders WHERE code=?',[strtoupper(trim((string)($_GET['code']??'')))]);$o?out($o):fail('سفارشی با این کد پیدا نشد.',404);}
if($a==='register'||$a==='login'){
 $k=$a==='register'?'reg':'login';$max=$k==='reg'?6:10;$win=$k==='reg'?3600:900;
 q('DELETE FROM attempts WHERE ts<?',[time()-3600]);
 if((int)val('SELECT COUNT(*) FROM attempts WHERE ip=? AND k=? AND ts>?',[ip(),$k,time()-$win])>=$max)fail('تلاش‌های زیاد؛ کمی بعد دوباره امتحان کنید.',429);
 $b=body();$email=strtolower(trim((string)($b['email']??'')));$pw=(string)($b['password']??'');
 if(!filter_var($email,FILTER_VALIDATE_EMAIL))fail('ایمیل معتبر نیست.');
 if($a==='register'){
  if(setting('registration','1')!=='1')fail('ثبت‌نام فعلاً بسته است.',403);
  $name=trim((string)($b['name']??''));if(mb_strlen($name)<2)fail('نام را وارد کنید.');if(strlen($pw)<8)fail('رمز عبور حداقل ۸ نویسه باشد.');
  if(one('SELECT id FROM users WHERE email=?',[$email]))fail('این ایمیل قبلاً ثبت شده است.');
  q('INSERT INTO attempts VALUES(?,?,?)',[ip(),time(),'reg']);
  q('INSERT INTO users(name,email,pass,created,last_login) VALUES(?,?,?,?,?)',[mb_substr($name,0,60),$email,password_hash($pw,PASSWORD_DEFAULT),now(),now()]);$id=lastid();
  if(setting('welcome_data','1')==='1'){$t=now();
   foreach([['اولین وظیفه‌ات را اینجا ویرایش کن','high'],['یک پومودورو ۲۵ دقیقه‌ای را امتحان کن','medium'],['از منوی هدف‌ها یک هدف بساز','low']] as $w)q('INSERT INTO tasks(user_id,title,priority,created) VALUES(?,?,?,?)',[$id,$w[0],$w[1],$t]);
   q('INSERT INTO habits(user_id,name,emoji,target,created) VALUES(?,?,?,?,?)',[$id,'مطالعهٔ روزانه','📖',7,$t]);
   q('INSERT INTO notes(user_id,title,body,color,pinned,created,updated) VALUES(?,?,?,?,?,?,?)',[$id,'خوش آمدی 👋','این یک یادداشت نمونه است؛ رنگش را عوض کن یا سنجاقش کن.','#cfe8ff',1,$t,$t]);
   notify($id,'به '.setting('site_name','راهیار').' خوش آمدی','چند نمونه وظیفه و عادت برایت ساختیم تا سریع شروع کنی.');}
  audit('register',$email,$id);
 }else{
  $u=one('SELECT * FROM users WHERE email=?',[$email]);
  if(!$u||!password_verify($pw,$u['pass'])){q('INSERT INTO attempts VALUES(?,?,?)',[ip(),time(),'login']);audit('login_fail',$email,$u['id']??null);fail('ایمیل یا رمز عبور اشتباه است.',401);}
  if(!$u['active'])fail('حساب شما مسدود شده است.',403);$id=(int)$u['id'];
  q('UPDATE users SET last_login=? WHERE id=?',[now(),$id]);audit('login','',$id);
 }
 session_regenerate_id(true);$_SESSION['uid']=$id;$_SESSION['csrf']=bin2hex(random_bytes(16));
 out(['csrf'=>$_SESSION['csrf'],'user'=>uiuser(one('SELECT * FROM users WHERE id=?',[$id]))]);
}
if($a==='logout'){session_destroy();out(['ok'=>1]);}
$u=need();$uid=(int)$u['id'];
if(setting('maintenance','0')==='1'&&$u['role']!=='admin')fail('سایت در حال به‌روزرسانی است؛ کمی بعد برگردید.',503);
// ---------- موجودیت‌ها ----------
const SPEC=[
 'tasks'=>['title'=>'s','notes'=>'s','due'=>'s','priority'=>'s','category'=>'s','tags'=>'s','status'=>'s','sub'=>'s','repeat'=>'s'],
 'habits'=>['name'=>'s','emoji'=>'s','target'=>'i'],
 'goals'=>['title'=>'s','target_value'=>'f','current_value'=>'f','deadline'=>'s'],
 'notes'=>['title'=>'s','body'=>'s','color'=>'s','pinned'=>'i'],
];
function clean(string $e,array $b):array{$r=[];foreach(SPEC[$e] as $k=>$t){if(!array_key_exists($k,$b))continue;$v=$b[$k];
 $r[$k]=$t==='i'?(int)$v:($t==='f'?(float)$v:mb_substr(trim((string)$v),0,$k==='body'||$k==='notes'?5000:($k==='sub'?4000:200)));}
 if(isset($r['priority'])&&!in_array($r['priority'],['low','medium','high']))$r['priority']='medium';
 if(isset($r['status'])&&!in_array($r['status'],['todo','doing','done']))$r['status']='todo';
 if(isset($r['repeat'])&&!in_array($r['repeat'],['','daily','weekly','monthly']))$r['repeat']='';
 if(isset($r['sub'])){$j=json_decode($r['sub'],true);$r['sub']=is_array($j)?json_encode(array_slice($j,0,30),JSON_UNESCAPED_UNICODE):'[]';}
 if(isset($r['color'])&&!preg_match('/^#[0-9a-f]{6}$/i',$r['color']))$r['color']='#fff3b0';
 if(isset($r['target']))$r['target']=max(1,min(7,$r['target']));
 return $r;}
if($a==='list'||$a==='save'||$a==='del'){
 $e=$_GET['e']??'';if(!isset(SPEC[$e]))fail('نامعتبر');
 if($a==='list'){
  $w='user_id=?';$p=[$uid];
  if($e==='tasks'){
   if(($s=trim($_GET['q']??''))!==''){$w.=" AND (title LIKE ? ESCAPE '\\' OR notes LIKE ? ESCAPE '\\' OR tags LIKE ? ESCAPE '\\' OR category LIKE ? ESCAPE '\\')";array_push($p,...array_fill(0,4,like($s)));}
   foreach(['status','priority','category'] as $f)if(($_GET[$f]??'')!==''){$w.=" AND $f=?";$p[]=$_GET[$f];}
   $o="CASE status WHEN 'done' THEN 1 ELSE 0 END,COALESCE(NULLIF(due,''),'9999'),id DESC";
  }else $o=$e==='notes'?'pinned DESC,updated DESC':'id DESC';
  $rows=all("SELECT * FROM $e WHERE $w ORDER BY $o",$p);
  if($e==='habits'){$lg=all('SELECT habit_id,day FROM habit_logs WHERE user_id=? AND day>=?',[$uid,date('Y-m-d',strtotime('-400 days'))]);$m=[];foreach($lg as $x)$m[$x['habit_id']][]=$x['day'];foreach($rows as &$r)$r['logs']=$m[$r['id']]??[];}
  out($rows);}
 if($a==='del'){$id=(int)($_GET['id']??0);q("DELETE FROM $e WHERE id=? AND user_id=?",[$id,$uid]);if($e==='habits')q('DELETE FROM habit_logs WHERE habit_id=? AND user_id=?',[$id,$uid]);out(['ok'=>1]);}
 $b=body();$d=clean($e,$b);$id=(int)($b['id']??0);
 if(($e==='tasks'&&empty($d['title'])&&!$id)||($e==='habits'&&empty($d['name']))||($e==='goals'&&empty($d['title'])))fail('عنوان را وارد کنید.');
 if($e==='tasks'&&(!empty($d['repeat'])||(!empty($d['sub'])&&$d['sub']!=='[]')))feature($u,'recur');
 if($e==='notes')$d['updated']=now();
 if($id){
  if($e==='tasks'&&isset($d['status'])){$old=one('SELECT * FROM tasks WHERE id=? AND user_id=?',[$id,$uid]);
   $d['done_at']=$d['status']==='done'?($old['done_at']?:now()):null;
   if($old&&$old['status']!=='done'&&$d['status']==='done'&&$old['repeat']){
    $step=['daily'=>'day','weekly'=>'week','monthly'=>'month'][$old['repeat']]??'day';$nd=$old['due']?date('Y-m-d\TH:i',strtotime($old['due'].' +1 '.$step)):'';
    $sub=array_map(fn($s)=>['t'=>$s['t']??'','d'=>false],json_decode((string)$old['sub'],true)?:[]);
    q('INSERT INTO tasks(user_id,title,notes,due,priority,category,tags,status,sub,repeat,created) VALUES(?,?,?,?,?,?,?,?,?,?,?)',[$uid,$old['title'],$old['notes'],$nd,$old['priority'],$old['category'],$old['tags'],'todo',json_encode($sub,JSON_UNESCAPED_UNICODE),$old['repeat'],now()]);}}
  if($d){$set=implode(',',array_map(fn($k)=>"$k=?",array_keys($d)));q("UPDATE $e SET $set WHERE id=? AND user_id=?",[...array_values($d),$id,$uid]);}
  out(['id'=>$id]);}
 $lim=limits($u)[$e]??-1;if($lim>=0&&(int)val("SELECT COUNT(*) FROM $e WHERE user_id=?",[$uid])>=$lim)fail("به سقف پلن خود رسیده‌اید ($lim مورد). برای افزایش محدودیت پلن را ارتقا دهید.",402);
 if($e==='tasks'&&($d['status']??'')==='done')$d['done_at']=now();
 $d['user_id']=$uid;$d['created']=now();$cols=implode(',',array_keys($d));
 q("INSERT INTO $e($cols) VALUES(".implode(',',array_fill(0,count($d),'?')).")",array_values($d));out(['id'=>lastid()]);
}
// ---------- عادت، پومودورو، خلاصه، گزارش، جست‌وجو ----------
if($a==='habit_toggle'){$b=body();$h=(int)$b['id'];$day=preg_match('/^\d{4}-\d{2}-\d{2}$/',(string)($b['day']??''))?$b['day']:date('Y-m-d');
 if(!one('SELECT id FROM habits WHERE id=? AND user_id=?',[$h,$uid]))fail('یافت نشد',404);
 $ex=one('SELECT 1 x FROM habit_logs WHERE habit_id=? AND day=?',[$h,$day]);
 $ex?q('DELETE FROM habit_logs WHERE habit_id=? AND day=?',[$h,$day]):q('INSERT INTO habit_logs VALUES(?,?,?)',[$h,$uid,$day]);out(['on'=>!$ex]);}
if($a==='pomo_add'){$b=body();q('INSERT INTO pomodoro(user_id,minutes,label,created) VALUES(?,?,?,?)',[$uid,max(1,min(240,(int)($b['minutes']??25))),mb_substr((string)($b['label']??''),0,80),now()]);out(['ok'=>1]);}
function day_counts(int $uid,int $n):array{$from=date('Y-m-d',strtotime('-'.($n-1).' days'));$r=[];
 for($i=$n-1;$i>=0;$i--)$r[date('Y-m-d',strtotime("-$i days"))]=['done'=>0,'habits'=>0,'focus'=>0];
 foreach(all('SELECT date(done_at) d,COUNT(*) c FROM tasks WHERE user_id=? AND done_at IS NOT NULL AND date(done_at)>=? GROUP BY 1',[$uid,$from]) as $x)if(isset($r[$x['d']]))$r[$x['d']]['done']=(int)$x['c'];
 foreach(all('SELECT day d,COUNT(*) c FROM habit_logs WHERE user_id=? AND day>=? GROUP BY 1',[$uid,$from]) as $x)if(isset($r[$x['d']]))$r[$x['d']]['habits']=(int)$x['c'];
 foreach(all('SELECT date(created) d,SUM(minutes) c FROM pomodoro WHERE user_id=? AND date(created)>=? GROUP BY 1',[$uid,$from]) as $x)if(isset($r[$x['d']]))$r[$x['d']]['focus']=(int)$x['c'];
 $o=[];foreach($r as $d=>$v)$o[]=['day'=>$d]+$v;return $o;}
function summary(int $uid):array{$t=date('Y-m-d');$days=day_counts($uid,60);$st=0;
 for($i=count($days)-1;$i>=0;$i--){$d=$days[$i];$act=$d['done']+$d['habits']+$d['focus']>0;if($act)$st++;elseif($i!==count($days)-1)break;}
 return['open'=>(int)val("SELECT COUNT(*) FROM tasks WHERE user_id=? AND status!='done'",[$uid]),
 'done_today'=>(int)val('SELECT COUNT(*) FROM tasks WHERE user_id=? AND date(done_at)=?',[$uid,$t]),
 'overdue'=>(int)val("SELECT COUNT(*) FROM tasks WHERE user_id=? AND status!='done' AND due!='' AND due<?",[$uid,date('Y-m-d\TH:i')]),
 'habits_today'=>(int)val('SELECT COUNT(*) FROM habit_logs WHERE user_id=? AND day=?',[$uid,$t]),
 'habits'=>(int)val('SELECT COUNT(*) FROM habits WHERE user_id=?',[$uid]),
 'focus_today'=>(int)val('SELECT COALESCE(SUM(minutes),0) FROM pomodoro WHERE user_id=? AND date(created)=?',[$uid,$t]),
 'goal_avg'=>(int)round((float)val('SELECT COALESCE(AVG(MIN(100,current_value*100.0/MAX(target_value,0.0001))),0) FROM goals WHERE user_id=?',[$uid])),
 'streak'=>$st,'week'=>array_slice($days,-7)];}
if($a==='summary')out(summary($uid));
if($a==='report'){feature($u,'reports');$wd=array_fill(0,7,0);foreach(all("SELECT CAST(strftime('%w',done_at) AS INTEGER) w,COUNT(*) c FROM tasks WHERE user_id=? AND done_at IS NOT NULL GROUP BY 1",[$uid]) as $x)$wd[(int)$x['w']]=(int)$x['c'];
 out(['days'=>array_slice(day_counts($uid,30),-30),'heat'=>day_counts($uid,84),'weekday'=>$wd,'by_status'=>all('SELECT status k,COUNT(*) n FROM tasks WHERE user_id=? GROUP BY status',[$uid]),'by_priority'=>all('SELECT priority k,COUNT(*) n FROM tasks WHERE user_id=? GROUP BY priority',[$uid]),'by_category'=>all("SELECT COALESCE(NULLIF(category,''),'بدون دسته') k,COUNT(*) n FROM tasks WHERE user_id=? GROUP BY 1 ORDER BY 2 DESC LIMIT 8",[$uid]),'summary'=>summary($uid),'focus_total'=>(int)val('SELECT COALESCE(SUM(minutes),0) FROM pomodoro WHERE user_id=?',[$uid])]);}
if($a==='search'){$s=trim((string)($_GET['q']??''));if(mb_strlen($s)<2)out([]);$l=like($s);$r=[];
 foreach(all("SELECT id,title,status FROM tasks WHERE user_id=? AND (title LIKE ? ESCAPE '\\' OR tags LIKE ? ESCAPE '\\') LIMIT 6",[$uid,$l,$l]) as $x)$r[]=['type'=>'tasks','id'=>(int)$x['id'],'title'=>$x['title'],'sub'=>$x['status']];
 foreach(all("SELECT id,title FROM notes WHERE user_id=? AND (title LIKE ? ESCAPE '\\' OR body LIKE ? ESCAPE '\\') LIMIT 5",[$uid,$l,$l]) as $x)$r[]=['type'=>'notes','id'=>(int)$x['id'],'title'=>$x['title']?:'(بدون عنوان)','sub'=>''];
 foreach(all("SELECT id,title FROM goals WHERE user_id=? AND title LIKE ? ESCAPE '\\' LIMIT 4",[$uid,$l]) as $x)$r[]=['type'=>'goals','id'=>(int)$x['id'],'title'=>$x['title'],'sub'=>''];
 foreach(all("SELECT id,name FROM habits WHERE user_id=? AND name LIKE ? ESCAPE '\\' LIMIT 4",[$uid,$l]) as $x)$r[]=['type'=>'habits','id'=>(int)$x['id'],'title'=>$x['name'],'sub'=>''];
 out($r);}
if($a==='export'){feature($u,'export');$o=['exported'=>now(),'user'=>['name'=>$u['name'],'email'=>$u['email']]];
 foreach(['tasks','habits','habit_logs','goals','notes','pomodoro','orders','tickets'] as $t)$o[$t]=all("SELECT * FROM $t WHERE user_id=?",[$uid]);out($o);}
if($a==='fal'){feature($u,'fal');$f=FAL[array_rand(FAL)];out(['verse'=>$f[0],'meaning'=>$f[1]]);}
if($a==='profile_save'){$b=body();$n=mb_substr(trim((string)($b['name']??'')),0,60);if(mb_strlen($n)<2)fail('نام معتبر نیست.');
 if(!empty($b['password'])){if(!password_verify((string)($b['old']??''),$u['pass']))fail('رمز فعلی اشتباه است.');if(strlen((string)$b['password'])<8)fail('رمز جدید حداقل ۸ نویسه باشد.');q('UPDATE users SET pass=? WHERE id=?',[password_hash((string)$b['password'],PASSWORD_DEFAULT),$uid]);audit('password_change');}
 q('UPDATE users SET name=? WHERE id=?',[$n,$uid]);out(['ok'=>1]);}
if($a==='account_delete'){$b=body();if($u['role']==='admin')fail('حساب مدیر از اینجا حذف نمی‌شود.');if(!password_verify((string)($b['password']??''),$u['pass']))fail('رمز عبور اشتباه است.');
 foreach(['tasks','habits','habit_logs','goals','notes','pomodoro','notifs','tickets','orders'] as $t)q("DELETE FROM $t WHERE user_id=?",[$uid]);q('DELETE FROM users WHERE id=?',[$uid]);audit('account_delete',$u['email'],$uid);session_destroy();out(['ok'=>1]);}
// ---------- اعلان‌ها ----------
if($a==='notifs'){out(['rows'=>all('SELECT * FROM notifs WHERE user_id=? ORDER BY id DESC LIMIT 30',[$uid]),'unread'=>(int)val('SELECT COUNT(*) FROM notifs WHERE user_id=? AND seen=0',[$uid])]);}
if($a==='notif_read'){q('UPDATE notifs SET seen=1 WHERE user_id=?',[$uid]);out(['ok'=>1]);}
// ---------- پشتیبانی ----------
function ticket_get(int $id,array $u):array{$t=one('SELECT t.*,u.name,u.email FROM tickets t JOIN users u ON u.id=t.user_id WHERE t.id=?',[$id]);if(!$t||($u['role']!=='admin'&&(int)$t['user_id']!==(int)$u['id']))fail('یافت نشد.',404);
 $t['msgs']=all('SELECT m.*,u.name FROM ticket_msgs m LEFT JOIN users u ON u.id=m.user_id WHERE ticket_id=? ORDER BY m.id',[$id]);return $t;}
if($a==='tickets')out(all('SELECT * FROM tickets WHERE user_id=? ORDER BY updated DESC',[$uid]));
if($a==='ticket_open'){$b=body();$s=mb_substr(trim((string)($b['subject']??'')),0,120);$m=mb_substr(trim((string)($b['body']??'')),0,3000);if(mb_strlen($s)<3||mb_strlen($m)<3)fail('موضوع و متن پیام را کامل بنویسید.');
 if((int)val("SELECT COUNT(*) FROM tickets WHERE user_id=? AND status!='closed'",[$uid])>=5)fail('تا ۵ تیکت باز می‌توانید داشته باشید.');
 q('INSERT INTO tickets(user_id,subject,priority,created,updated) VALUES(?,?,?,?,?)',[$uid,$s,in_array($b['priority']??'',['low','normal','high'])?$b['priority']:'normal',now(),now()]);$id=lastid();
 q('INSERT INTO ticket_msgs(ticket_id,user_id,body,created) VALUES(?,?,?,?)',[$id,$uid,$m,now()]);out(['id'=>$id]);}
if($a==='ticket_get')out(ticket_get((int)($_GET['id']??0),$u));
if($a==='ticket_reply'){$b=body();$t=ticket_get((int)($b['id']??0),$u);$m=mb_substr(trim((string)($b['body']??'')),0,3000);if($m==='')fail('متن پیام خالی است.');
 $adm=$u['role']==='admin';q('INSERT INTO ticket_msgs(ticket_id,user_id,is_admin,body,created) VALUES(?,?,?,?,?)',[$t['id'],$uid,$adm?1:0,$m,now()]);
 q('UPDATE tickets SET status=?,updated=? WHERE id=?',[$adm?'answered':'open',now(),$t['id']]);
 if($adm){notify((int)$t['user_id'],'پاسخ جدید به تیکت شما',$t['subject']);audit('ticket_reply','#'.$t['id']);}out(['ok'=>1]);}
if($a==='ticket_close'){$b=body();$t=ticket_get((int)($b['id']??0),$u);q("UPDATE tickets SET status='closed',updated=? WHERE id=?",[now(),$t['id']]);out(['ok'=>1]);}
// ---------- سفارش و پرداخت ----------
function quote(string $pk,int $months,string $code):array{
 $p=plans()[$pk]??null;if(!$p||$p['price']<=0)return['error'=>'پلن نامعتبر است.'];if(!in_array($months,[1,3,12],true))return['error'=>'مدت نامعتبر است.'];
 $base=$p['price']*$months;$pd=$months>=12?(int)setting('disc_12','25'):($months>=3?(int)setting('disc_3','10'):0);$after=(int)round($base*(100-$pd)/100);$cd=0;$code=strtoupper(trim($code));
 if($code!==''){$c=one('SELECT * FROM coupons WHERE code=? AND active=1',[$code]);
  if(!$c)return['error'=>'کد تخفیف معتبر نیست.'];
  if($c['expires']&&$c['expires']<date('Y-m-d'))return['error'=>'کد تخفیف منقضی شده است.'];
  if((int)$c['max_uses']>0&&(int)$c['used']>=(int)$c['max_uses'])return['error'=>'ظرفیت این کد تخفیف تمام شده است.'];
  if(!empty($c['plans'])&&!in_array($pk,explode(',',$c['plans'])))return['error'=>'این کد برای این پلن معتبر نیست.'];
  $cd=$c['type']==='percent'?(int)round($after*min(100,(int)$c['value'])/100):min($after,(int)$c['value']);}
 return['plan'=>$pk,'months'=>$months,'base'=>$base,'period_pct'=>$pd,'period_discount'=>$base-$after,'coupon'=>$code,'coupon_discount'=>$cd,'total'=>max(0,$after-$cd)];}
interface Gateway{function start(array $o):?string;function verify(array $o,array $q):bool;}
class ZarinpalGateway implements Gateway{ // طبق مستندات زرین‌پال؛ قبل از فروش با مرچنت واقعی تست شود
 private function call(string $p,array $d){$c=curl_init("https://api.zarinpal.com/pg/v4/payment/$p.json");curl_setopt_array($c,[CURLOPT_POST=>1,CURLOPT_RETURNTRANSFER=>1,CURLOPT_TIMEOUT=>20,CURLOPT_HTTPHEADER=>['Content-Type: application/json'],CURLOPT_POSTFIELDS=>json_encode($d+['merchant_id'=>setting('zarinpal_merchant')])]);
  $r=json_decode((string)curl_exec($c),true);return $r['data']??[];}
 function start(array $o):?string{$cb=(isset($_SERVER['HTTPS'])?'https':'http').'://'.$_SERVER['HTTP_HOST'].dirname($_SERVER['SCRIPT_NAME']).'/api.php?a=pay_callback';
  $r=$this->call('request',['amount'=>$o['amount']*10,'callback_url'=>$cb,'description'=>'پلن '.$o['plan']]);if(empty($r['authority']))return null;
  q('UPDATE orders SET authority=? WHERE id=?',[$r['authority'],$o['id']]);return 'https://www.zarinpal.com/pg/StartPay/'.$r['authority'];}
 function verify(array $o,array $q):bool{$r=$this->call('verify',['amount'=>$o['amount']*10,'authority'=>$o['authority']]);return in_array($r['code']??0,[100,101]);}}
function decide(array $o,string $st,string $note=''){
 q('UPDATE orders SET status=?,note=?,decided=? WHERE id=?',[$st,$note,now(),$o['id']]);
 if($st==='approved'){$t=one('SELECT plan,plan_expires FROM users WHERE id=?',[$o['user_id']]);$base=($t['plan']===$o['plan']&&$t['plan_expires']>now())?$t['plan_expires']:now();
  q('UPDATE users SET plan=?,plan_expires=? WHERE id=?',[$o['plan'],date('Y-m-d H:i:s',strtotime($base.' +'.((int)$o['months']*(int)setting('plan_days','30')).' days')),$o['user_id']]);
  notify((int)$o['user_id'],'سفارش شما تأیید شد ✅','پلن '.plan_of($o['plan'])['name'].' فعال شد. کد پیگیری: '.$o['code']);}
 else{if($o['coupon'])q('UPDATE coupons SET used=MAX(0,used-1) WHERE code=?',[$o['coupon']]);notify((int)$o['user_id'],'سفارش شما رد شد','کد پیگیری: '.$o['code'].($note?' — '.$note:''));}}
if($a==='pay_callback'){$o=one('SELECT * FROM orders WHERE authority=?',[$_GET['Authority']??'']);
 if($o&&$o['status']==='pending'&&($_GET['Status']??'')==='OK'&&(new ZarinpalGateway)->verify($o,$_GET))decide($o,'approved','پرداخت آنلاین');
 header('Location: app.html#plans');exit;}
if($a==='quote'){$b=body();$r=quote((string)($b['plan']??''),(int)($b['months']??1),(string)($b['coupon']??''));isset($r['error'])?fail($r['error']):out($r);}
if($a==='order_create'){$b=body();$qt=quote((string)($b['plan']??''),(int)($b['months']??1),(string)($b['coupon']??''));if(isset($qt['error']))fail($qt['error']);
 if(one("SELECT id FROM orders WHERE user_id=? AND status='pending' AND plan=?",[$uid,$qt['plan']]))fail('برای این پلن یک سفارش در انتظار بررسی دارید.');
 $code='RH-'.strtoupper(bin2hex(random_bytes(4)));$m=(($b['method']??'')==='gateway'&&gw_on())?'gateway':'card';
 q('INSERT INTO orders(code,user_id,plan,amount,method,ref,months,coupon,discount,created) VALUES(?,?,?,?,?,?,?,?,?,?)',[$code,$uid,$qt['plan'],$qt['total'],$m,mb_substr((string)($b['ref']??''),0,120),$qt['months'],$qt['coupon'],$qt['period_discount']+$qt['coupon_discount'],now()]);
 if($qt['coupon']!=='')q('UPDATE coupons SET used=used+1 WHERE code=?',[$qt['coupon']]);
 $o=one('SELECT * FROM orders WHERE code=?',[$code]);audit('order_create',$code.' '.$qt['plan']);
 if($qt['total']===0){decide($o,'approved','فعال‌سازی خودکار (تخفیف کامل)');out(['code'=>$code,'pay_url'=>null,'auto'=>true]);}
 out(['code'=>$code,'pay_url'=>$m==='gateway'?(new ZarinpalGateway)->start($o):null,'total'=>$qt['total']]);}
if($a==='orders')out(all('SELECT code,plan,amount,months,coupon,discount,method,status,note,created,decided FROM orders WHERE user_id=? ORDER BY id DESC',[$uid]));
if($a==='invoice'){$o=one('SELECT o.*,u.name,u.email FROM orders o JOIN users u ON u.id=o.user_id WHERE o.code=?',[strtoupper((string)($_GET['code']??''))]);if(!$o||($u['role']!=='admin'&&(int)$o['user_id']!==$uid))fail('یافت نشد.',404);
 $o['plan_name']=plan_of($o['plan'])['name'];$o['site']=setting('site_name');unset($o['authority']);out($o);}
// ---------- مدیریت ----------
if(str_starts_with($a,'admin_')){admin();
 $eff="CASE WHEN plan!='free' AND plan_expires>'".now()."' THEN plan ELSE 'free' END";
 if($a==='admin_stats'){$n=now();$d30=date('Y-m-d',strtotime('-29 days'));
  $rev=[];$sg=[];for($i=29;$i>=0;$i--){$d=date('Y-m-d',strtotime("-$i days"));$rev[$d]=0;$sg[$d]=0;}
  foreach(all("SELECT date(decided) d,SUM(amount) s FROM orders WHERE status='approved' AND date(decided)>=? GROUP BY 1",[$d30]) as $x)if(isset($rev[$x['d']]))$rev[$x['d']]=(int)$x['s'];
  foreach(all('SELECT date(created) d,COUNT(*) c FROM users WHERE date(created)>=? GROUP BY 1',[$d30]) as $x)if(isset($sg[$x['d']]))$sg[$x['d']]=(int)$x['c'];
  $paid=(int)val("SELECT COUNT(*) FROM users WHERE plan!='free' AND plan_expires>?",[$n]);$tot=(int)val('SELECT COUNT(*) FROM users');
  $mrr=(int)val("SELECT COALESCE(SUM(p.price),0) FROM users u JOIN plans p ON p.k=u.plan WHERE u.plan!='free' AND u.plan_expires>?",[$n]);
  out(['users'=>$tot,'new_today'=>(int)val('SELECT COUNT(*) FROM users WHERE date(created)=?',[date('Y-m-d')]),'new7'=>(int)val('SELECT COUNT(*) FROM users WHERE date(created)>=?',[date('Y-m-d',strtotime('-6 days'))]),'active7'=>(int)val('SELECT COUNT(*) FROM users WHERE date(last_login)>=?',[date('Y-m-d',strtotime('-6 days'))]),
  'paid'=>$paid,'conversion'=>$tot?round($paid*100/$tot,1):0,'mrr'=>$mrr,'revenue'=>(int)val("SELECT COALESCE(SUM(amount),0) FROM orders WHERE status='approved'"),'revenue_month'=>(int)val("SELECT COALESCE(SUM(amount),0) FROM orders WHERE status='approved' AND decided>=?",[date('Y-m-01')]),
  'pending_orders'=>(int)val("SELECT COUNT(*) FROM orders WHERE status='pending'"),'open_tickets'=>(int)val("SELECT COUNT(*) FROM tickets WHERE status!='closed'"),'tasks'=>(int)val('SELECT COUNT(*) FROM tasks'),'pomo_min'=>(int)val('SELECT COALESCE(SUM(minutes),0) FROM pomodoro'),
  'rev_days'=>array_map(fn($d,$v)=>['day'=>$d,'v'=>$v],array_keys($rev),$rev),'signup_days'=>array_map(fn($d,$v)=>['day'=>$d,'v'=>$v],array_keys($sg),$sg),
  'monthly'=>array_reverse(all("SELECT substr(decided,1,7) k,SUM(amount) n,COUNT(*) c FROM orders WHERE status='approved' GROUP BY 1 ORDER BY 1 DESC LIMIT 12")),
  'by_plan'=>all("SELECT $eff k,COUNT(*) n FROM users GROUP BY 1"),'orders'=>all('SELECT status k,COUNT(*) n FROM orders GROUP BY status'),
  'recent_orders'=>all('SELECT o.code,o.plan,o.amount,o.status,o.created,u.name FROM orders o JOIN users u ON u.id=o.user_id ORDER BY o.id DESC LIMIT 6'),
  'recent_users'=>all('SELECT id,name,email,created FROM users ORDER BY id DESC LIMIT 6')]);}
 if($a==='admin_users'){$w='1=1';$p=[];if(($s=trim($_GET['q']??''))!==''){$w.=" AND (name LIKE ? ESCAPE '\\' OR email LIKE ? ESCAPE '\\')";array_push($p,like($s),like($s));}
  if(($_GET['plan']??'')!==''){$w.=" AND $eff=?";$p[]=$_GET['plan'];}if(($_GET['role']??'')!==''){$w.=' AND role=?';$p[]=$_GET['role'];}
  if(($_GET['status']??'')==='blocked')$w.=' AND active=0';if(($_GET['status']??'')==='active')$w.=' AND active=1';
  out(paged('users u',$w,$p,"id,name,email,role,plan,plan_expires,active,created,last_login,(SELECT COUNT(*) FROM tasks t WHERE t.user_id=u.id) tasks,(SELECT COUNT(*) FROM orders o WHERE o.user_id=u.id AND o.status='approved') paid_orders",'id DESC'));}
 if($a==='admin_user'){$id=(int)($_GET['id']??0);$x=one('SELECT id,name,email,role,plan,plan_expires,active,created,last_login,admin_note FROM users WHERE id=?',[$id]);if(!$x)fail('یافت نشد.',404);
  $use=[];foreach(['tasks','habits','goals','notes','pomodoro','tickets'] as $t)$use[$t]=(int)val("SELECT COUNT(*) FROM $t WHERE user_id=?",[$id]);
  out(['user'=>$x,'usage'=>$use,'orders'=>all('SELECT code,plan,amount,months,status,created FROM orders WHERE user_id=? ORDER BY id DESC LIMIT 10',[$id]),'audit'=>all('SELECT action,detail,ip,created FROM audit WHERE user_id=? ORDER BY id DESC LIMIT 8',[$id])]);}
 if($a==='admin_user_create'){$b=body();$email=strtolower(trim((string)($b['email']??'')));if(!filter_var($email,FILTER_VALIDATE_EMAIL))fail('ایمیل معتبر نیست.');if(strlen((string)($b['password']??''))<8)fail('رمز حداقل ۸ نویسه.');
  if(one('SELECT id FROM users WHERE email=?',[$email]))fail('این ایمیل قبلاً ثبت شده.');$pl=isset(plans(true)[$b['plan']??''])?$b['plan']:'free';
  q('INSERT INTO users(name,email,pass,role,plan,plan_expires,created) VALUES(?,?,?,?,?,?,?)',[mb_substr(trim((string)($b['name']??'کاربر')),0,60),$email,password_hash((string)$b['password'],PASSWORD_DEFAULT),($b['role']??'')==='admin'?'admin':'user',$pl,$pl==='free'?null:date('Y-m-d H:i:s',strtotime('+30 days')),now()]);audit('admin_user_create',$email);out(['id'=>lastid()]);}
 if($a==='admin_user_save'){$b=body();$id=(int)$b['id'];$me=need();if($id===(int)$me['id']&&(((int)($b['active']??1))===0||($b['role']??'admin')!=='admin'))fail('نمی‌توانید دسترسی خودتان را کم کنید.');
  if(!isset(plans(true)[$b['plan']??'']))fail('پلن نامعتبر');$exp=$b['plan']==='free'?null:((string)($b['plan_expires']??'')?:date('Y-m-d H:i:s',strtotime('+30 days')));
  q('UPDATE users SET name=?,role=?,plan=?,plan_expires=?,active=?,admin_note=? WHERE id=?',[mb_substr(trim((string)($b['name']??'')),0,60),($b['role']??'')==='admin'?'admin':'user',$b['plan'],$exp,(int)(bool)($b['active']??1),mb_substr((string)($b['admin_note']??''),0,500),$id]);audit('admin_user_save','#'.$id.' '.$b['plan']);out(['ok'=>1]);}
 if($a==='admin_user_pw'){$b=body();$id=(int)$b['id'];$pw=substr(strtr(base64_encode(random_bytes(9)),'+/=','xyz'),0,10);q('UPDATE users SET pass=? WHERE id=?',[password_hash($pw,PASSWORD_DEFAULT),$id]);audit('admin_pw_reset','#'.$id);out(['password'=>$pw]);}
 if($a==='admin_user_del'){$id=(int)($_GET['id']??0);if($id===(int)need()['id'])fail('حذف خودتان ممکن نیست.');foreach(['tasks','habits','habit_logs','goals','notes','pomodoro','orders','notifs','tickets'] as $t)q("DELETE FROM $t WHERE user_id=?",[$id]);q('DELETE FROM users WHERE id=?',[$id]);audit('admin_user_del','#'.$id);out(['ok'=>1]);}
 if($a==='admin_user_notify'){$b=body();notify((int)$b['id'],(string)($b['title']??'پیام مدیر'),(string)($b['body']??''));audit('admin_notify','#'.(int)$b['id']);out(['ok'=>1]);}
 if($a==='admin_orders'){$w='1=1';$p=[];if(($_GET['status']??'')!==''){$w.=' AND o.status=?';$p[]=$_GET['status'];}
  if(($s=trim($_GET['q']??''))!==''){$w.=" AND (o.code LIKE ? ESCAPE '\\' OR u.email LIKE ? ESCAPE '\\' OR u.name LIKE ? ESCAPE '\\')";array_push($p,like($s),like($s),like($s));}
  out(paged('orders o JOIN users u ON u.id=o.user_id',$w,$p,'o.*,u.name,u.email',"(o.status='pending') DESC,o.id DESC"));}
 if($a==='admin_order_decide'){$b=body();$o=one('SELECT * FROM orders WHERE id=?',[(int)$b['id']]);if(!$o||$o['status']!=='pending')fail('سفارش قابل بررسی نیست.');if(!in_array($b['decision']??'',['approved','rejected']))fail('نامعتبر');
  decide($o,$b['decision'],mb_substr((string)($b['note']??''),0,200));audit('order_'.$b['decision'],$o['code']);out(['ok'=>1]);}
 if($a==='admin_plans'){out(array_values(plans(true)));}
 if($a==='admin_plan_save'){$b=body();$k=(string)($b['key']??'');if(!isset(plans(true)[$k]))fail('پلن نامعتبر');$lim=is_array($b['limits']??null)?$b['limits']:[];$clean=[];
  foreach(['tasks','habits','goals','notes'] as $f)$clean[$f]=(int)($lim[$f]??-1);foreach(['reports','export','fal','kanban','recur'] as $f)$clean[$f]=!empty($lim[$f]);
  q('UPDATE plans SET name=?,price=?,limits=?,active=?,featured=? WHERE k=?',[mb_substr(trim((string)$b['name']),0,30)?:$k,$k==='free'?0:max(0,(int)$b['price']),json_encode($clean),$k==='free'?1:(int)!empty($b['active']),(int)!empty($b['featured']),$k]);
  if(!empty($b['featured']))q('UPDATE plans SET featured=0 WHERE k!=?',[$k]);audit('plan_save',$k);out(['ok'=>1]);}
 if($a==='admin_coupons'){out(all('SELECT * FROM coupons ORDER BY id DESC'));}
 if($a==='admin_coupon_save'){$b=body();$code=strtoupper(preg_replace('/[^A-Za-z0-9_-]/','',(string)($b['code']??'')));if(strlen($code)<3)fail('کد حداقل ۳ نویسه (حروف انگلیسی/عدد).');
  $type=($b['type']??'')==='fixed'?'fixed':'percent';$v=max(1,(int)($b['value']??0));if($type==='percent')$v=min(100,$v);$id=(int)($b['id']??0);
  $f=[$code,$type,$v,max(0,(int)($b['max_uses']??0)),(string)($b['expires']??''),(string)($b['plans']??''),(int)!empty($b['active'])];
  if($id){q('UPDATE coupons SET code=?,type=?,value=?,max_uses=?,expires=?,plans=?,active=? WHERE id=?',[...$f,$id]);}
  else{if(one('SELECT id FROM coupons WHERE code=?',[$code]))fail('این کد قبلاً وجود دارد.');q('INSERT INTO coupons(code,type,value,max_uses,expires,plans,active,created) VALUES(?,?,?,?,?,?,?,?)',[...$f,now()]);}
  audit('coupon_save',$code);out(['ok'=>1]);}
 if($a==='admin_coupon_del'){q('DELETE FROM coupons WHERE id=?',[(int)($_GET['id']??0)]);audit('coupon_del','#'.(int)$_GET['id']);out(['ok'=>1]);}
 if($a==='admin_tickets'){$w='1=1';$p=[];if(($_GET['status']??'')!==''){$w.=' AND t.status=?';$p[]=$_GET['status'];}
  if(($s=trim($_GET['q']??''))!==''){$w.=" AND (t.subject LIKE ? ESCAPE '\\' OR u.email LIKE ? ESCAPE '\\')";array_push($p,like($s),like($s));}
  out(paged('tickets t JOIN users u ON u.id=t.user_id',$w,$p,'t.*,u.name,u.email',"(t.status='open') DESC,t.updated DESC"));}
 if($a==='admin_broadcast'){$b=body();$t=mb_substr(trim((string)($b['title']??'')),0,120);if($t==='')fail('عنوان اعلان را بنویسید.');$pl=(string)($b['plan']??'');
  $us=$pl===''?all('SELECT id FROM users WHERE active=1'):all("SELECT id FROM users WHERE active=1 AND $eff=?",[$pl]);foreach($us as $x)notify((int)$x['id'],$t,(string)($b['body']??''));audit('broadcast',$t.' ('.count($us).')');out(['sent'=>count($us)]);}
 if($a==='admin_audit'){$w='1=1';$p=[];if(($s=trim($_GET['q']??''))!==''){$w.=" AND (a.action LIKE ? ESCAPE '\\' OR a.detail LIKE ? ESCAPE '\\' OR u.email LIKE ? ESCAPE '\\')";array_push($p,like($s),like($s),like($s));}
  out(paged('audit a LEFT JOIN users u ON u.id=a.user_id',$w,$p,'a.*,u.email','a.id DESC',60));}
 if($a==='admin_settings'){$r=[];foreach(DEFAULT_SETTINGS as $k=>$v)$r[$k]=setting($k,$v);out($r);}
 if($a==='admin_settings_save'){$b=body();foreach(array_keys(DEFAULT_SETTINGS) as $k)if(array_key_exists($k,$b))q('INSERT INTO settings(k,v) VALUES(?,?) ON CONFLICT(k) DO UPDATE SET v=excluded.v',[$k,mb_substr((string)$b[$k],0,500)]);audit('settings_save');out(['ok'=>1]);}
 if($a==='admin_health'){$tb=[];foreach(['users','tasks','habits','goals','notes','orders','tickets','audit'] as $t)$tb[$t]=(int)val("SELECT COUNT(*) FROM $t");
  out(['php'=>PHP_VERSION,'sqlite'=>(string)val('SELECT sqlite_version()'),'db_kb'=>(int)round(filesize(DB_PATH)/1024),'tz'=>TIMEZONE,'time'=>now(),'curl'=>extension_loaded('curl'),'https'=>!empty($_SERVER['HTTPS']),'debug'=>DEBUG,'disk_mb'=>(int)round((float)@disk_free_space(__DIR__)/1048576),'tables'=>$tb,'default_admin'=>(bool)one("SELECT id FROM users WHERE email=? AND role='admin'",[ADMIN_EMAIL])&&password_verify(ADMIN_PASSWORD,(string)val('SELECT pass FROM users WHERE email=?',[ADMIN_EMAIL]))]);}
 if($a==='admin_backup'){$db->exec('PRAGMA wal_checkpoint(TRUNCATE)');audit('backup');header('Content-Type: application/octet-stream');header('Content-Disposition: attachment; filename=rahyar-backup-'.date('Ymd-His').'.sqlite');readfile(DB_PATH);exit;}
 if($a==='admin_export'){$t=$_GET['t']??'users';audit('export_'.$t);
  $t==='orders'?csv('orders.csv',all('SELECT o.code,u.email,o.plan,o.months,o.amount,o.discount,o.coupon,o.method,o.status,o.created,o.decided FROM orders o JOIN users u ON u.id=o.user_id ORDER BY o.id DESC')):csv('users.csv',all('SELECT id,name,email,role,plan,plan_expires,active,created,last_login FROM users ORDER BY id'));}
}
fail('درخواست نامعتبر',404);
