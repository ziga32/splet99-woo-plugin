<?php
namespace Splet99\Woo;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Plugin {

	const OWNER  = 'ziga32';
	const PAGE   = 'splet99-woo-settings';
	const OPTION = 'splet99_woo_settings';

	// User ID of the owner, filled from OWNER on first use.
	const OWNER_OPT = 'splet99_woo_owner';

	// Set on install; a site without it ran a version older than 0.15.0.
	const INSTALL_OPT = 'splet99_woo_install';

	// Features on the WooCommerce tab and whether each is on until the owner decides on that tab.
	const WOO_FEATURE_DEFAULTS = array(
		'lowest_price'       => false,
		'odstop'             => true,
		'free_shipping_only' => true,
	);

	// Features whose default was switched on later; shops that ran an older version keep them off.
	const LATER_DEFAULTS = array( 'free_shipping_only' );

	public static function init() {
		add_action( 'plugins_loaded', array( __CLASS__, 'mark_install' ) );

		Settings::init();
	}

	public static function settings() {
		$saved = get_option( self::OPTION, array() );

		return wp_parse_args(
			is_array( $saved ) ? $saved : array(),
			array(
				'exempt_users'   => array(),
				'hidden_plugins' => array(),
				'hidden_menu'    => array(),
				'woo_features'   => array(),
				Images::FIELD    => array(),
			)
		);
	}

	// Tracked per tab: 0.6.0 stored every key on any save, so key presence alone can't be trusted.
	public static function is_saved( $key ) {
		$saved = get_option( self::OPTION, array() );

		return is_array( $saved )
			&& isset( $saved['saved_tabs'] )
			&& in_array( $key, (array) $saved['saved_tabs'], true );
	}

	// Features the owner has saved on the WooCommerce tab, so their defaults no longer apply.
	private static function decided_features() {
		$stored = get_option( self::OPTION, array() );

		if ( is_array( $stored ) && isset( $stored['woo_decided'] ) ) {
			return (array) $stored['woo_decided'];
		}

		// Saves from 0.10.x / 0.11.0 only decided lowest_price; odstop was off by default there.
		return self::is_saved( 'woo_features' ) ? array( 'lowest_price' ) : array();
	}

	// True once the owner has saved the WooCommerce tab with this feature on the form.
	public static function feature_decided( $feature ) {
		return in_array( $feature, self::decided_features(), true );
	}

	public static function feature_enabled( $feature ) {
		if ( self::feature_decided( $feature ) ) {
			$settings = self::settings();

			return in_array( $feature, (array) $settings['woo_features'], true );
		}

		return ! empty( self::WOO_FEATURE_DEFAULTS[ $feature ] );
	}

	// Fresh installs get the new defaults; on a fresh install the settings option doesn't exist yet.
	public static function activate() {
		if ( false !== get_option( self::INSTALL_OPT ) ) {
			return;
		}

		if ( false !== get_option( self::OPTION ) ) {
			self::keep_old_defaults();
			return;
		}

		add_option( self::INSTALL_OPT, SPLET99_WOO_VERSION );
		add_option( Images::FRESH_OPT, 1 );
	}

	// Updates don't fire the activation hook, so a shop updated from before 0.15.0 lands here.
	public static function mark_install() {
		if ( false === get_option( self::INSTALL_OPT ) ) {
			self::keep_old_defaults();
		}
	}

	// Records the later defaults as decided-off, so updating doesn't change how a live shop behaves.
	private static function keep_old_defaults() {
		$stored  = get_option( self::OPTION, array() );
		$stored  = is_array( $stored ) ? $stored : array();
		$decided = self::decided_features();

		$stored['woo_decided'] = array_values( array_unique( array_merge( $decided, self::LATER_DEFAULTS ) ) );

		update_option( self::OPTION, $stored );
		add_option( self::INSTALL_OPT, SPLET99_WOO_VERSION );
	}

	// The owner is stored by user ID; on sites that ran older versions it is filled once from the OWNER login.
	public static function owner_id() {
		$id = get_option( self::OWNER_OPT, false );

		if ( false !== $id && ( (int) $id || ! is_admin() ) ) {
			return (int) $id;
		}

		$user = get_user_by( 'login', self::OWNER );
		$id   = $user ? (int) $user->ID : 0;

		update_option( self::OWNER_OPT, $id );

		return $id;
	}

	// Requiring manage_options too means a stranger who registers that login on a site gets nothing.
	public static function is_owner() {
		$id = get_current_user_id();

		return $id && self::owner_id() === $id && current_user_can( 'manage_options' );
	}

	public static function own_basename() {
		return plugin_basename( SPLET99_WOO_FILE );
	}

	// Visibility lives in its own file: if a scanner strips it, everything else keeps working.
	public static function visibility_ready() {
		return class_exists( Visibility::class, false ) && method_exists( Visibility::class, 'ready' ) && Visibility::ready();
	}
}
