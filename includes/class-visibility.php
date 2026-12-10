<?php
namespace Splet99\Woo;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// What non-owners don't see in wp-admin. Kept apart from the rest of the plugin, so that if a malware
// scanner strips this file, only hiding stops: the plugin, its settings and its updates keep working.
final class Visibility {

	const DASHBOARD_KEEP = array( 'woocommerce_dashboard_status' );

	// Admin bar items whose ID or title contains any of these words are hidden.
	const ADMIN_BAR_HIDE = array( 'novamira' );

	// Plugins and top-level menu items matching these words are hidden until that tab is saved for the first time, unless Ghost Mode is on.
	const DEFAULT_HIDDEN = array( 'novamira' );

	// Submenu items in a hidden menu are stored as "parent|child".
	const MENU_SEPARATOR = '|';

	// tag, method, priority, accepted args
	const HOOKS = array(
		array( 'init', 'hide_php_errors', 1, 1 ),
		array( 'in_admin_header', 'hide_admin_notices', PHP_INT_MAX, 1 ),
		array( 'admin_head', 'hide_admin_notices_css', 10, 1 ),
		array( 'admin_init', 'hide_welcome_panel', 10, 1 ),
		array( 'do_meta_boxes', 'hide_dashboard_widgets', PHP_INT_MAX, 1 ),
		array( 'admin_bar_menu', 'hide_admin_bar_items', PHP_INT_MAX, 1 ),
		array( 'all_plugins', 'hide_plugins', 10, 1 ),
		array( 'pre_update_site_option_auto_update_plugins', 'keep_hidden_auto_updates', 10, 2 ),
		array( 'admin_menu', 'hide_menu_items', PHP_INT_MAX, 1 ),
	);

	// Hooked only if the method is really there: a callback to a missing method is a fatal error on PHP 8.
	public static function init() {
		foreach ( self::HOOKS as $hook ) {
			if ( method_exists( __CLASS__, $hook[1] ) ) {
				add_filter( $hook[0], array( __CLASS__, $hook[1] ), $hook[2], $hook[3] );
			}
		}

		if ( method_exists( __CLASS__, 'protect_own_row' ) ) {
			add_filter( 'plugin_action_links_' . Plugin::own_basename(), array( __CLASS__, 'protect_own_row' ), 20 );
		}
	}

	// Settings tabs use these; all of them must be present.
	public static function ready() {
		foreach ( array( 'hidden_plugins', 'matches_default', 'ghost_mode_on', 'sees_everything' ) as $method ) {
			if ( ! method_exists( __CLASS__, $method ) ) {
				return false;
			}
		}

		return true;
	}

	// The plugin stays visible on the Plugins page, but only the owner gets its Deactivate and Delete links.
	public static function protect_own_row( $links ) {
		if ( ! Plugin::is_owner() ) {
			unset( $links['deactivate'], $links['delete'] );
		}

		return $links;
	}

	// Novamira Pro's Ghost Mode hides Novamira from other administrators itself, so nothing is hidden by default then.
	public static function ghost_mode_on() {
		if ( ! function_exists( 'Novamira\\GhostMode\\read_policy' ) || ! function_exists( 'Novamira\\GhostMode\\is_active' ) ) {
			return false;
		}

		try {
			return (bool) \Novamira\GhostMode\is_active( \Novamira\GhostMode\read_policy() );
		} catch ( \Throwable $e ) {
			return false;
		}
	}

	public static function default_hidden() {
		return self::ghost_mode_on() ? array() : self::DEFAULT_HIDDEN;
	}

	public static function matches_default( $text ) {
		foreach ( self::default_hidden() as $needle ) {
			if ( false !== stripos( (string) $text, $needle ) ) {
				return true;
			}
		}

		return false;
	}

	// Owner plus users picked on the "Hide notifications" tab.
	public static function sees_everything() {
		if ( Plugin::is_owner() ) {
			return true;
		}

		$user_id  = get_current_user_id();
		$settings = Plugin::settings();

		return $user_id && in_array( $user_id, array_map( 'intval', (array) $settings['exempt_users'] ), true );
	}

	public static function hide_php_errors() {
		if ( ! self::sees_everything() ) {
			@ini_set( 'display_errors', '0' ); // phpcs:ignore
		}
	}

	public static function hide_admin_notices() {
		if ( self::sees_everything() ) {
			return;
		}

		remove_all_actions( 'admin_notices' );
		remove_all_actions( 'all_admin_notices' );
		remove_all_actions( 'network_admin_notices' );
		remove_all_actions( 'user_admin_notices' );
	}

