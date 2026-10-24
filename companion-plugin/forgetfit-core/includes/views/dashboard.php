<?php
/** Dashboard view. @package ForgetFitCore */
namespace ForgetFit\Core;
if ( ! defined( 'ABSPATH' ) ) { exit; }
$statuses = Lead_Repository::statuses();
$total = array_sum( $data['counts'] );
$active_plans = array_filter( $data['plans'], static function( $plan ) { return (bool) $plan->is_active; } );
$cards = array(
	array( 'New enquiries', $data['counts']['new'], 'Waiting for your first follow-up', 'new', 'email-alt' ),
	array( 'Visits booked', $data['counts']['visit_booked'], 'Leads at the visit-booked stage', 'visit_booked', 'calendar-alt' ),
	array( 'Won leads', $data['counts']['won'], 'Enquiries marked as won', 'won', 'yes-alt' ),
	array( 'Live plans', count( $active_plans ), 'Offers on your public website', 'plans', 'tickets-alt' ),
);
?>
<div class="wrap ff-core-admin ff-dashboard">
	<?php self::navigation(); ?>
	<header class="ff-dashboard-heading"><div><p class="ff-section-label">YOUR CLUB. YOUR CONTROL.</p><h1>Club overview<span>.</span></h1><p>Welcome back, <?php echo esc_html( wp_get_current_user()->display_name ); ?>. Here is where your club stands.</p></div><time datetime="<?php echo esc_attr( wp_date( 'Y-m-d' ) ); ?>"><?php echo esc_html( wp_date( 'l, j F Y' ) ); ?></time></header>
	<?php if ( in_array( false, $data['health'], true ) ) : ?><div class="notice notice-warning inline"><p>Some operational tables are unavailable. Affected totals may be incomplete. Check system status below.</p></div><?php endif; ?>
	<section class="ff-command-banner"><div><p class="ff-core-eyebrow">KEEP YOUR CLUB MOVING</p><h2>Every enquiry is<br>a stronger beginning.</h2><p>Your website enquiries and membership offers, together in one place.</p><div class="ff-core-actions">
	<?php if ( current_user_can( 'ff_manage_leads' ) ) : ?><a class="button button-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=forgetfit-leads&lead_status=new' ) ); ?>">Follow up new leads <span aria-hidden="true">&rarr;</span></a><?php endif; ?>
	<?php if ( current_user_can( 'ff_manage_plans' ) ) : ?><a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=forgetfit-plans' ) ); ?>">Manage plans</a><?php endif; ?></div></div><div class="ff-banner-mark" aria-hidden="true">FF<span>BUILD A STRONGER CLUB</span></div></section>
	<section class="ff-core-cards" aria-label="Current club statistics">
	<?php foreach ( $cards as $card ) : ?><article class="ff-core-card"><div class="ff-stat-label"><span><?php echo esc_html( $card[0] ); ?></span><span class="dashicons dashicons-<?php echo esc_attr( $card[4] ); ?>" aria-hidden="true"></span></div><strong><?php echo esc_html( number_format_i18n( $card[1] ) ); ?></strong><small><?php echo esc_html( $card[2] ); ?></small></article><?php endforeach; ?>
	</section>
	<div class="ff-dashboard-grid">
		<section class="ff-core-panel"><div class="ff-core-panel__header"><div><p class="ff-section-label">FROM YOUR WEBSITE</p><h2>Recent enquiries</h2></div><?php if ( current_user_can( 'ff_manage_leads' ) ) : ?><a href="<?php echo esc_url( admin_url( 'admin.php?page=forgetfit-leads' ) ); ?>">View all &rarr;</a><?php endif; ?></div>
		<?php if ( ! current_user_can( 'ff_manage_leads' ) ) : ?><p class="ff-empty">Lead details are available to staff with lead-management access.</p>
		<?php elseif ( ! $data['recent'] ) : ?><div class="ff-empty"><span class="dashicons dashicons-email-alt" aria-hidden="true"></span><strong>Your next member starts here.</strong><span>Free-pass requests from your website will appear automatically.</span><a href="<?php echo esc_url( function_exists( 'forgetfit_page_url' ) ? forgetfit_page_url( 'contact' ) : home_url( '/' ) ); ?>">View the enquiry form &rarr;</a></div>
		<?php else : ?><div class="ff-table-wrap"><table class="widefat ff-data-table"><thead><tr><th scope="col">Name</th><th scope="col">Status</th><th scope="col">Received</th></tr></thead><tbody><?php foreach ( $data['recent'] as $lead ) : ?><tr><td><a href="<?php echo esc_url( admin_url( 'admin.php?page=forgetfit-leads&lead_id=' . absint( $lead->id ) ) ); ?>"><strong><?php echo esc_html( $lead->name ); ?></strong></a><small><?php echo esc_html( $lead->email ); ?></small></td><td><span class="ff-status ff-status--<?php echo esc_attr( $lead->status ); ?>"><?php echo esc_html( isset( $statuses[ $lead->status ] ) ? $statuses[ $lead->status ] : $lead->status ); ?></span></td><td><?php echo esc_html( get_date_from_gmt( $lead->created_at, 'M j, Y' ) ); ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></section>
		<section class="ff-core-panel"><div class="ff-core-panel__header"><div><p class="ff-section-label">ALL-TIME ENQUIRIES</p><h2>Lead pipeline</h2></div><span><?php echo esc_html( number_format_i18n( $total ) ); ?> total</span></div><div class="ff-pipeline"><?php foreach ( $statuses as $key => $label ) : ?><div><div class="ff-pipeline-label"><span><?php echo esc_html( $label ); ?></span><strong><?php echo esc_html( number_format_i18n( $data['counts'][ $key ] ) ); ?></strong></div><meter min="0" max="<?php echo esc_attr( max( 1, $total ) ); ?>" value="<?php echo esc_attr( $data['counts'][ $key ] ); ?>" aria-label="<?php echo esc_attr( $label ); ?>"><?php echo esc_html( $data['counts'][ $key ] ); ?></meter></div><?php endforeach; ?><p>Current stages across all enquiries. Updates in the lead inbox appear here on refresh.</p></div></section>
	</div>
	<section class="ff-website-section"><div class="ff-section-heading"><div><p class="ff-section-label">CONNECTED TO YOUR FRONTEND</p><h2>Manage your website</h2></div><span>One website. One source of truth.</span></div><div class="ff-shortcuts">
	<?php
	$shortcuts = array(
		array( 'Members & renewals', 'Create accounts, assign plans and track membership terms.', 'admin.php?page=forgetfit-members', 'ff_manage_members', 'groups' ),
		array( 'Payments & receipts', 'Record received fees and review membership balances.', 'admin.php?page=forgetfit-payments', 'ff_manage_payments', 'money-alt' ),
		array( 'Class schedule', 'Assign trainers, manage capacity and book members.', 'admin.php?page=forgetfit-schedule', 'ff_manage_schedule', 'calendar-alt' ),
		array( 'Attendance', 'Check members in and review their visit history.', 'admin.php?page=forgetfit-attendance', 'ff_manage_attendance', 'yes-alt' ),
		array( 'Membership plans', 'Update prices, benefits and featured offers.', 'admin.php?page=forgetfit-plans', 'ff_manage_plans', 'tickets-alt' ),
		array( 'Homepage & contact', 'Edit your headline, announcement and contact details.', 'customize.php?autofocus[section]=forgetfit_home', 'edit_theme_options', 'admin-customizer' ),
		array( 'Training programs', 'Publish and edit the programs visitors can explore.', 'edit.php?post_type=ff_program', 'edit_posts', 'universal-access-alt' ),
		array( 'Trainer profiles', 'Keep your coaching team and biographies up to date.', 'edit.php?post_type=ff_trainer', 'edit_posts', 'groups' ),
		array( 'Member reviews', 'Manage the testimonials featured on your website.', 'edit.php?post_type=ff_review', 'edit_posts', 'format-quote' ),
		array( 'Training guides', 'Write and publish helpful articles for your members.', 'edit.php', 'edit_posts', 'welcome-write-blog' ),
	);
	foreach ( $shortcuts as $shortcut ) : if ( ! current_user_can( $shortcut[3] ) ) { continue; } ?>
	<a class="ff-shortcut" href="<?php echo esc_url( admin_url( $shortcut[2] ) ); ?>"><span class="dashicons dashicons-<?php echo esc_attr( $shortcut[4] ); ?>" aria-hidden="true"></span><strong><?php echo esc_html( $shortcut[0] ); ?></strong><span><?php echo esc_html( $shortcut[1] ); ?></span><b aria-hidden="true">&rarr;</b></a><?php endforeach; ?>
	</div></section>
	<div class="ff-dashboard-grid ff-dashboard-bottom">
	<section class="ff-core-panel"><div class="ff-core-panel__header"><h2>Live membership offers</h2><?php if ( current_user_can( 'ff_manage_plans' ) ) : ?><a href="<?php echo esc_url( admin_url( 'admin.php?page=forgetfit-plans' ) ); ?>">Edit offers &rarr;</a><?php endif; ?></div><ul class="ff-core-status-list"><?php foreach ( $active_plans as $plan ) : ?><li><span><?php echo esc_html( $plan->name ); ?><small><?php echo $plan->is_featured ? 'Featured on website' : 'Published on website'; ?></small></span><span><strong><?php echo esc_html( $plan->currency . ' ' . number_format_i18n( $plan->price_minor / 100, 2 ) ); ?></strong><small><?php $periods = Plan_Repository::billing_periods(); echo esc_html( isset( $periods[ $plan->billing_period ] ) ? $periods[ $plan->billing_period ] : $plan->billing_period ); ?></small></span></li><?php endforeach; ?></ul><?php if ( ! $active_plans ) : ?><p class="ff-empty">No live offers. Activate a membership plan to show it on your website.</p><?php endif; ?></section>
	<?php if ( current_user_can( 'ff_view_audit_log' ) ) : ?><section class="ff-core-panel"><div class="ff-core-panel__header"><h2>Recent activity</h2><span>Latest 5 changes</span></div><ul class="ff-core-status-list"><?php foreach ( $data['activity'] as $event ) : ?><li><span><?php echo esc_html( ucfirst( str_replace( '_', ' ', $event->action ) ) ); ?><small><?php echo esc_html( ucfirst( str_replace( '_', ' ', $event->object_type ) ) . ' #' . absint( $event->object_id ) ); ?></small></span><time><?php echo esc_html( get_date_from_gmt( $event->created_at, 'M j, H:i' ) ); ?></time></li><?php endforeach; ?></ul><?php if ( ! $data['activity'] ) : ?><p class="ff-empty">Lead and plan changes will appear here.</p><?php endif; ?></section><?php endif; ?>
	</div>
	<?php if ( current_user_can( 'ff_manage_settings' ) ) : ?><details class="ff-system-status"><summary>System status <span><?php echo esc_html( count( array_filter( $data['health'] ) ) . '/' . count( $data['health'] ) ); ?> data tables available</span></summary><ul class="ff-core-status-list"><?php foreach ( $data['health'] as $key => $ready ) : ?><li><span><?php echo esc_html( ucfirst( str_replace( '_', ' ', $key ) ) ); ?></span><strong class="<?php echo $ready ? 'is-ready' : 'is-missing'; ?>"><?php echo $ready ? 'Ready' : 'Unavailable'; ?></strong></li><?php endforeach; ?></ul></details><?php endif; ?>
	<p class="ff-workspace-footer">FORGETFIT <span>Operations workspace &middot; Data updates when you reload this page.</span></p>
</div>
