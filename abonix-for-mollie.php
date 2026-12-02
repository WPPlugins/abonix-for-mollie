<?php
/**
 * Plugin Name:       Abonix for Mollie
 * Description:       Sell recurring subscriptions with Mollie, without WooCommerce. One plan, automatic recurring payments and a subscriber list.
 * Version:           1.0.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Wiberzon
 * Author URI:        https://www.wiberzon.com/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       abonix-for-mollie
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Abonix_For_Mollie {
	const OPT = 'abnx_settings';
	const API = 'https://api.mollie.com/v2/';

	public static function init() {
		register_activation_hook( __FILE__, array( __CLASS__, 'install' ) );
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_abnx_save', array( __CLASS__, 'save' ) );
		add_shortcode( 'abonix_form', array( __CLASS__, 'form' ) );
		add_action( 'init', array( __CLASS__, 'handle_post' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'abnx_subs';
	}

	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( 'CREATE TABLE ' . self::table() . " (
			id bigint unsigned NOT NULL AUTO_INCREMENT,
			email varchar(190) NOT NULL,
			name varchar(190) NOT NULL DEFAULT '',
			plan varchar(60) NOT NULL,
			amount decimal(10,2) NOT NULL,
			period varchar(20) NOT NULL,
			customer_id varchar(40) DEFAULT '',
			subscription_id varchar(40) DEFAULT '',
			status varchar(20) NOT NULL DEFAULT 'pending',
			created datetime NOT NULL,
			PRIMARY KEY  (id)
		) " . $wpdb->get_charset_collate() . ';' );
	}

	public static function opt( $k = null ) {
		$o = wp_parse_args( get_option( self::OPT, array() ), array( 'api_key' => '', 'plan' => array(), 'success_url' => home_url( '/' ) ) );
		return $k ? $o[ $k ] : $o;
	}

	public static function periods() {
		return array(
			'month'   => __( 'per month', 'abonix-for-mollie' ),
			'quarter' => __( 'per quarter', 'abonix-for-mollie' ),
			'year'    => __( 'per year', 'abonix-for-mollie' ),
		);
	}

	public static function interval( $p ) {
		$map = array( 'month' => '1 month', 'quarter' => '3 months', 'year' => '12 months' );
		return isset( $map[ $p ] ) ? $map[ $p ] : '1 month';
	}

	public static function mollie( $method, $path, $body = null ) {
		$args = array(
			'method'  => $method,
			'timeout' => 20,
			'headers' => array(
				'Authorization' => 'Bearer ' . self::opt( 'api_key' ),
				'Content-Type'  => 'application/json',
			),
		);
		if ( $body ) {
			$args['body'] = wp_json_encode( $body );
		}
		$r = wp_remote_request( self::API . $path, $args );
		if ( is_wp_error( $r ) ) {
			return array();
		}
		$d = json_decode( wp_remote_retrieve_body( $r ), true );
		return is_array( $d ) ? $d : array();
	}

	public static function routes() {
		register_rest_route(
			'abonix-for-mollie/v1',
			'/webhook',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'webhook' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/* Admin */
	public static function menu() {
		add_menu_page( 'Abonix', 'Abonix', 'manage_options', 'abonix-for-mollie', array( __CLASS__, 'subscribers' ), 'dashicons-update', 56 );
		add_submenu_page( 'abonix-for-mollie', __( 'Settings', 'abonix-for-mollie' ), __( 'Settings', 'abonix-for-mollie' ), 'manage_options', 'abonix-for-mollie-settings', array( __CLASS__, 'settings' ) );
	}

	public static function subscribers() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id DESC LIMIT 200', self::table() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		echo '<div class="wrap"><h1>' . esc_html__( 'Abonix – Subscribers', 'abonix-for-mollie' ) . '</h1><table class="widefat striped"><thead><tr>';
		foreach ( array( __( 'Name', 'abonix-for-mollie' ), __( 'Email', 'abonix-for-mollie' ), __( 'Plan', 'abonix-for-mollie' ), __( 'Amount', 'abonix-for-mollie' ), __( 'Status', 'abonix-for-mollie' ), __( 'Date', 'abonix-for-mollie' ) ) as $h ) {
			echo '<th>' . esc_html( $h ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( (array) $rows as $s ) {
			echo '<tr><td>' . esc_html( $s->name ) . '</td><td>' . esc_html( $s->email ) . '</td><td>' . esc_html( $s->plan ) . '</td><td>' . esc_html( $s->amount . ' € ' . $s->period ) . '</td><td>' . esc_html( $s->status ) . '</td><td>' . esc_html( $s->created ) . '</td></tr>';
		}
		echo '</tbody></table></div>';
	}

	public static function settings() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$o = self::opt();
		$p = wp_parse_args( $o['plan'], array( 'name' => '', 'amount' => '', 'period' => 'month' ) );
		echo '<div class="wrap"><h1>' . esc_html__( 'Abonix – Settings', 'abonix-for-mollie' ) . '</h1>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'abnx_save' );
		echo '<input type="hidden" name="action" value="abnx_save">';
		echo '<h2>' . esc_html__( 'Mollie API key', 'abonix-for-mollie' ) . '</h2><p><input type="password" name="api_key" class="regular-text" value="' . esc_attr( $o['api_key'] ) . '" placeholder="live_… / test_…"></p>';
		echo '<p>' . esc_html__( 'Return page after payment:', 'abonix-for-mollie' ) . ' <input type="url" name="success_url" class="regular-text" value="' . esc_attr( $o['success_url'] ) . '"></p>';
		echo '<h2>' . esc_html__( 'Plan', 'abonix-for-mollie' ) . '</h2><p>';
		echo '<input name="plan_name" placeholder="' . esc_attr__( 'Plan name', 'abonix-for-mollie' ) . '" value="' . esc_attr( $p['name'] ) . '"> ';
		echo '<input name="plan_amount" type="number" step="0.01" min="0" placeholder="' . esc_attr__( 'Price in €', 'abonix-for-mollie' ) . '" value="' . esc_attr( $p['amount'] ) . '"> <select name="plan_period">';
		foreach ( self::periods() as $k => $l ) {
			echo '<option value="' . esc_attr( $k ) . '"' . selected( $p['period'], $k, false ) . '>' . esc_html( $l ) . '</option>';
		}
		echo '</select></p><p>' . esc_html__( 'Shortcode:', 'abonix-for-mollie' ) . ' <code>[abonix_form]</code></p>';
		submit_button();
		echo '</form></div>';
	}

	public static function save() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Access denied.', 'abonix-for-mollie' ) );
		}
		check_admin_referer( 'abnx_save' );
		$period = isset( $_POST['plan_period'] ) ? sanitize_key( wp_unslash( $_POST['plan_period'] ) ) : 'month';
		$amount = isset( $_POST['plan_amount'] ) ? (float) sanitize_text_field( wp_unslash( $_POST['plan_amount'] ) ) : 0;
		$name   = isset( $_POST['plan_name'] ) ? sanitize_text_field( wp_unslash( $_POST['plan_name'] ) ) : '';
		update_option(
			self::OPT,
			array(
				'api_key'     => isset( $_POST['api_key'] ) ? sanitize_text_field( wp_unslash( $_POST['api_key'] ) ) : '',
				'success_url' => isset( $_POST['success_url'] ) ? esc_url_raw( wp_unslash( $_POST['success_url'] ) ) : home_url( '/' ),
				'plan'        => ( $name && $amount > 0 ) ? array( 'name' => $name, 'amount' => number_format( $amount, 2, '.', '' ), 'period' => array_key_exists( $period, self::periods() ) ? $period : 'month' ) : array(),
			)
		);
		wp_safe_redirect( admin_url( 'admin.php?page=abonix-for-mollie-settings&updated=1' ) );
		exit;
	}

	/* Public form */
	public static function form() {
		$p = self::opt( 'plan' );
		if ( empty( $p['name'] ) ) {
			return '<p>' . esc_html__( 'No plan configured yet.', 'abonix-for-mollie' ) . '</p>';
		}
		$per = self::periods();
		$h   = '<form method="post" class="abonix-form" style="max-width:460px;display:grid;gap:12px">' . wp_nonce_field( 'abnx_sub', '_abnx', true, false );
		$h  .= '<input type="hidden" name="abnx_action" value="subscribe">';
		$h  .= '<input name="abnx_name" required placeholder="' . esc_attr__( 'Your name', 'abonix-for-mollie' ) . '">';
		$h  .= '<input name="abnx_email" type="email" required placeholder="' . esc_attr__( 'Your email', 'abonix-for-mollie' ) . '">';
		$h  .= '<p>' . esc_html( $p['name'] . ' – ' . $p['amount'] . ' € ' . ( isset( $per[ $p['period'] ] ) ? $per[ $p['period'] ] : '' ) ) . '</p>';
		$h  .= '<button type="submit">' . esc_html__( 'Subscribe', 'abonix-for-mollie' ) . '</button></form>';
		return $h;
	}

	public static function handle_post() {
		if ( isset( $_POST['abnx_action'] ) && 'subscribe' === $_POST['abnx_action'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			self::subscribe();
		}
	}

	public static function subscribe() {
		if ( ! isset( $_POST['_abnx'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_abnx'] ) ), 'abnx_sub' ) ) {
			wp_die( esc_html__( 'Session expired, please try again.', 'abonix-for-mollie' ) );
		}
		$p = self::opt( 'plan' );
		if ( empty( $p['name'] ) ) {
			wp_die( esc_html__( 'Plan not found.', 'abonix-for-mollie' ) );
		}
		$email = isset( $_POST['abnx_email'] ) ? sanitize_email( wp_unslash( $_POST['abnx_email'] ) ) : '';
		$name  = isset( $_POST['abnx_name'] ) ? sanitize_text_field( wp_unslash( $_POST['abnx_name'] ) ) : '';
		if ( ! is_email( $email ) ) {
			wp_die( esc_html__( 'Invalid email.', 'abonix-for-mollie' ) );
		}
		$c = self::mollie( 'POST', 'customers', array( 'name' => $name, 'email' => $email ) );
		if ( empty( $c['id'] ) ) {
			wp_die( esc_html__( 'Payment connection failed.', 'abonix-for-mollie' ) );
		}
		global $wpdb;
		$wpdb->insert( self::table(), array( 'email' => $email, 'name' => $name, 'plan' => $p['name'], 'amount' => $p['amount'], 'period' => $p['period'], 'customer_id' => $c['id'], 'created' => current_time( 'mysql' ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$pay = self::mollie(
			'POST',
			'payments',
			array(
				'amount'       => array( 'currency' => 'EUR', 'value' => $p['amount'] ),
				'customerId'   => $c['id'],
				'sequenceType' => 'first',
				'description'  => $p['name'],
				'redirectUrl'  => self::opt( 'success_url' ),
				'webhookUrl'   => rest_url( 'abonix-for-mollie/v1/webhook' ),
				'metadata'     => array( 'abnx_id' => $wpdb->insert_id ),
			)
		);
		if ( empty( $pay['_links']['checkout']['href'] ) ) {
			wp_die( esc_html__( 'The payment could not be created.', 'abonix-for-mollie' ) );
		}
		wp_redirect( esc_url_raw( $pay['_links']['checkout']['href'] ) ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect
		exit;
	}

	public static function webhook( WP_REST_Request $r ) {
		$id = sanitize_text_field( (string) $r->get_param( 'id' ) );
		if ( ! $id ) {
			return new WP_REST_Response( '', 200 );
		}
		$pay = self::mollie( 'GET', 'payments/' . rawurlencode( $id ) );
		global $wpdb;
		$t   = self::table();
		$row = null;
		if ( ! empty( $pay['metadata']['abnx_id'] ) ) {
			$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', self::table(), (int) $pay['metadata']['abnx_id'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		} elseif ( ! empty( $pay['subscriptionId'] ) ) {
			$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE subscription_id = %s', self::table(), $pay['subscriptionId'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}
		if ( ! $row ) {
			return new WP_REST_Response( '', 200 );
		}
		$st = isset( $pay['status'] ) ? $pay['status'] : '';
		if ( 'paid' === $st && isset( $pay['sequenceType'] ) && 'first' === $pay['sequenceType'] && ! $row->subscription_id ) {
			$s = self::mollie(
				'POST',
				'customers/' . rawurlencode( $row->customer_id ) . '/subscriptions',
				array(
					'amount'      => array( 'currency' => 'EUR', 'value' => $row->amount ),
					'interval'    => self::interval( $row->period ),
					'startDate'   => gmdate( 'Y-m-d', strtotime( '+' . self::interval( $row->period ) ) ),
					'description' => $row->plan . ' #' . $row->id,
					'webhookUrl'  => rest_url( 'abonix-for-mollie/v1/webhook' ),
				)
			);
			$wpdb->update( $t, array( 'status' => 'active', 'subscription_id' => isset( $s['id'] ) ? $s['id'] : '' ), array( 'id' => $row->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			/* translators: %s: plan name */
			wp_mail( $row->email, get_bloginfo( 'name' ), sprintf( __( 'Welcome! Your subscription "%s" is active.', 'abonix-for-mollie' ), $row->plan ) );
		} elseif ( in_array( $st, array( 'failed', 'expired' ), true ) && 'active' === $row->status ) {
			$wpdb->update( $t, array( 'status' => 'failed' ), array( 'id' => $row->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		} elseif ( 'paid' === $st && 'failed' === $row->status ) {
			$wpdb->update( $t, array( 'status' => 'active' ), array( 'id' => $row->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
		return new WP_REST_Response( '', 200 );
	}
}

Abonix_For_Mollie::init();