	// Catches notices that plugins print directly instead of through the notice hooks.
	public static function hide_admin_notices_css() {
		if ( self::sees_everything() ) {
			return;
		}

		echo '<style>#wpbody-content .notice:not(.inline),#wpbody-content .update-nag,#wpbody-content div.updated,#wpbody-content div.error{display:none!important}</style>';
	}

	public static function hide_welcome_panel() {
		if ( ! self::sees_everything() ) {
			remove_all_actions( 'welcome_panel' );
		}
	}

	// do_meta_boxes runs after wp_dashboard_setup, so widgets added late by plugins are caught too.
	public static function hide_dashboard_widgets( $screen_id ) {
		global $wp_meta_boxes;

		if ( 'dashboard' !== $screen_id || self::sees_everything() || empty( $wp_meta_boxes['dashboard'] ) ) {
			return;
		}

		foreach ( $wp_meta_boxes['dashboard'] as $context => $priorities ) {
			foreach ( (array) $priorities as $priority => $boxes ) {
				foreach ( array_keys( (array) $boxes ) as $id ) {
					if ( ! in_array( $id, self::DASHBOARD_KEEP, true ) ) {
						$wp_meta_boxes['dashboard'][ $context ][ $priority ][ $id ] = false;
					}
				}
			}
		}
	}

	public static function hide_admin_bar_items( $wp_admin_bar ) {
		if ( self::sees_everything() ) {
			return;
		}

		foreach ( (array) $wp_admin_bar->get_nodes() as $node ) {
			$haystack = $node->id . ' ' . wp_strip_all_tags( (string) $node->title );

			foreach ( self::ADMIN_BAR_HIDE as $needle ) {
				if ( false !== stripos( $haystack, $needle ) ) {
					$wp_admin_bar->remove_node( $node->id );
					break;
				}
			}
		}
	}

	// This plugin itself is never hidden: a plugin that hides itself is what malware scanners look for.
	public static function hidden_plugins() {
		$settings = Plugin::settings();
		$hidden   = (array) $settings['hidden_plugins'];

		if ( ! Plugin::is_saved( 'hidden_plugins' ) ) {
			if ( ! function_exists( 'get_plugins' ) ) {
				require_once ABSPATH . 'wp-admin/includes/plugin.php';
			}

			foreach ( get_plugins() as $file => $data ) {
				if ( self::matches_default( $file . ' ' . $data['Name'] ) ) {
					$hidden[] = $file;
				}
			}
		}

		return array_values( array_diff( array_unique( $hidden ), array( Plugin::own_basename() ) ) );
	}

	public static function hide_plugins( $plugins ) {
		if ( Plugin::is_owner() ) {
			return $plugins;
		}

		foreach ( self::hidden_plugins() as $basename ) {
			unset( $plugins[ $basename ] );
		}

		return $plugins;
	}

	// Core intersects auto_update_plugins with the all_plugins list when anyone toggles auto-updates,
	// which would silently switch off auto-updates for every plugin hidden above.
	public static function keep_hidden_auto_updates( $value, $old_value ) {
		if ( Plugin::is_owner() ) {
			return $value;
		}

		$kept = array_intersect( (array) $old_value, self::hidden_plugins() );

		return array_values( array_unique( array_merge( (array) $value, $kept ) ) );
	}

	// Customize links carry the current URL in "return=", so compare without it.
	public static function normalize_menu_slug( $slug ) {
		return remove_query_arg( 'return', html_entity_decode( (string) $slug ) );
	}

	public static function hide_menu_items() {
		global $menu, $submenu;

		if ( Plugin::is_owner() ) {
			return;
		}

		if ( ! Plugin::is_saved( 'hidden_menu' ) ) {
			foreach ( (array) $menu as $item ) {
				if ( ! empty( $item[2] ) && self::matches_default( $item[2] . ' ' . wp_strip_all_tags( (string) $item[0] ) ) ) {
					remove_menu_page( $item[2] );
				}
			}
		}

		$settings = Plugin::settings();

		foreach ( (array) $settings['hidden_menu'] as $item ) {
			if ( false === strpos( $item, self::MENU_SEPARATOR ) ) {
				remove_menu_page( $item );
				continue;
			}

			list( $parent, $child ) = explode( self::MENU_SEPARATOR, $item, 2 );

			if ( empty( $submenu[ $parent ] ) ) {
				continue;
			}

			$target = self::normalize_menu_slug( $child );

			foreach ( $submenu[ $parent ] as $index => $sub ) {
				if ( isset( $sub[2] ) && self::normalize_menu_slug( $sub[2] ) === $target ) {
					unset( $submenu[ $parent ][ $index ] );
				}
			}
		}
	}
}
