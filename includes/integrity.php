<?php
namespace Splet99\Woo;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Compares the installed files with manifest.json (sha256 of every file, written at release). Depends on nothing
// else in the plugin, so it also works when the rest can't load. The main file loads it only once. Audit: \Splet99\Woo\integrity_report().

const INTEGRITY_CACHE = 'splet99_woo_integrity';

function integrity_report() {
	$dir     = dirname( __DIR__ ) . '/';
	$version = defined( 'SPLET99_WOO_VERSION' ) ? SPLET99_WOO_VERSION : '';
	$report  = array(
		'plugin'           => 'splet99-woo',
		'version'          => $version,
		'manifest_version' => '',
		'ok'               => false,
		'mismatched'       => array(),
		'missing'          => array(),
		'extra'            => array(),
		'error'            => '',
	);

	$json     = is_readable( $dir . 'manifest.json' ) ? file_get_contents( $dir . 'manifest.json' ) : false; // phpcs:ignore WordPress.WP.AlternativeFunctions
	$manifest = $json ? json_decode( $json, true ) : null;

	if ( ! is_array( $manifest ) || empty( $manifest['files'] ) || ! is_array( $manifest['files'] ) ) {
		$report['error'] = 'manifest.json missing or unreadable';
		return $report;
	}

	$report['manifest_version'] = isset( $manifest['version'] ) ? (string) $manifest['version'] : '';

	foreach ( $manifest['files'] as $rel => $hash ) {
		if ( ! is_file( $dir . $rel ) ) {
			$report['missing'][] = $rel;
		} elseif ( ! hash_equals( (string) $hash, (string) hash_file( 'sha256', $dir . $rel ) ) ) {
			$report['mismatched'][] = $rel;
		}
	}

	// Leftovers from another version. Dotfiles and the host's error_log aren't plugin files.
	$files = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $dir, \FilesystemIterator::SKIP_DOTS ) );
	$extra_code = false;

	foreach ( $files as $file ) {
		$rel = str_replace( '\\', '/', substr( $file->getPathname(), strlen( $dir ) ) );

		if ( 'manifest.json' === $rel || isset( $manifest['files'][ $rel ] ) || '.' === substr( basename( $rel ), 0, 1 ) || 'error_log' === basename( $rel ) ) {
			continue;
		}

		$report['extra'][] = $rel;
		$extra_code        = $extra_code || in_array( strtolower( pathinfo( $rel, PATHINFO_EXTENSION ) ), array( 'php', 'js', 'css' ), true );
	}

	sort( $report['extra'] );

	$report['ok'] = $version === $report['manifest_version'] && ! $report['mismatched'] && ! $report['missing'] && ! $extra_code;

	return $report;
}

// At most once a day, only in wp-admin, only for administrators.
function integrity_cached() {
	$report = get_transient( INTEGRITY_CACHE );
	$version = defined( 'SPLET99_WOO_VERSION' ) ? SPLET99_WOO_VERSION : '';

	if ( ! is_array( $report ) || ! isset( $report['version'] ) || $version !== $report['version'] ) {
		$report = integrity_report();
		set_transient( INTEGRITY_CACHE, $report, DAY_IN_SECONDS );
	}

	return $report;
}

function integrity_notice() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$report = integrity_cached();

	if ( $report['ok'] ) {
		return;
	}

	$problem = $report['error'] ? $report['error'] : implode( ', ', array_slice( array_merge( $report['mismatched'], $report['missing'], $report['extra'] ), 0, 5 ) );

	if ( ! $report['error'] && $report['version'] !== $report['manifest_version'] ) {
		$problem = 'različica ' . $report['version'] . ', datoteke iz ' . $report['manifest_version'] . ( $problem ? '; ' . $problem : '' );
	}

	echo '<div class="notice notice-error"><p><strong>Splet99 Woo:</strong> datoteke vtičnika se ne ujemajo z izdajo (' . esc_html( $problem ) . '). Ponovno ga namesti iz zipa.</p></div>';
}

add_action( 'admin_notices', __NAMESPACE__ . '\\integrity_notice' );

add_action(
	'upgrader_process_complete',
	function () {
		delete_transient( INTEGRITY_CACHE );
	}
);
