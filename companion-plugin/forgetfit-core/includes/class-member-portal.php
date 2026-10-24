<?php
/** Private member self-service, embedded in the public theme. @package ForgetFitCore */
namespace ForgetFit\Core;
if ( ! defined( 'ABSPATH' ) ) { exit; }
final class Member_Portal {
	public static function register() {
		add_action('init',array(__CLASS__,'ensure_page'));
		add_shortcode('forgetfit_member_dashboard',array(__CLASS__,'render'));
		add_action('template_redirect',array(__CLASS__,'private_response'));
		add_action('wp_enqueue_scripts',array(__CLASS__,'assets'));
		add_action('admin_bar_menu',array(__CLASS__,'toolbar'),85);
	}
	public static function ensure_page() {
		if(get_option('forgetfit_member_page_id')){return;}
		$existing=get_page_by_path('member-dashboard');
		if($existing && has_shortcode($existing->post_content,'forgetfit_member_dashboard')){$id=$existing->ID;}
		else{$id=wp_insert_post(array('post_title'=>'Member dashboard','post_name'=>'member-dashboard','post_type'=>'page','post_status'=>'publish','post_content'=>'[forgetfit_member_dashboard]'),true);}
		if(!is_wp_error($id) && $id){update_option('forgetfit_member_page_id',(int)$id,false);}
	}
	public static function url(){ $id=(int)get_option('forgetfit_member_page_id');return $id && 'publish'===get_post_status($id)?get_permalink($id):home_url('/member-dashboard/'); }
	private static function is_portal(){ $post=get_post();return is_singular() && $post && has_shortcode($post->post_content,'forgetfit_member_dashboard'); }
	public static function private_response(){if(self::is_portal()){if(!defined('DONOTCACHEPAGE')){define('DONOTCACHEPAGE',true);}nocache_headers();header('X-Robots-Tag: noindex, nofollow');}}
	public static function assets(){if(self::is_portal()){wp_enqueue_style('forgetfit-portal',FORGETFIT_CORE_URL.'assets/css/admin.css',array(),(string)filemtime(FORGETFIT_CORE_PATH.'assets/css/admin.css'));}}
	public static function toolbar($bar){if(current_user_can('ff_access_member_portal')){$bar->add_node(array('id'=>'forgetfit-member-portal','title'=>'My gym dashboard','href'=>self::url()));}}
	public static function render(){
		if(!is_user_logged_in()){return '<div class="ff-core-admin ff-member-portal"><h2>Your training, in one place.</h2><p>Sign in to view your membership and book a class.</p><a class="button button-primary" href="'.esc_url(wp_login_url(self::url())).'">Sign in</a> <a href="'.esc_url(wp_lostpassword_url(self::url())).'">Set or reset password</a></div>';}
		if(!current_user_can('ff_access_member_portal')){return '<p>This account does not have member access. Please contact the club.</p>';}
		if(FORGETFIT_CORE_SCHEMA_VERSION!==get_option(Schema::OPTION)){return '<p>The member dashboard is temporarily unavailable while the club database is updated.</p>';}
		global $wpdb;$t=Schema::tables();$uid=get_current_user_id();$user=wp_get_current_user();$now=Operations::now();
		ob_start();echo '<div class="ff-core-admin ff-member-portal"><header class="ff-command-banner"><div><p class="ff-core-eyebrow">YOUR FORGETFIT</p><h2>Welcome, '.esc_html($user->display_name).'.</h2><p>Your membership, classes and progress.</p></div><a class="button" href="'.esc_url(wp_logout_url(home_url('/'))).'">Sign out</a></header>';
		Admin_Operations::notice();
		echo '<nav class="ff-portal-nav" aria-label="Member sections"><a href="#ff-memberships">Membership</a><a href="#ff-classes">Classes</a><a href="#ff-bookings">My bookings</a><a href="#ff-payments">Receipts</a><a href="#ff-progress">Progress</a></nav>';
		echo '<section id="ff-memberships"><h2>My membership</h2><p>Latest 50 terms. Contact the club for renewals, pauses or payment corrections.</p>';
		$terms=$wpdb->get_results($wpdb->prepare("SELECT m.*,p.name AS plan_name FROM {$t['memberships']} m LEFT JOIN {$t['plans']} p ON p.id=m.plan_id WHERE m.user_id=%d ORDER BY m.starts_at DESC,m.id DESC LIMIT 50",$uid));$rows=array();
		foreach($terms as $m){$balance=null===$m->agreed_amount_minor?'Contact the club':Admin_Operations::amount(max(0,(int)$m->agreed_amount_minor-Operations::paid($m->id)),$m->currency);$rows[]=array(esc_html($m->plan_name?:'Membership #'.$m->id),esc_html(ucfirst(Operations::effective_status($m))),esc_html(Admin_Operations::stamp($m->starts_at)),esc_html(Admin_Operations::stamp($m->expires_at)),esc_html($balance));}
		Admin_Operations::table(array('Plan','Status','Starts','Valid until','Outstanding'),$rows);echo '</section>';
		echo '<section id="ff-classes"><h2>Find your next class</h2><p>Next 50 classes. Times shown in '.esc_html(wp_timezone_string()).'. An active membership must cover the full class.</p>';
		$sessions=$wpdb->get_results($wpdb->prepare("SELECT s.*, (SELECT COUNT(*) FROM {$t['bookings']} b WHERE b.session_id=s.id AND b.status='confirmed') AS booked FROM {$t['sessions']} s WHERE s.status='scheduled' AND s.starts_at>%s ORDER BY s.starts_at,s.id LIMIT 50",$now));$rows=array();
		foreach($sessions as $s){$mine=$wpdb->get_var($wpdb->prepare("SELECT id FROM {$t['bookings']} WHERE session_id=%d AND user_id=%d AND status='confirmed'",$s->id,$uid));$available=max(0,(int)$s->capacity-(int)$s->booked);$eligible=Operations::covers($uid,$s->starts_at,$s->ends_at);$button=$mine?'Already booked':(!$available?'Full':(!$eligible?'Membership required':(current_user_can('ff_manage_own_bookings')?Admin_Operations::mini('book',0,'Book class',array('session_id'=>$s->id)):'Booking unavailable')));$trainer=$s->trainer_id?get_userdata($s->trainer_id):null;$rows[]=array('<strong>'.esc_html($s->title).'</strong><small>'.esc_html($s->description).'</small>',esc_html(Admin_Operations::stamp($s->starts_at).' → '.get_date_from_gmt($s->ends_at,'H:i')),esc_html($s->location),esc_html($trainer?$trainer->display_name:'Club team'),esc_html($available),$button);}
		Admin_Operations::table(array('Class','Time','Location','Trainer','Places','Book'),$rows);echo '</section>';
		echo '<section id="ff-bookings"><h2>My bookings</h2><p>Latest 50 bookings. Cancel before class starts to release your place.</p>';
		$bookings=$wpdb->get_results($wpdb->prepare("SELECT b.*,s.title,s.starts_at,s.status AS session_status FROM {$t['bookings']} b JOIN {$t['sessions']} s ON s.id=b.session_id WHERE b.user_id=%d ORDER BY b.booked_at DESC,b.id DESC LIMIT 50",$uid));$rows=array();
		foreach($bookings as $b){$status='cancelled'===$b->session_status?'Class cancelled':ucfirst($b->status);$rows[]=array(esc_html($b->title),esc_html(Admin_Operations::stamp($b->starts_at)),esc_html($status),'confirmed'===$b->status && 'scheduled'===$b->session_status && $b->starts_at>$now && current_user_can('ff_manage_own_bookings')?Admin_Operations::mini('cancel_booking',$b->id,'Cancel booking'):'');}Admin_Operations::table(array('Class','Starts','Status','Action'),$rows);echo '</section>';
		echo '<section id="ff-payments"><h2>My receipts</h2><p>Latest 50 recorded payments.</p>';$payments=$wpdb->get_results($wpdb->prepare("SELECT p.* FROM {$t['payments']} p JOIN {$t['memberships']} m ON m.id=p.membership_id WHERE m.user_id=%d ORDER BY p.id DESC LIMIT 50",$uid));$rows=array();
		foreach($payments as $p){$url=wp_nonce_url(admin_url('admin-post.php?action=ff_receipt&id='.absint($p->id)),'ff_receipt_'.$p->id);$rows[]=array(esc_html(Admin_Operations::stamp($p->paid_at)),esc_html(Admin_Operations::amount($p->amount_minor,$p->currency)),esc_html($p->voided_at?'Voided':'Recorded'),'<a href="'.esc_url($url).'">View / print FF-'.esc_html($p->id).'</a>');}Admin_Operations::table(array('Date','Amount','Status','Receipt'),$rows);echo '</section>';
		if(current_user_can('ff_view_own_progress')){echo '<section id="ff-progress"><h2>My progress</h2><p>Your latest 30 measurements.</p>';$progress=$wpdb->get_results($wpdb->prepare("SELECT * FROM {$t['progress']} WHERE user_id=%d ORDER BY recorded_at DESC,id DESC LIMIT 30",$uid));$rows=array();foreach($progress as $p){$rows[]=array(esc_html(Admin_Operations::stamp($p->recorded_at)),esc_html(ucwords(str_replace('_',' ',$p->metric_key))),esc_html($p->metric_value.' '.$p->metric_unit),esc_html($p->note));}Admin_Operations::table(array('Recorded','Metric','Value','Coach note'),$rows);echo '</section>';}
		echo '<section><h2>My attendance</h2><p>Your latest 30 check-ins.</p>';$checkins=$wpdb->get_results($wpdb->prepare("SELECT c.checked_in_at,s.title FROM {$t['checkins']} c LEFT JOIN {$t['sessions']} s ON s.id=c.session_id WHERE c.user_id=%d ORDER BY c.checked_in_at DESC,c.id DESC LIMIT 30",$uid));$rows=array();foreach($checkins as $c){$rows[]=array(esc_html(Admin_Operations::stamp($c->checked_in_at)),esc_html($c->title?:'Gym visit'));}Admin_Operations::table(array('Checked in','Visit'),$rows);echo '</section></div>';
		return ob_get_clean();
	}
}
