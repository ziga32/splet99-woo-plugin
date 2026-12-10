<?php
/**
 * Plugin Name:          Splet99 Woo
 * Plugin URI:           https://github.com/ziga32/splet99-woo-plugin
 * Description:          Orodja Splet99 za spletne trgovine WooCommerce, ki jih vzdržujemo.
 * Version:              0.15.6
 * Requires at least:    6.0
 * Requires PHP:         7.4
 * Requires Plugins:     woocommerce
 * WC requires at least: 8.0
 * Author:               Splet99 d.o.o.
 * Author URI:           https://splet99.net
 * Text Domain:          splet99-woo
 * Update URI:           https://github.com/ziga32/splet99-woo-plugin
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// A second copy of the plugin (e.g. a leftover folder) is already loaded: loading this one would redeclare its classes.
// Closures, not functions, below: PHP declares top-level functions before this return runs.
if ( defined( 'SPLET99_WOO_VERSION' ) ) {
	return;
}

define( 'SPLET99_WOO_VERSION', '0.15.6' );
define( 'SPLET99_WOO_FILE', __FILE__ );
define( 'SPLET99_WOO_DIR', plugin_dir_path( __FILE__ ) );
define( 'SPLET99_WOO_URL', plugin_dir_url( __FILE__ ) );

// Self-contained, loaded first so integrity_report() works even when the rest of the plugin can't load.
if ( is_readable( SPLET99_WOO_DIR . 'includes/integrity.php' ) ) {
	require_once SPLET99_WOO_DIR . 'includes/integrity.php';
}

// Every file and class is checked before anything is hooked, so a damaged or mixed install
// switches the plugin off with a notice instead of taking the whole site down.
$splet99_woo_boot = function () {
	$classes = array(
		'Plugin'        => 'class-plugin.php',
		'Settings'      => 'class-settings.php',
		'Branding'      => 'class-branding.php',
		'Updater'       => 'class-updater.php',
		'I18n'          => 'class-i18n.php',
		'Lowest_Price'  => 'class-lowest-price.php',
		'Odstop'        => 'class-odstop.php',
		'Free_Shipping' => 'class-free-shipping.php',
		'Columns'       => 'class-columns.php',
		'Images'        => 'class-images.php',
	);

	foreach ( $classes as $class => $file ) {
		if ( ! is_readable( SPLET99_WOO_DIR . 'includes/' . $file ) ) {
			throw new \RuntimeException( 'missing includes/' . $file );
		}

		// Already declared by another copy: requiring this file would be a fatal error try/catch can't stop.
		if ( class_exists( 'Splet99\\Woo\\' . $class, false ) ) {
			throw new \RuntimeException( 'class ' . $class . ' is already loaded from ' . ( new \ReflectionClass( 'Splet99\\Woo\\' . $class ) )->getFileName() );
		}
	}

	foreach ( $classes as $class => $file ) {
		require_once SPLET99_WOO_DIR . 'includes/' . $file;

		if ( ! class_exists( 'Splet99\\Woo\\' . $class, false ) || ! method_exists( 'Splet99\\Woo\\' . $class, 'init' ) ) {
			throw new \RuntimeException( 'includes/' . $file . ' does not define ' . $class . '::init()' );
		}
	}

	foreach ( array( array( 'Plugin', 'is_owner' ), array( 'Plugin', 'owner_id' ), array( 'Plugin', 'visibility_ready' ) ) as $method ) {
		if ( ! method_exists( 'Splet99\\Woo\\' . $method[0], $method[1] ) ) {
			throw new \RuntimeException( 'missing ' . $method[0] . '::' . $method[1] . '()' );
		}
	}

	if ( method_exists( \Splet99\Woo\Plugin::class, 'activate' ) ) {
		register_activation_hook( SPLET99_WOO_FILE, array( \Splet99\Woo\Plugin::class, 'activate' ) );
	}

	// Optional: what non-owners don't see. If a malware scanner strips this file, only hiding stops.
	$visibility = false;

	try {
		if ( is_readable( SPLET99_WOO_DIR . 'includes/class-visibility.php' ) && ! class_exists( 'Splet99\\Woo\\Visibility', false ) ) {
			require_once SPLET99_WOO_DIR . 'includes/class-visibility.php';
		}

		$visibility = class_exists( 'Splet99\\Woo\\Visibility', false ) && method_exists( 'Splet99\\Woo\\Visibility', 'init' );
	} catch ( \Throwable $e ) {
		$visibility = false;
	}

	\Splet99\Woo\Plugin::init();

	if ( $visibility ) {
		\Splet99\Woo\Visibility::init();
	} else {
		if ( ! get_transient( 'splet99_woo_visibility_logged' ) ) {
			set_transient( 'splet99_woo_visibility_logged', 1, DAY_IN_SECONDS );
			error_log( 'Splet99 Woo ' . SPLET99_WOO_VERSION . ': includes/class-visibility.php is missing or damaged, hiding is off' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions
		}

		add_action(
			'admin_notices',
			function () {
				if ( \Splet99\Woo\Plugin::is_owner() ) {
					echo '<div class="notice notice-warning"><p><strong>Splet99 Woo:</strong> skrivanje ne deluje, ker datoteka <code>includes/class-visibility.php</code> manjka ali je poškodovana (verjetno jo je odstranil varnostni skener). Vse ostalo deluje.</p></div>';
				}
			}
		);
	}

	\Splet99\Woo\Branding::init();
	\Splet99\Woo\Updater::init( SPLET99_WOO_FILE, SPLET99_WOO_VERSION );
	\Splet99\Woo\I18n::init();
	\Splet99\Woo\Lowest_Price::init();
	\Splet99\Woo\Odstop::init();
	\Splet99\Woo\Free_Shipping::init();
	\Splet99\Woo\Columns::init();
	\Splet99\Woo\Images::init();
};

$splet99_woo_broken = function ( $reason ) {
	// One log line per hour at most, not one per request.
	if ( ! get_transient( 'splet99_woo_broken_logged' ) ) {
		set_transient( 'splet99_woo_broken_logged', 1, HOUR_IN_SECONDS );
		error_log( 'Splet99 Woo ' . SPLET99_WOO_VERSION . ': installation is damaged, plugin not loaded: ' . $reason ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions
	}

	add_action(
		'admin_notices',
		function () {
			if ( current_user_can( 'manage_options' ) ) {
				echo '<div class="notice notice-error"><p><strong>Splet99 Woo:</strong> namestitev je poškodovana, zato se vtičnik ni naložil. Ponovno ga namesti iz zipa.</p></div>';
			}
		}
	);
};

try {
	$splet99_woo_boot();
} catch ( \Throwable $e ) {
	$splet99_woo_broken( $e->getMessage() . ' (' . basename( $e->getFile() ) . ':' . $e->getLine() . ')' );
}

unset( $splet99_woo_boot, $splet99_woo_broken );

add_action( 'before_woocommerce_init', function () {
	if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
	}
} );
