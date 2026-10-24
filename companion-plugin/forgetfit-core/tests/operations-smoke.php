<?php
/** Run against a disposable WordPress installation, never a production database.
 * FORGETFIT_SMOKE_BOOTSTRAP must load WP + plugin, install schema and select an admin.
 */
$bootstrap=getenv('FORGETFIT_SMOKE_BOOTSTRAP');
if(!$bootstrap || !is_file($bootstrap)){fwrite(STDERR,"Set FORGETFIT_SMOKE_BOOTSTRAP to an isolated WP bootstrap.\n");exit(1);}
require $bootstrap;
if(!defined('FORGETFIT_TEST_ISOLATED') || !FORGETFIT_TEST_ISOLATED || strpos($GLOBALS['wpdb']->prefix,'fftest_')!==0){throw new RuntimeException('Refusing non-test database.');}
use ForgetFit\Core\Operations as Ops;
use ForgetFit\Core\Schema;
use ForgetFit\Core\Admin_Operations as Admin;
use ForgetFit\Core\Member_Portal as Portal;
function expect($ok,$label){if(!$ok){throw new RuntimeException('FAIL: '.$label);}echo 'PASS: '.$label.PHP_EOL;}
function good($result,$label){expect(!is_wp_error($result),$label.(is_wp_error($result)?' — '.$result->get_error_message():''));return $result;}
function bad($result,$label){expect(is_wp_error($result),$label);}
$admin=get_current_user_id();$t=Schema::tables();
expect(get_option(Schema::OPTION)===FORGETFIT_CORE_SCHEMA_VERSION,'schema upgrade completed');
expect(Ops::money('10.09')===1009 && Ops::money('0')===0,'exact minor-unit amounts');
foreach(array('-1','1e2','1.001','abc') as $value){try{Ops::money($value);throw new LogicException('Accepted invalid money');}catch(RuntimeException $e){expect(true,'reject invalid amount '.$value);}}
try{Ops::date('2026-02-30');throw new LogicException('Accepted invalid date');}catch(RuntimeException $e){expect(true,'reject impossible calendar date');}
expect(Ops::date('2026-10-24')==='2026-10-23 18:00:00','local midnight stored in UTC');
$u=good(Ops::execute('member',array('name'=>'Test Member One','email'=>'one@example.invalid','phone'=>'0123')),'create member');
$v=good(Ops::execute('member',array('name'=>'Test Member Two','email'=>'two@example.invalid')),'create second member');
expect(get_user_meta($u,'ff_phone',true)==='0123','member phone persists');
expect(Ops::execute('member',array('name'=>'Existing','email'=>'one@example.invalid'))===$u,'existing member reused by email');
bad(Ops::execute('member',array('name'=>'Do not demote','email'=>'test@example.invalid')),'staff account is not converted to member');
$lead=good(\ForgetFit\Core\Lead_Repository::create(array('request_token'=>wp_generate_uuid4(),'name'=>'Lead Member','email'=>'lead@example.invalid')),'create lead fixture');
$l=good(Ops::execute('member',array('lead_id'=>$lead['id'],'name'=>'Converted lead','email'=>'ignored@example.invalid')),'convert lead');
expect(get_userdata($l)->user_email==='lead@example.invalid' && Ops::row('leads',$lead['id'])->status==='won','conversion preserves lead email and updates pipeline');
$plan=\ForgetFit\Core\Plan_Repository::all()[0];
$today=wp_date('Y-m-d');$end=wp_date('Y-m-d',time()+30*DAY_IN_SECONDS);
$payload=array('user_id'=>$u,'plan_id'=>$plan->id,'starts'=>$today,'expires'=>$end,'amount'=>'45.00','token'=>wp_generate_uuid4());
$m=good(Ops::execute('membership',$payload),'assign membership');
expect(Ops::execute('membership',$payload)===$m,'membership retry is idempotent');
$payload['token']=wp_generate_uuid4();bad(Ops::execute('membership',$payload),'overlapping memberships rejected');
$payload['user_id']=$v;$payload['token']=wp_generate_uuid4();$m2=good(Ops::execute('membership',$payload),'assign second membership');
$payment=array('membership_id'=>$m,'amount'=>'20.25','method'=>'cash','token'=>wp_generate_uuid4());
$p=good(Ops::execute('payment',$payment),'record payment');
expect(Ops::execute('payment',$payment)===$p && Ops::paid($m)===2025,'payment retry does not double charge ledger');
$payment['token']=wp_generate_uuid4();$payment['amount']='30';bad(Ops::execute('payment',$payment),'overpayment rejected');
good(Ops::execute('void_payment',array('id'=>$p,'reason'=>'Wrong entry')),'void correction');expect(Ops::paid($m)===0,'voided payments excluded from balance');
$payment['token']=wp_generate_uuid4();$payment['amount']='45';good(Ops::execute('payment',$payment),'record full fee');
$trainer=wp_insert_user(array('user_login'=>'test_trainer','user_pass'=>wp_generate_password(),'user_email'=>'trainer@example.invalid','role'=>'forgetfit_trainer'));
$start=wp_date('Y-m-d\TH:i',time()+DAY_IN_SECONDS);$finish=wp_date('Y-m-d\TH:i',time()+DAY_IN_SECONDS+HOUR_IN_SECONDS);
$class=array('title'=>'Capacity test','starts'=>$start,'ends'=>$finish,'capacity'=>1,'trainer_id'=>$trainer);
$s=good(Ops::execute('session',$class),'create class');bad(Ops::execute('session',$class),'trainer time conflict rejected');
wp_set_current_user($u);
bad(Ops::execute('payment',$payment),'member cannot record payments');
$b=good(Ops::execute('book',array('session_id'=>$s,'user_id'=>$v)),'member books own class');expect((int)Ops::row('bookings',$b)->user_id===$u,'submitted user ID cannot book for someone else');
expect(Ops::execute('book',array('session_id'=>$s))===$b && Ops::booked($s)===1,'duplicate booking does not consume another seat');
wp_set_current_user($v);bad(Ops::execute('book',array('session_id'=>$s)),'full class rejected');bad(Ops::execute('cancel_booking',array('id'=>$b)),'cannot cancel another member booking');
wp_set_current_user($u);good(Ops::execute('cancel_booking',array('id'=>$b)),'member cancellation');
wp_set_current_user($v);$b2=good(Ops::execute('book',array('session_id'=>$s)),'cancelled seat available to another member');
wp_set_current_user($admin);
$class['id']=$s;$class['starts']=wp_date('Y-m-d\TH:i',time()+2*DAY_IN_SECONDS);$class['ends']=wp_date('Y-m-d\TH:i',time()+2*DAY_IN_SECONDS+HOUR_IN_SECONDS);bad(Ops::execute('session',$class),'booked class cannot silently change time');
good(Ops::execute('membership_status',array('id'=>$m2,'status'=>'paused')),'pause membership');expect(Ops::row('bookings',$b2)->status==='cancelled','pausing cancels future bookings');
wp_set_current_user($v);bad(Ops::execute('book',array('session_id'=>$s)),'paused member cannot book');wp_set_current_user($admin);
$c=good(Ops::execute('checkin',array('user_id'=>$u)),'daily gym check-in');expect(Ops::execute('checkin',array('user_id'=>$u))===$c,'duplicate daily check-in prevented');bad(Ops::execute('checkin',array('user_id'=>$v)),'paused member cannot check in');
good(Ops::execute('progress',array('user_id'=>$u,'metric'=>'weight','value'=>'75.5','note'=>'Visible to member')),'record progress');
good(Ops::execute('cancel_session',array('id'=>$s)),'cancel class');
Portal::ensure_page();$page=(int)get_option('forgetfit_member_page_id');Portal::ensure_page();expect($page>0 && $page===(int)get_option('forgetfit_member_page_id'),'portal page created once');
wp_set_current_user($u);$html=Portal::render();expect(strpos($html,'Visible to member')!==false && strpos($html,'My receipts')!==false,'portal renders own progress and receipts');
wp_set_current_user($v);$html=Portal::render();expect(strpos($html,'Visible to member')===false && strpos($html,'Test Member One')===false,'portal does not leak another member records');
wp_set_current_user(0);expect(strpos(Portal::render(),'Sign in')!==false,'anonymous users see sign-in only');
wp_set_current_user($admin);
foreach(array('members','payments','schedule','attendance') as $section){$_GET=array('page'=>'forgetfit-'.$section);ob_start();Admin::render();$screen=ob_get_clean();expect(strpos($screen,'ff-operations')!==false,'render staff screen '.$section);}
$_GET=array('page'=>'forgetfit-members','member_id'=>$u);ob_start();Admin::render();$screen=ob_get_clean();expect(strpos($screen,'Membership history')!==false,'render member detail and term controls');
echo "ALL OPERATIONS SMOKE CHECKS PASSED\n";
