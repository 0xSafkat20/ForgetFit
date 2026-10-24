<?php
/** Offline domain and authorization checks: php tests/operations-domain.php */
namespace {
 define('ABSPATH',__DIR__);
 define('FORGETFIT_CORE_SCHEMA_VERSION','test');
 class WP_Error {public $code;public $message;function __construct($c,$m){$this->code=$c;$this->message=$m;}}
 function current_time($format,$utc=false){return '2026-10-24 12:00:00';}
 function wp_timezone(){return new DateTimeZone($GLOBALS['zone']??'Asia/Dhaka');}
 function current_user_can($cap){return in_array($cap,$GLOBALS['caps']??array(),true);}
 function get_current_user_id(){return 7;}
 function get_option($name){return 'test';}
 function absint($n){return abs((int)$n);}
 function sanitize_key($v){return preg_replace('/[^a-z0-9_\-]/','',strtolower($v));}
 function sanitize_text_field($v){return trim(strip_tags($v));}
 function sanitize_textarea_field($v){return trim(strip_tags($v));}
 function get_userdata($id){return (object)array('ID'=>$id,'roles'=>array('forgetfit_member'));}
 class TestDB {
  public $prefix='test_';public $calls=array();public $busy=false;public $records=array();public $write_failed=false;
  function prepare($sql,...$args){foreach($args as $v){$sql=preg_replace('/%[ds]/',"'".addslashes((string)$v)."'",$sql,1);}return $sql;}
  function get_var($sql){$this->calls[]=$sql;if(strpos($sql,'GET_LOCK')!==false){return $this->busy?'0':'1';}if(strpos($sql,'RELEASE_LOCK')!==false){return '1';}return 0;}
  function get_row($sql){$this->calls[]=$sql;foreach($this->records as $key=>$row){if(strpos($sql,'FROM '.$key.' ')!==false){return $row;}}return null;}
  function query($sql){$this->calls[]=$sql;return 1;}
  function update($table,$data,$where){$this->calls[]='UPDATE '.$table;return $this->write_failed?false:1;}
 }
 require dirname(__DIR__).'/includes/class-operations.php';
}
namespace ForgetFit\Core {
 class Schema {const OPTION='schema';static function tables(){return array('bookings'=>'test_bookings','sessions'=>'test_sessions','memberships'=>'test_memberships','payments'=>'test_payments');}}
 class Audit_Log {static function record(...$args){return true;}}
}
namespace {
 use ForgetFit\Core\Operations as Ops;
 function check($condition,$label){if(!$condition){throw new RuntimeException('FAIL '.$label);}echo 'PASS '.$label.PHP_EOL;}
 function rejects($callback,$label){try{$callback();}catch(RuntimeException $e){check(true,$label);return;}throw new RuntimeException('FAIL '.$label);}
 foreach(array('0'=>0,'1'=>100,'1.5'=>150,'10.09'=>1009,'99999999.99'=>9999999999) as $v=>$expected){check(Ops::money((string)$v)===$expected,'exact money '.$v);}
 foreach(array('-1','1e2','1.001','NaN','100000000','',array()) as $v){rejects(function()use($v){Ops::money($v);},'reject malformed/out-of-range money');}
 check(Ops::date('2026-10-24')==='2026-10-23 18:00:00','Dhaka start-of-day UTC');
 check(Ops::date('2026-10-24',true)==='2026-10-24 17:59:59','inclusive expiry UTC');
 check(Ops::date('2026-10-24T18:30',false,true)==='2026-10-24 12:30:00','local class time UTC');
 rejects(function(){Ops::date('2026-02-30');},'impossible date rejected');
 rejects(function(){Ops::date('2026-10-24T25:00',false,true);},'invalid hour rejected');
 $GLOBALS['zone']='America/New_York';rejects(function(){Ops::date('2026-03-08T02:30',false,true);},'nonexistent DST time rejected');
 $row=(object)array('status'=>'active','starts_at'=>'2026-10-24 00:00:00','expires_at'=>'2026-10-24 23:59:59');check(Ops::effective_status($row)==='active','active term');
 $row->expires_at='2026-10-23 23:59:59';check(Ops::effective_status($row)==='expired','expiry without cron');
 $row->starts_at='2026-10-25 00:00:00';$row->expires_at='2026-11-25 00:00:00';check(Ops::effective_status($row)==='scheduled','future term');
 $row->status='paused';check(Ops::effective_status($row)==='paused','paused status preserved');
 $row->status='active';$row->starts_at=null;check(Ops::effective_status($row)==='pending','legacy undated term not active');
 $wpdb=new TestDB();$GLOBALS['caps']=array();
 foreach(Ops::CAPS as $action=>$cap){$r=Ops::execute($action,array());check($r instanceof WP_Error && $r->code==='forbidden','unauthorized '.$action);}
 check(count($wpdb->calls)===0,'unauthorized operations never query database');
 $GLOBALS['caps']=array('ff_manage_own_bookings');$wpdb->busy=true;
 $r=Ops::execute('book',array('session_id'=>1));check($r instanceof WP_Error && $r->code==='busy','lock contention blocks mutation');
 $wpdb->busy=false;$wpdb->calls=array();
 $wpdb->records=array('test_bookings'=>(object)array('id'=>1,'user_id'=>8,'session_id'=>2),'test_sessions'=>(object)array('starts_at'=>'2026-10-25 12:00:00'));
 $r=Ops::execute('cancel_booking',array('id'=>1));check($r instanceof WP_Error,'cross-member cancellation rejected');
 check(!in_array('UPDATE test_bookings',$wpdb->calls,true) && in_array('ROLLBACK',$wpdb->calls,true),'forbidden ownership rolls back without writes');
 check(strpos(end($wpdb->calls),'RELEASE_LOCK')!==false,'locks released after failure');
 $wpdb->records['test_bookings']->user_id=7;$wpdb->calls=array();
 $r=Ops::execute('cancel_booking',array('id'=>1));check($r===1 && in_array('COMMIT',$wpdb->calls,true),'owner cancellation commits');
 $wpdb->write_failed=true;$wpdb->calls=array();
 $r=Ops::execute('cancel_booking',array('id'=>1));check($r instanceof WP_Error && in_array('ROLLBACK',$wpdb->calls,true) && !in_array('COMMIT',$wpdb->calls,true),'write failure rolls back');
 echo "ALL OFFLINE OPERATIONS CHECKS PASSED\n";
}
