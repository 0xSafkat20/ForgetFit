<?php
/** Connected operations dashboard. @package ForgetFitCore */
namespace ForgetFit\Core;
if ( ! defined( 'ABSPATH' ) ) { exit; }

final class Admin_Foundation {
	public static function register() {
		add_action( 'admin_menu', array( __CLASS__, 'add_menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_action( 'admin_bar_menu', array( __CLASS__, 'admin_bar' ), 80 );
	}
	public static function add_menu() {
		add_menu_page( __( 'ForgetFit Dashboard', 'forgetfit-core' ), 'ForgetFit', 'ff_view_reports', 'forgetfit', array( __CLASS__, 'render' ), 'dashicons-heart', 26 );
	}
	public static function admin_bar( $bar ) {
		if ( current_user_can( 'ff_view_reports' ) ) {
			$bar->add_node( array( 'id' => 'forgetfit-dashboard', 'title' => __( 'ForgetFit dashboard', 'forgetfit-core' ), 'href' => admin_url( 'admin.php?page=forgetfit' ) ) );
		}
	}
	public static function enqueue_assets( $hook ) {
		if ( ! in_array( $hook, array( 'toplevel_page_forgetfit', 'forgetfit_page_forgetfit-leads', 'forgetfit_page_forgetfit-plans', 'forgetfit_page_forgetfit-members', 'forgetfit_page_forgetfit-payments', 'forgetfit_page_forgetfit-schedule', 'forgetfit_page_forgetfit-attendance' ), true ) ) { return; }
		wp_enqueue_style( 'forgetfit-core-admin', FORGETFIT_CORE_URL . 'assets/css/admin.css', array(), (string) filemtime( FORGETFIT_CORE_PATH . 'assets/css/admin.css' ) );
	}
	/** Shared navigation, respecting each destination's permission. */
	public static function navigation( $active = 'forgetfit' ) {
		$links = array(
			'forgetfit' => array( 'Overview', 'ff_view_reports' ),
			'forgetfit-leads' => array( 'Lead inbox', 'ff_manage_leads' ),
			'forgetfit-plans' => array( 'Plans', 'ff_manage_plans' ),
			'forgetfit-members' => array( 'Members', 'ff_manage_members' ),
			'forgetfit-payments' => array( 'Payments', 'ff_manage_payments' ),
			'forgetfit-schedule' => array( 'Schedule', 'ff_manage_schedule' ),
			'forgetfit-attendance' => array( 'Attendance', 'ff_manage_attendance' ),
		);
		echo '<nav class="ff-workspace-nav" aria-label="' . esc_attr__( 'ForgetFit workspace', 'forgetfit-core' ) . '"><span class="ff-workspace-brand">FORGET<span>FIT</span><small>ADMIN WORKSPACE</small></span><div>';
		foreach ( $links as $slug => $link ) {
			if ( current_user_can( $link[1] ) ) {
				echo '<a ' . ( $slug === $active ? 'aria-current="page" ' : '' ) . 'href="' . esc_url( admin_url( 'admin.php?page=' . $slug ) ) . '">' . esc_html( $link[0] ) . '</a>';
			}
		}
		echo '</div><a class="ff-view-site" href="' . esc_url( home_url( '/' ) ) . '">' . esc_html__( 'View website', 'forgetfit-core' ) . ' <span aria-hidden="true">&#8599;</span></a></nav>';
	}
	public static function render() {
		if ( ! current_user_can( 'ff_view_reports' ) ) { wp_die( esc_html__( 'You do not have permission to view this page.', 'forgetfit-core' ) ); }
		$data = self::dashboard_data();
		require FORGETFIT_CORE_PATH . 'includes/views/dashboard.php';
	}
	/** Read actual operational data; never substitute demo statistics. */
	public static function dashboard_data() {
		global $wpdb;
		$tables = Schema::tables();
		$data = array( 'counts' => array_fill_keys( array_keys( Lead_Repository::statuses() ), 0 ), 'recent' => array(), 'plans' => array(), 'activity' => array(), 'health' => array() );
		foreach ( $tables as $key => $table ) {
			$data['health'][ $key ] = $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
		}
		if ( $data['health']['leads'] ) {
			$rows = $wpdb->get_results( "SELECT status, COUNT(*) AS total FROM {$tables['leads']} GROUP BY status" ); // Internal schema identifiers only.
			foreach ( $rows as $row ) {
				if ( isset( $data['counts'][ $row->status ] ) ) { $data['counts'][ $row->status ] = (int) $row->total; }
			}
			if ( current_user_can( 'ff_manage_leads' ) ) { $data['recent'] = Lead_Repository::query( array( 'per_page' => 5 ) )['items']; }
		}
		if ( $data['health']['plans'] ) { $data['plans'] = Plan_Repository::all(); }
		if ( $data['health']['audit_log'] && current_user_can( 'ff_view_audit_log' ) ) {
			$data['activity'] = $wpdb->get_results( "SELECT action, object_type, object_id, created_at FROM {$tables['audit_log']} ORDER BY created_at DESC, id DESC LIMIT 5" );
		}
		return $data;
	}
}
