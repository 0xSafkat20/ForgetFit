<?php
/** Staff operations screens and authenticated action handlers. @package ForgetFitCore */
namespace ForgetFit\Core;
if ( ! defined( 'ABSPATH' ) ) { exit; }
final class Admin_Operations {
	const PAGES = array( 'members'=>array('Members','ff_manage_members'), 'payments'=>array('Payments','ff_manage_payments'), 'schedule'=>array('Schedule & bookings','ff_manage_schedule'), 'attendance'=>array('Attendance','ff_manage_attendance') );
	private static $form_action = '';
	private static $retry = array();
	public static function register() {
		add_action( 'admin_menu', array(__CLASS__,'menu') );
		add_action( 'admin_post_ff_operation', array(__CLASS__,'handle') );
		add_action( 'admin_post_ff_receipt', array(__CLASS__,'receipt') );
	}
	public static function menu() { foreach (self::PAGES as $slug=>$page) { add_submenu_page('forgetfit',$page[0],$page[0],$page[1],'forgetfit-'.$slug,array(__CLASS__,'render')); } }
	public static function url( $page, $args = array() ) { return add_query_arg(array_merge(array('page'=>'forgetfit-'.$page),$args),admin_url('admin.php')); }
	public static function stamp( $utc ) { return $utc ? get_date_from_gmt($utc,'M j, Y H:i') : 'Not set'; }
	public static function amount( $minor, $currency ) { return $currency . ' ' . number_format_i18n((int)$minor/100,2); }
	public static function handle() {
		if ('POST' !== ($_SERVER['REQUEST_METHOD'] ?? '')) { wp_die('Use the form to submit this action.', '', array('response'=>405)); }
		$d = wp_unslash($_POST);
		foreach ($d as $value) { if (!is_scalar($value)) { wp_die('Invalid form data.', '', array('response'=>400)); } }
		$op = sanitize_key($d['op'] ?? '');
		if (!isset(Operations::CAPS[$op]) || !current_user_can(Operations::CAPS[$op])) { wp_die('You do not have permission for this action.', '', array('response'=>403)); }
		check_admin_referer('ff_operation_'.$op);
		$result = Operations::execute($op,$d);
		$portal = in_array($op,array('book','cancel_booking'),true);
		$section = in_array($op,array('payment','void_payment'),true) ? 'payments' : (in_array($op,array('session','cancel_session','staff_booking','staff_cancel_booking'),true) ? 'schedule' : ('checkin' === $op ? 'attendance' : 'members'));
		$args=array();
		if ('members' === $section) {
			$uid = 'member' === $op && !is_wp_error($result) ? (int)$result : absint($d['user_id'] ?? 0);
			if ($uid) { $args['member_id']=$uid; }
		}
		$token = wp_generate_uuid4();
		$message = is_wp_error($result) ? $result->get_error_message() : ('member' === $op ? 'Member saved. The member can use the password-recovery link to set their password; no invitation was sent.' : 'Saved successfully.');
		unset($d['_wpnonce'],$d['_wp_http_referer']);
		set_transient('ff_ops_notice_'.get_current_user_id().'_'.$token,array('error'=>is_wp_error($result),'message'=>$message,'input'=>is_wp_error($result)?$d:array()),5*MINUTE_IN_SECONDS);
		$url = $portal ? Member_Portal::url() : self::url($section,$args);
		wp_safe_redirect(add_query_arg('ff_result',$token,$url)); exit;
	}
	public static function notice() {
		$token = isset($_GET['ff_result']) && is_string($_GET['ff_result']) ? sanitize_key(wp_unslash($_GET['ff_result'])) : '';
		if (!preg_match('/^[a-f0-9-]{36}$/D',$token)) { return; }
		$key='ff_ops_notice_'.get_current_user_id().'_'.$token; $notice=get_transient($key); delete_transient($key);
		if (!is_array($notice)) { return; }
		self::$retry=$notice['input'];
		echo '<div role="status" class="ff-ops-notice '.($notice['error']?'is-error':'is-success').'"><p>'.esc_html($notice['message']).'</p></div>';
	}
	public static function start_form( $op, $hidden = array() ) {
		self::$form_action=$op;
		echo '<form class="ff-ops-form" method="post" action="'.esc_url(admin_url('admin-post.php')).'">';
		foreach (array_merge(array('action'=>'ff_operation','op'=>$op),$hidden) as $name=>$value) { echo '<input type="hidden" name="'.esc_attr($name).'" value="'.esc_attr($value).'">'; }
		wp_nonce_field('ff_operation_'.$op);
	}
	public static function field( $name, $label, $value = '', $type = 'text', $required = true ) {
		if ((self::$retry['op'] ?? '') === self::$form_action && isset(self::$retry[$name])) { $value=self::$retry[$name]; }
		echo '<label><span>'.esc_html($label).'</span><input name="'.esc_attr($name).'" type="'.esc_attr($type).'" value="'.esc_attr($value).'" '.($required?'required ':'').' '.('number' === $type?'min="0" step="0.01" ':'').' maxlength="500"></label>';
	}
	public static function select( $name, $label, $options, $value = '' ) {
		if ((self::$retry['op'] ?? '') === self::$form_action && isset(self::$retry[$name])) { $value=self::$retry[$name]; }
		echo '<label><span>'.esc_html($label).'</span><select name="'.esc_attr($name).'" required>';
		foreach($options as $key=>$text){ echo '<option value="'.esc_attr($key).'" '.selected((string)$value,(string)$key,false).'>'.esc_html($text).'</option>'; }
		echo '</select></label>';
	}
	public static function end_form( $label ) { echo '<button type="submit" class="button button-primary">'.esc_html($label).'</button></form>'; }
	public static function panel( $title ) { echo '<section class="ff-core-panel ff-ops-panel"><div class="ff-core-panel__header"><h2>'.esc_html($title).'</h2></div><div class="ff-ops-body">'; }
	public static function end_panel() { echo '</div></section>'; }
	public static function table( $headers, $rows ) {
		echo '<div class="ff-table-wrap"><table class="widefat ff-ops-table"><thead><tr>';
		foreach($headers as $h){echo '<th scope="col">'.esc_html($h).'</th>';}
		echo '</tr></thead><tbody>';
		if (!$rows) { echo '<tr><td colspan="'.count($headers).'" class="ff-empty">No records yet.</td></tr>'; }
		foreach($rows as $row){echo '<tr>';foreach($row as $cell){echo '<td>'.$cell.'</td>';}echo '</tr>'; } // Cells are escaped when assembled; some contain forms or links.
		echo '</tbody></table></div>';
	}
	public static function mini( $op, $id, $label, $extra = array() ) { ob_start();self::start_form($op,array_merge(array('id'=>$id),$extra));self::end_form($label);return ob_get_clean(); }
	public static function render() {
		$slug=sanitize_key(wp_unslash($_GET['page'] ?? '')); $section=str_replace('forgetfit-','',$slug);
		if (!isset(self::PAGES[$section]) || !current_user_can(self::PAGES[$section][1])) { wp_die('You do not have permission to view this page.'); }
		echo '<div class="wrap ff-core-admin ff-operations">';Admin_Foundation::navigation($slug);
		echo '<div class="ff-admin-title"><div><p class="ff-core-eyebrow">CLUB OPERATIONS</p><h1>'.esc_html(self::PAGES[$section][0]).'</h1><p>Dates and times use '.esc_html(wp_timezone_string()).'. Changes are saved to your club records.</p></div></div>';
		self::notice();
		if (FORGETFIT_CORE_SCHEMA_VERSION !== get_option(Schema::OPTION)) { echo '<div class="notice notice-error inline"><p>The operations database upgrade is incomplete. Resolve the database error before adding records.</p></div></div>';return; }
		try { self::$section(); } catch (\RuntimeException $e) { echo '<p class="ff-ops-notice is-error">'.esc_html($e->getMessage()).'</p>'; }
		echo '</div>';
	}
	private static function members() {
		global $wpdb; $t=Schema::tables(); $id=absint($_GET['member_id'] ?? 0);
		if ($id) { self::member_detail($id);return; }
		$page=max(1,absint($_GET['paged'] ?? 1));$search=sanitize_text_field(wp_unslash($_GET['member_search'] ?? ''));
		$query=new \WP_User_Query(array('role'=>'forgetfit_member','number'=>25,'offset'=>($page-1)*25,'search'=>$search?'*'.$search.'*':'','search_columns'=>array('display_name','user_email','user_login'),'orderby'=>'registered','order'=>'DESC','count_total'=>true));
		echo '<form class="ff-filter-bar" method="get"><input type="hidden" name="page" value="forgetfit-members"><label>Find a member<input name="member_search" type="search" value="'.esc_attr($search).'" placeholder="Name or email"></label><button class="button">Search</button></form>';
		$rows=array();foreach($query->get_results() as $u){$rows[]=array(esc_html($u->ID),'<a href="'.esc_url(self::url('members',array('member_id'=>$u->ID))).'">'.esc_html($u->display_name).'</a>',esc_html($u->user_email),esc_html(get_user_meta($u->ID,'ff_phone',true)),Operations::covers($u->ID,Operations::now())?'Active':'No active term');}
		self::table(array('Member ID','Name','Email','Phone','Membership'),$rows);
		echo '<p>'.esc_html($query->get_total()).' members &middot; Page '.esc_html($page).'</p>';
		if($page>1){echo '<a class="button" href="'.esc_url(self::url('members',array('paged'=>$page-1,'member_search'=>$search))).'">Previous</a> ';}
		if($page*25<$query->get_total()){echo '<a class="button" href="'.esc_url(self::url('members',array('paged'=>$page+1,'member_search'=>$search))).'">Next</a>';}
		$lead=null;$lead_id=absint($_GET['lead_id'] ?? 0);
		if($lead_id && current_user_can('ff_manage_leads')){$lead=Operations::row('leads',$lead_id);}
		self::panel($lead?'Convert enquiry to member':'Add a member');
		echo '<p>Existing gym accounts are reused by email. Other account roles are never changed. Members set their password through <a href="'.esc_url(wp_lostpassword_url(Member_Portal::url())).'">password recovery</a>.</p>';
		self::start_form('member',array('lead_id'=>$lead?$lead->id:0));
		self::field('name','Full name',$lead?$lead->name:'');self::field('email','Email',$lead?$lead->email:'','email');self::field('phone','Phone',$lead?$lead->phone:'','tel',false);self::end_form('Save member');self::end_panel();
	}
	private static function member_detail($id) {
		global $wpdb;$t=Schema::tables();$user=Operations::member($id);
		echo '<p><a href="'.esc_url(self::url('members')).'">&larr; All members</a></p><h2>'.esc_html($user->display_name).' <small>#'.esc_html($id).'</small></h2><p>'.esc_html($user->user_email).'</p><div class="ff-ops-columns">';
		self::panel('Member profile');self::start_form('member',array('id'=>$id,'user_id'=>$id,'email'=>$user->user_email));self::field('name','Name',$user->display_name);self::field('phone','Phone',get_user_meta($id,'ff_phone',true),'tel',false);self::end_form('Update profile');self::end_panel();
		self::panel('Assign or renew membership');echo '<p>A renewal creates a new term and keeps the old history. Enter the total fee agreed for this entire term, in the selected plan currency.</p>';
		self::start_form('membership',array('user_id'=>$id,'token'=>wp_generate_uuid4()));$options=array(''=>'Choose a plan');foreach(Plan_Repository::all() as $p){if($p->is_active){$options[$p->id]=$p->name.' — '.self::amount($p->price_minor,$p->currency).' / '.$p->billing_period;}}
		self::select('plan_id','Plan',$options);self::field('starts','Start date',wp_date('Y-m-d'),'date');self::field('expires','Last valid date','','date');self::field('amount','Agreed total fee','','number');self::end_form('Create membership term');self::end_panel();echo '</div>';
		self::panel('Membership history — latest 50 terms');$rows=array();
		$terms=$wpdb->get_results($wpdb->prepare("SELECT m.*, p.name AS plan_name FROM {$t['memberships']} m LEFT JOIN {$t['plans']} p ON p.id=m.plan_id WHERE m.user_id=%d ORDER BY m.starts_at DESC,m.id DESC LIMIT 50",$id));
		foreach($terms as $m){ob_start();if('cancelled'!==$m->status){self::start_form('membership_status',array('id'=>$m->id,'user_id'=>$id));self::select('status','Change status',array('active'=>'Active','paused'=>'Paused','cancelled'=>'Cancelled'),$m->status);self::field('reason','Reason (required for cancellation)','','text',false);self::end_form('Update status');} $action=ob_get_clean();$fee=null===$m->agreed_amount_minor?'Not set':self::amount($m->agreed_amount_minor,$m->currency);$balance=null===$m->agreed_amount_minor?'Not set':self::amount(max(0,(int)$m->agreed_amount_minor-Operations::paid($m->id)),$m->currency);
			$rows[]=array(esc_html('#'.$m->id.' '.$m->plan_name),esc_html(self::stamp($m->starts_at).' → '.self::stamp($m->expires_at)),esc_html(ucfirst(Operations::effective_status($m))),esc_html($fee),esc_html($balance),$action);}
		self::table(array('Term','Dates','Status','Agreed fee','Balance','Manage'),$rows);echo '<p>Pausing or cancelling also cancels future bookings in that term. Pausing does not extend the expiry date. A cancellation does not issue a refund.</p>';self::end_panel();
		self::panel('Record progress');self::start_form('progress',array('user_id'=>$id));$metrics=array();foreach(Operations::metrics() as $key=>$unit){$metrics[$key]=ucwords(str_replace('_',' ',$key)).' ('.$unit.')';}self::select('metric','Metric',$metrics);self::field('value','Value','','number');self::field('note','Note visible to member','','text',false);self::end_form('Save progress');self::end_panel();
		$progress=$wpdb->get_results($wpdb->prepare("SELECT * FROM {$t['progress']} WHERE user_id=%d ORDER BY recorded_at DESC,id DESC LIMIT 30",$id));$rows=array();foreach($progress as $p){$rows[]=array(esc_html(self::stamp($p->recorded_at)),esc_html(ucwords(str_replace('_',' ',$p->metric_key))),esc_html($p->metric_value.' '.$p->metric_unit),esc_html($p->note));}self::table(array('Latest 30 measurements','Metric','Value','Note'),$rows);
	}
	private static function payments() {
		global $wpdb;$t=Schema::tables();
		self::panel('Record a payment received');echo '<p>This ledger records payments already received. It does not charge a card or move money. Find the membership term ID in Members; its agreed fee and currency determine the balance.</p>';
		self::start_form('payment',array('token'=>wp_generate_uuid4()));self::field('membership_id','Membership term ID','','number');self::field('amount','Amount received (membership currency)','','number');self::select('method','Method',array('cash'=>'Cash','bank'=>'Bank transfer','card_terminal'=>'External card terminal'));self::field('reference','Receipt / transfer reference (no card details)','','text',false);self::end_form('Record payment');self::end_panel();
		$filter=absint($_GET['membership_id'] ?? 0);echo '<form class="ff-filter-bar" method="get"><input type="hidden" name="page" value="forgetfit-payments"><label>Membership term ID<input type="number" min="1" name="membership_id" value="'.esc_attr($filter?:'').'"></label><button class="button">Filter</button><a href="'.esc_url(self::url('payments')).'">Reset</a></form>';
		$where=$filter?$wpdb->prepare('WHERE p.membership_id=%d',$filter):'';
		$records=$wpdb->get_results("SELECT p.*, u.display_name FROM {$t['payments']} p LEFT JOIN {$t['memberships']} m ON m.id=p.membership_id LEFT JOIN {$wpdb->users} u ON u.ID=m.user_id $where ORDER BY p.id DESC LIMIT 50");$rows=array();
		foreach($records as $p){$receipt=wp_nonce_url(admin_url('admin-post.php?action=ff_receipt&id='.absint($p->id)),'ff_receipt_'.$p->id);ob_start();if(!$p->voided_at){self::start_form('void_payment',array('id'=>$p->id));self::field('reason','Correction reason');self::end_form('Void entry');}else{echo esc_html($p->void_reason);} $void=ob_get_clean();$rows[]=array('<a href="'.esc_url($receipt).'">FF-'.esc_html($p->id).' / Print</a>',esc_html($p->display_name.' · Term #'.$p->membership_id),esc_html(self::amount($p->amount_minor,$p->currency)),esc_html(self::stamp($p->paid_at)),esc_html($p->voided_at?'Voided':$p->method),$void);}
		echo '<h2>Latest 50 payments</h2><p>Voiding corrects an erroneous record. It does not process a refund.</p>';self::table(array('Receipt','Member / term','Amount','Recorded','Status / method','Correction'),$rows);
	}
	private static function schedule() {
		global $wpdb;$t=Schema::tables();$id=absint($_GET['session_id'] ?? 0);$edit=$id?Operations::row('sessions',$id):null;
		self::panel($edit?'Edit class':'Schedule a class');self::start_form('session',array('id'=>$id));self::field('title','Class title',$edit?$edit->title:'');self::field('starts','Starts',$edit?get_date_from_gmt($edit->starts_at,'Y-m-d\TH:i'):'','datetime-local');self::field('ends','Ends',$edit?get_date_from_gmt($edit->ends_at,'Y-m-d\TH:i'):'','datetime-local');self::field('capacity','Capacity (whole number)',$edit?$edit->capacity:10,'number');
		$trainers=array(0=>'No trainer assigned');foreach(get_users(array('role__in'=>array('forgetfit_trainer','forgetfit_manager','administrator'),'number'=>200,'orderby'=>'display_name')) as $u){$trainers[$u->ID]=$u->display_name.' (#'.$u->ID.')';}self::select('trainer_id','Trainer',$trainers,$edit?$edit->trainer_id:0);
		$programs=array(0=>'General training');foreach(get_posts(array('post_type'=>'ff_program','post_status'=>'publish','posts_per_page'=>200)) as $p){$programs[$p->ID]=$p->post_title;}self::select('program_id','Program',$programs,$edit?$edit->program_id:0);self::field('location','Location',$edit?$edit->location:'','text',false);self::field('description','Description',$edit?$edit->description:'','text',false);self::end_form($edit?'Save class':'Create class');if($edit){echo '<a href="'.esc_url(self::url('schedule')).'">Cancel editing</a>';}self::end_panel();
		self::panel('Book a member into a class');self::start_form('staff_booking');self::field('user_id','Member ID','','number');self::field('session_id','Class ID','','number');self::end_form('Book member');self::end_panel();
		$rows=array();$sessions=$wpdb->get_results($wpdb->prepare("SELECT * FROM {$t['sessions']} WHERE ends_at>=%s ORDER BY starts_at,id LIMIT 100",Operations::now()));
		foreach($sessions as $s){$trainer=$s->trainer_id?get_userdata($s->trainer_id):null;$manage='';if('scheduled'===$s->status && $s->starts_at>Operations::now()){$manage='<a href="'.esc_url(self::url('schedule',array('session_id'=>$s->id))).'">Edit</a>'.self::mini('cancel_session',$s->id,'Cancel class');}$rows[]=array(esc_html('#'.$s->id.' '.$s->title),esc_html(self::stamp($s->starts_at).' → '.self::stamp($s->ends_at)),esc_html($trainer?$trainer->display_name:'Unassigned'),esc_html(Operations::booked($s->id).' / '.$s->capacity),esc_html($s->status),$manage);}
		echo '<h2>Next 100 classes</h2>';self::table(array('Class','Time','Trainer','Booked / capacity','Status','Actions'),$rows);
		$bookings=$wpdb->get_results("SELECT b.*, s.title,s.starts_at,u.display_name FROM {$t['bookings']} b JOIN {$t['sessions']} s ON s.id=b.session_id LEFT JOIN {$wpdb->users} u ON u.ID=b.user_id ORDER BY b.booked_at DESC,b.id DESC LIMIT 50");$rows=array();foreach($bookings as $b){$rows[]=array(esc_html($b->display_name.' (#'.$b->user_id.')'),esc_html($b->title.' (#'.$b->session_id.')'),esc_html(self::stamp($b->starts_at)),esc_html($b->status),'confirmed'===$b->status && $b->starts_at>Operations::now()?self::mini('staff_cancel_booking',$b->id,'Cancel booking'):'');}echo '<h2>Latest 50 bookings</h2>';self::table(array('Member','Class','Starts','Status','Action'),$rows);
	}
	private static function attendance() {
		global $wpdb;$t=Schema::tables();self::panel('Check in a member');echo '<p>General gym check-in is recorded once per member per day. Class check-in requires a confirmed booking for today.</p>';self::start_form('checkin');self::field('user_id','Member ID','','number');self::field('session_id','Class ID (leave blank for gym visit)','','number',false);self::end_form('Record check-in');self::end_panel();
		$rows=array();$records=$wpdb->get_results("SELECT c.*,u.display_name,s.title FROM {$t['checkins']} c LEFT JOIN {$wpdb->users} u ON u.ID=c.user_id LEFT JOIN {$t['sessions']} s ON s.id=c.session_id ORDER BY c.checked_in_at DESC,c.id DESC LIMIT 100");foreach($records as $c){$rows[]=array(esc_html($c->display_name.' (#'.$c->user_id.')'),esc_html($c->title?:'Gym visit'),esc_html(self::stamp($c->checked_in_at)));}echo '<h2>Latest 100 check-ins</h2>';self::table(array('Member','Visit','Checked in'),$rows);
	}
	public static function receipt() {
		$id=absint($_GET['id'] ?? 0);check_admin_referer('ff_receipt_'.$id);nocache_headers();header('X-Robots-Tag: noindex, nofollow');
		try{$p=Operations::row('payments',$id);$m=Operations::row('memberships',$p->membership_id);}catch(\RuntimeException $e){wp_die('Receipt not found.');}
		if(!current_user_can('ff_manage_payments') && !(current_user_can('ff_access_member_portal') && (int)$m->user_id===get_current_user_id())){wp_die('You cannot view this receipt.','',array('response'=>403));}
		$u=get_userdata($m->user_id);
		echo '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Receipt FF-'.esc_html($id).'</title><style>body{font:16px/1.6 system-ui;max-width:700px;margin:40px auto;padding:24px}h1{border-bottom:5px solid #ffd100}dt{font-weight:700}dd{margin:0 0 16px}@media print{button{display:none}}</style></head><body><h1>'.esc_html(get_bloginfo('name')).' — Payment receipt</h1><h2>FF-'.esc_html($id).($p->voided_at?' — VOID':'').'</h2><dl>';
		foreach(array('Member'=>$u?$u->display_name:'Member #'.$m->user_id,'Membership term'=>'#'.$m->id,'Amount'=>self::amount($p->amount_minor,$p->currency),'Method'=>str_replace('_',' ',$p->method),'Reference'=>$p->reference,'Recorded'=>self::stamp($p->paid_at),'Status'=>$p->voided_at?'Voided: '.$p->void_reason:'Payment recorded') as $label=>$value){echo '<dt>'.esc_html($label).'</dt><dd>'.esc_html($value).'</dd>';}
		echo '</dl><p>This acknowledges a payment recorded by the club.</p><button onclick="window.print()">Print receipt</button></body></html>';exit;
	}
}
