<?php
/** One release on GitHub updates every site. */
defined( 'ABSPATH' ) || exit;

class MKTGC_Updates {

	public static function init() {
		// Set once the repository exists. A site can override it in wp-config.php.
		if ( ! defined( 'MKTGC_UPDATE_REPO' ) ) {
			define( 'MKTGC_UPDATE_REPO', 'https://github.com/AirZona/mktg-consent/' );
		}
		add_filter( 'auto_update_plugin', array( __CLASS__, 'auto' ), 20, 2 );
		if ( ! MKTGC_UPDATE_REPO ) {
			return;
		}
		require_once MKTGC_DIR . 'lib/plugin-update-checker/plugin-update-checker.php';
		$c = \YahnisElsts\PluginUpdateChecker\v6\PucFactory::buildUpdateChecker( MKTGC_UPDATE_REPO, MKTGC_FILE, 'mktg-consent' );
		if ( defined( 'MKTGC_UPDATE_TOKEN' ) && MKTGC_UPDATE_TOKEN ) {
			$c->setAuthentication( MKTGC_UPDATE_TOKEN );
		}
		// Remember when this site first saw each version, for the 48-hour hold below.
		$c->addFilter( 'request_info_result', function ( $info ) {
			if ( is_object( $info ) && ! empty( $info->version ) ) {
				$seen = (array) get_option( 'mktgc_seen_versions', array() );
				if ( ! isset( $seen[ $info->version ] ) ) {
					$seen[ $info->version ] = time();
					update_option( 'mktgc_seen_versions', array_slice( $seen, -10, null, true ), false );
				}
			}
			return $info;
		} );
	}

	/** Early sites install at once; the rest wait 48 hours, so a bad release can be pulled before it spreads. */
	public static function auto( $update, $item ) {
		if ( empty( $item->plugin ) || plugin_basename( MKTGC_FILE ) !== $item->plugin ) {
			return $update;
		}
		if ( 'early' === mktgc_get( 'update_ring' ) ) {
			return true;
		}
		$seen = (array) get_option( 'mktgc_seen_versions', array() );
		$v    = isset( $item->new_version ) ? $item->new_version : '';
		return isset( $seen[ $v ] ) && time() - $seen[ $v ] >= 2 * DAY_IN_SECONDS;
	}
}
