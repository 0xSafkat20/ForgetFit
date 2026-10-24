<?php
/** Gym operations and shared validation. @package ForgetFitCore */
namespace ForgetFit\Core;
if ( ! defined( 'ABSPATH' ) ) { exit; }

final class Operations {
	const CAPS = array( 'member' => 'ff_manage_members', 'membership' => 'ff_manage_members', 'membership_status' => 'ff_manage_members', 'payment' => 'ff_manage_payments', 'void_payment' => 'ff_manage_payments', 'session' => 'ff_manage_schedule', 'cancel_session' => 'ff_manage_schedule', 'staff_booking' => 'ff_manage_schedule', 'checkin' => 'ff_manage_attendance', 'progress' => 'ff_manage_members', 'book' => 'ff_manage_own_bookings', 'cancel_booking' => 'ff_manage_own_bookings', 'staff_cancel_booking' => 'ff_manage_schedule' );
	public static function fail( $message ) { throw new \RuntimeException( $message ); }
	public static function now() { return current_time( 'mysql', true ); }
	public static function money( $value ) {
		if ( ! is_scalar( $value ) || ! preg_match( '/^\d{1,8}(?:\.\d{1,2})?$/D', (string) $value ) ) { self::fail( 'Enter a valid amount with no more than two decimal places.' ); }
		$parts = explode( '.', (string) $value );
		return (int) $parts[0] * 100 + (int) str_pad( isset( $parts[1] ) ? $parts[1] : '', 2, '0' );
	}
	public static function date( $value, $end = false, $time = false ) {
		$format = $time ? 'Y-m-d\TH:i' : 'Y-m-d';
		$date = \DateTimeImmutable::createFromFormat( '!' . $format, (string) $value, wp_timezone() );
		if ( ! $date || $date->format( $format ) !== $value ) { self::fail( 'Enter a valid date and time.' ); }
		if ( ! $time && $end ) { $date = $date->setTime( 23, 59, 59 ); }
		return $date->setTimezone( new \DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
	}
	public static function row( $key, $id ) {
		global $wpdb;
		$tables = Schema::tables();
		if ( ! isset( $tables[$key] ) ) { self::fail( 'Invalid record type.' ); }
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$tables[$key]} WHERE id = %d", absint( $id ) ) );
		if ( ! $row ) { self::fail( 'The requested record was not found.' ); }
		return $row;
	}
	public static function member( $id ) {
		$user = get_userdata( absint( $id ) );
		if ( ! $user || ! in_array( 'forgetfit_member', $user->roles, true ) ) { self::fail( 'Choose a registered gym member.' ); }
		return $user;
	}
	private static function write( $result ) { if ( false === $result ) { self::fail( 'The change could not be saved. Please try again.' ); } }
	public static function effective_status( $row ) {
		if ( 'active' !== $row->status ) { return $row->status; }
		if ( ! $row->starts_at || ! $row->expires_at ) { return 'pending'; }
		if ( $row->expires_at < self::now() ) { return 'expired'; }
		return $row->starts_at > self::now() ? 'scheduled' : 'active';
	}
	public static function covers( $user_id, $start, $end = null ) {
		global $wpdb;
		$t = Schema::tables()['memberships'];
		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $t WHERE user_id=%d AND status='active' AND starts_at<=%s AND expires_at>=%s LIMIT 1", $user_id, $start, $end ?: $start ) );
	}
	public static function paid( $membership_id ) {
		global $wpdb;
		$t = Schema::tables()['payments'];
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(SUM(amount_minor),0) FROM $t WHERE membership_id=%d AND voided_at IS NULL", $membership_id ) );
	}
	private static function no_overlap( $user_id, $start, $end, $except = 0 ) {
		global $wpdb;
		$t = Schema::tables()['memberships'];
		if ( $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $t WHERE user_id=%d AND id<>%d AND status IN ('active','paused') AND starts_at<=%s AND expires_at>=%s LIMIT 1", $user_id, $except, $end, $start ) ) ) { self::fail( 'This term overlaps an active or paused membership. Start the renewal after its expiry.' ); }
	}
	/** A common lock serializes capacity, ledger and attendance checks across workers. */
	public static function execute( $action, $input ) {
		global $wpdb;
		if ( ! isset( self::CAPS[$action] ) || ! current_user_can( self::CAPS[$action] ) ) { return new \WP_Error( 'forbidden', 'You do not have permission for this action.' ); }
		if ( FORGETFIT_CORE_SCHEMA_VERSION !== get_option( Schema::OPTION ) ) { return new \WP_Error( 'schema_not_ready', 'The club database upgrade is incomplete.' ); }
		$lock = 'ff_ops_' . md5( $wpdb->prefix );
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 5)', $lock ) ) ) { return new \WP_Error( 'busy', 'Another update is in progress. Please try again.' ); }
		try {
			self::write( $wpdb->query( 'START TRANSACTION' ) );
			$id = self::mutate( $action, $input );
			Audit_Log::record( 'operations_' . $action, $action, $id, array(), get_current_user_id() );
			self::write( $wpdb->query( 'COMMIT' ) );
			return $id;
		} catch ( \Throwable $error ) {
			$wpdb->query( 'ROLLBACK' );
			return new \WP_Error( 'invalid_operation', $error instanceof \RuntimeException ? $error->getMessage() : 'The update failed. Please check the submitted values and try again.' );
		} finally { $wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) ); }
	}
	private static function mutate( $action, $d ) {
		global $wpdb;
		$t = Schema::tables(); $now = self::now();
		$id = isset( $d['id'] ) ? absint( $d['id'] ) : 0;
		$uid = isset( $d['user_id'] ) ? absint( $d['user_id'] ) : 0;
		if ( 'member' === $action ) {
			$name = sanitize_text_field( $d['name'] ?? '' ); $email = sanitize_email( $d['email'] ?? '' );
			$lead_id = absint( $d['lead_id'] ?? 0 );
			if ( $lead_id ) {
				if ( ! current_user_can( 'ff_manage_leads' ) ) { self::fail( 'Lead-management access is required.' ); }
				$lead = self::row( 'leads', $lead_id ); $email = $lead->email;
				if ( ! $name ) { $name = $lead->name; }
			}
			if ( ! $name || ! is_email( $email ) ) { self::fail( 'A name and valid email are required.' ); }
			if ( $id ) {
				self::member( $id );
				$result = wp_update_user( array( 'ID' => $id, 'display_name' => $name ) );
			} else {
				$existing = email_exists( $email );
				if ( $existing ) { self::member( $existing ); $id = (int) $existing; $result = $id; }
				else {
					$result = wp_insert_user( array( 'user_login' => 'ff_' . str_replace( '-', '', wp_generate_uuid4() ), 'user_email' => $email, 'display_name' => $name, 'user_pass' => wp_generate_password( 32, true, true ), 'role' => 'forgetfit_member' ) );
				}
			}
			if ( is_wp_error( $result ) ) { self::fail( $result->get_error_message() ); }
			$id = (int) $result;
			update_user_meta( $id, 'ff_phone', sanitize_text_field( $d['phone'] ?? '' ) );
			if ( $lead_id ) {
				update_user_meta( $id, 'ff_lead_id', $lead_id );
				self::write( $wpdb->update( $t['leads'], array( 'status' => 'won', 'updated_at' => $now ), array( 'id' => $lead_id ) ) );
			}
			return $id;
		}
		if ( 'membership' === $action ) {
			self::member( $uid ); $plan = self::row( 'plans', $d['plan_id'] ?? 0 );
			if ( ! $plan->is_active ) { self::fail( 'Choose an active plan.' ); }
			$start = self::date( $d['starts'] ?? '' ); $end = self::date( $d['expires'] ?? '', true );
			if ( $end < $start ) { self::fail( 'Expiry must be on or after the start date.' ); }

			$token = sanitize_text_field( $d['token'] ?? '' );
			if ( ! preg_match( '/^[a-f0-9-]{36}$/D', $token ) ) { self::fail( 'Invalid submission. Reload the page.' ); }
			$existing = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$t['memberships']} WHERE external_reference=%s", $token ) );
			if ( $existing ) { return (int) $existing; }
			self::no_overlap( $uid, $start, $end );
			self::write( $wpdb->insert( $t['memberships'], array( 'user_id'=>$uid, 'plan_id'=>$plan->id, 'status'=>'active', 'agreed_amount_minor'=>self::money( $d['amount'] ?? '' ), 'currency'=>$plan->currency, 'starts_at'=>$start, 'expires_at'=>$end, 'cancellation_reason'=>'', 'external_reference'=>$token, 'created_at'=>$now, 'updated_at'=>$now ) ) );
			return (int) $wpdb->insert_id;
		}
		if ( 'membership_status' === $action ) {
			$row = self::row( 'memberships', $id ); $status = sanitize_key( $d['status'] ?? '' );
			if ( ! in_array( $status, array( 'active', 'paused', 'cancelled' ), true ) ) { self::fail( 'Choose a valid status.' ); }
			if ( 'cancelled' === $row->status ) { self::fail( 'Cancelled memberships are retained as history. Create a new term.' ); }
			if ( 'active' === $status ) {
				if ( ! $row->starts_at || ! $row->expires_at || $row->expires_at < $now ) { self::fail( 'Set up a new dated membership term to renew this member.' ); }
				self::no_overlap( $row->user_id, $row->starts_at, $row->expires_at, $id );
			}
			$reason = sanitize_textarea_field( $d['reason'] ?? '' );
			if ( 'cancelled' === $status && ! $reason ) { self::fail( 'Enter a cancellation reason.' ); }
			self::write( $wpdb->update( $t['memberships'], array( 'status'=>$status, 'updated_at'=>$now, 'cancelled_at'=>'cancelled' === $status ? $now : null, 'cancellation_reason'=>$reason ), array( 'id'=>$id ) ) );
			if ( 'active' !== $status ) {
				self::write( $wpdb->query( $wpdb->prepare( "UPDATE {$t['bookings']} b JOIN {$t['sessions']} s ON s.id=b.session_id SET b.status='cancelled', b.cancelled_at=%s WHERE b.user_id=%d AND b.status='confirmed' AND s.starts_at>%s AND s.starts_at>=%s AND s.starts_at<=%s", $now, $row->user_id, $now, $row->starts_at, $row->expires_at ) ) );
			}
			return $id;
		}
		if ( 'payment' === $action ) {
			$row = self::row( 'memberships', $d['membership_id'] ?? 0 );
			$token = sanitize_text_field( $d['token'] ?? '' );
			if ( ! preg_match( '/^[a-f0-9-]{36}$/D', $token ) ) { self::fail( 'Invalid submission. Reload the form.' ); }
			$existing = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$t['payments']} WHERE request_token=%s", $token ) );
			if ( $existing ) { return (int) $existing; }
			$amount = self::money( $d['amount'] ?? '' );
			if ( null === $row->agreed_amount_minor ) { self::fail( 'This legacy membership has no agreed amount. Create a new term before recording payments.' ); }
			if ( 'cancelled' === $row->status || $amount <= 0 || $amount > (int) $row->agreed_amount_minor - self::paid( $row->id ) ) { self::fail( 'Enter a positive amount no greater than the outstanding balance of a non-cancelled membership.' ); }
			$method = sanitize_key( $d['method'] ?? '' );
			if ( ! in_array( $method, array( 'cash', 'bank', 'card_terminal' ), true ) ) { self::fail( 'Choose a payment method.' ); }
			self::write( $wpdb->insert( $t['payments'], array( 'membership_id'=>$row->id, 'amount_minor'=>$amount, 'currency'=>$row->currency, 'method'=>$method, 'reference'=>substr( sanitize_text_field( $d['reference'] ?? '' ), 0, 190 ), 'request_token'=>$token, 'recorded_by'=>get_current_user_id(), 'paid_at'=>$now, 'void_reason'=>'' ) ) );
			return (int) $wpdb->insert_id;
		}
		if ( 'void_payment' === $action ) {
			$row = self::row( 'payments', $id ); $reason = sanitize_textarea_field( $d['reason'] ?? '' );
			if ( ! $reason || strlen( $reason ) > 500 ) { self::fail( 'Enter a correction reason of 500 characters or fewer.' ); }
			if ( ! $row->voided_at ) { self::write( $wpdb->update( $t['payments'], array( 'voided_at'=>$now, 'void_reason'=>$reason ), array( 'id'=>$id ) ) ); }
			return $id;
		}
		if ( 'session' === $action ) {
			$start = self::date( $d['starts'] ?? '', false, true ); $end = self::date( $d['ends'] ?? '', false, true );
			$capacity = filter_var( $d['capacity'] ?? '', FILTER_VALIDATE_INT, array( 'options'=>array( 'min_range'=>1, 'max_range'=>1000 ) ) );
			$title = sanitize_text_field( $d['title'] ?? '' ); $trainer = absint( $d['trainer_id'] ?? 0 ); $program = absint( $d['program_id'] ?? 0 );
			if ( ! $title || strlen( $title ) > 190 || ! $capacity || $end <= $start || $start <= $now ) { self::fail( 'Enter a title, capacity from 1 to 1000, and a future start/end time.' ); }
			if ( $trainer && ! user_can( $trainer, 'ff_access_trainer_portal' ) ) { self::fail( 'Choose an eligible trainer.' ); }
			if ( $program && ( 'ff_program' !== get_post_type( $program ) || 'publish' !== get_post_status( $program ) ) ) { self::fail( 'Choose a published program.' ); }
			if ( $trainer && $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$t['sessions']} WHERE trainer_id=%d AND id<>%d AND status='scheduled' AND starts_at<%s AND ends_at>%s LIMIT 1", $trainer, $id, $end, $start ) ) ) { self::fail( 'This trainer already has a class during that time.' ); }
			if ( $id ) {
				$old = self::row( 'sessions', $id );
				if ( 'scheduled' !== $old->status || $old->starts_at <= $now ) { self::fail( 'Only future scheduled classes can be edited.' ); }
				$booked = self::booked( $id );
				if ( $capacity < $booked ) { self::fail( 'Capacity cannot be lower than confirmed bookings.' ); }
				if ( $booked && ( $start !== $old->starts_at || $end !== $old->ends_at ) ) { self::fail( 'A booked class cannot be moved. Cancel it and create a new class.' ); }
			}
			$values = array( 'title'=>$title, 'description'=>sanitize_textarea_field( $d['description'] ?? '' ), 'location'=>substr( sanitize_text_field( $d['location'] ?? '' ), 0, 190 ), 'trainer_id'=>$trainer ?: null, 'program_id'=>$program ?: null, 'starts_at'=>$start, 'ends_at'=>$end, 'capacity'=>$capacity, 'status'=>'scheduled', 'updated_at'=>$now );
			if ( $id ) { self::write( $wpdb->update( $t['sessions'], $values, array( 'id'=>$id ) ) ); }
			else { $values['created_at']=$now; self::write( $wpdb->insert( $t['sessions'], $values ) ); $id=(int)$wpdb->insert_id; }
			return $id;
		}
		if ( 'cancel_session' === $action ) {
			$row = self::row( 'sessions', $id );
			if ( $row->starts_at <= $now ) { self::fail( 'Past or started classes cannot be cancelled.' ); }
			self::write( $wpdb->update( $t['sessions'], array( 'status'=>'cancelled', 'updated_at'=>$now ), array( 'id'=>$id ) ) );
			self::write( $wpdb->update( $t['bookings'], array( 'status'=>'cancelled', 'cancelled_at'=>$now ), array( 'session_id'=>$id, 'status'=>'confirmed' ) ) );
			return $id;
		}
		if ( in_array( $action, array( 'book', 'staff_booking' ), true ) ) {
			if ( 'book' === $action ) { $uid = get_current_user_id(); }
			self::member( $uid ); $row = self::row( 'sessions', $d['session_id'] ?? 0 );
			if ( 'scheduled' !== $row->status || $row->starts_at <= $now ) { self::fail( 'This class is no longer available to book.' ); }
			if ( ! self::covers( $uid, $row->starts_at, $row->ends_at ) ) { self::fail( 'An active membership must cover the entire class.' ); }
			$existing = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t['bookings']} WHERE user_id=%d AND session_id=%d", $uid, $row->id ) );
			if ( $existing && 'confirmed' === $existing->status ) { return (int) $existing->id; }
			if ( self::booked( $row->id ) >= (int)$row->capacity ) { self::fail( 'This class is full.' ); }
			if ( $wpdb->get_var( $wpdb->prepare( "SELECT b.id FROM {$t['bookings']} b JOIN {$t['sessions']} s ON s.id=b.session_id WHERE b.user_id=%d AND b.status='confirmed' AND s.status='scheduled' AND s.starts_at<%s AND s.ends_at>%s LIMIT 1", $uid, $row->ends_at, $row->starts_at ) ) ) { self::fail( 'The member already has a booking during this time.' ); }
			$values = array( 'session_id'=>$row->id, 'user_id'=>$uid, 'status'=>'confirmed', 'booked_at'=>$now, 'cancelled_at'=>null );
			if ( $existing ) { self::write( $wpdb->update( $t['bookings'], $values, array( 'id'=>$existing->id ) ) ); return (int)$existing->id; }
			self::write( $wpdb->insert( $t['bookings'], $values ) ); return (int)$wpdb->insert_id;
		}
		if ( in_array( $action, array( 'cancel_booking', 'staff_cancel_booking' ), true ) ) {
			$row = self::row( 'bookings', $id ); $session = self::row( 'sessions', $row->session_id );
			if ( 'cancel_booking' === $action && (int)$row->user_id !== get_current_user_id() ) { self::fail( 'You can only cancel your own bookings.' ); }
			if ( $session->starts_at <= $now ) { self::fail( 'Bookings can only be cancelled before the class starts.' ); }
			self::write( $wpdb->update( $t['bookings'], array( 'status'=>'cancelled', 'cancelled_at'=>$now ), array( 'id'=>$id ) ) ); return $id;
		}
		if ( 'checkin' === $action ) {
			self::member( $uid );
			if ( ! self::covers( $uid, $now ) ) { self::fail( 'This member has no active membership today.' ); }
			$sid = absint( $d['session_id'] ?? 0 ); $day = wp_date( 'Y-m-d' ); $from = self::date( $day ); $to = self::date( $day, true );
			if ( $sid ) {
				$session = self::row( 'sessions', $sid );
				if ( 'scheduled' !== $session->status || $session->starts_at < $from || $session->starts_at > $to || ! $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$t['bookings']} WHERE session_id=%d AND user_id=%d AND status='confirmed'", $sid, $uid ) ) ) { self::fail( 'Session attendance requires a confirmed booking for a class today.' ); }
			}
			$exists = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$t['checkins']} WHERE user_id=%d AND COALESCE(session_id,0)=%d AND checked_in_at BETWEEN %s AND %s", $uid, $sid, $from, $to ) );
			if ( $exists ) { return (int)$exists; }
			self::write( $wpdb->insert( $t['checkins'], array( 'user_id'=>$uid, 'session_id'=>$sid ?: null, 'checked_in_at'=>$now, 'recorded_by'=>get_current_user_id(), 'method'=>'manual' ) ) ); return (int)$wpdb->insert_id;
		}
		if ( 'progress' === $action ) {
			self::member( $uid ); $metric = sanitize_key( $d['metric'] ?? '' ); $value = $d['value'] ?? '';
			$metrics = self::metrics();
			if ( ! isset( $metrics[$metric] ) || ! is_numeric( $value ) || ! is_finite( (float)$value ) || (float)$value <= 0 || (float)$value > 10000 ) { self::fail( 'Choose a metric and enter a positive value up to 10,000.' ); }
			self::write( $wpdb->insert( $t['progress'], array( 'user_id'=>$uid, 'trainer_id'=>get_current_user_id(), 'metric_key'=>$metric, 'metric_value'=>round((float)$value,3), 'metric_unit'=>$metrics[$metric], 'note'=>sanitize_textarea_field( $d['note'] ?? '' ), 'recorded_at'=>$now ) ) ); return (int)$wpdb->insert_id;
		}
		self::fail( 'Unknown operation.' );
	}
	public static function metrics() { return array( 'weight'=>'kg', 'waist'=>'cm', 'squat'=>'kg', 'bench_press'=>'kg', 'run_distance'=>'km' ); }
	public static function booked( $sid ) { global $wpdb; $t=Schema::tables()['bookings']; return (int)$wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $t WHERE session_id=%d AND status='confirmed'", $sid ) ); }
}
