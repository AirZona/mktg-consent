<?php
/**
 * Plugin Name:       MKTG Consent
 * Description:       Cookie consent banner, tracker blocking, consent records, and privacy / cookie policy generator. Self-hosted, no subscription.
 * Version:           1.2.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Marketing For The Future
 * Author URI:        https://www.mktg4thefuture.com/
 * License:           GPL-2.0-or-later
 * Text Domain:       mktg-consent
 */

defined( 'ABSPATH' ) || exit;

define( 'MKTGC_VERSION', '1.2.0' );
define( 'MKTGC_FILE', __FILE__ );
define( 'MKTGC_DIR', plugin_dir_path( __FILE__ ) );
define( 'MKTGC_URL', plugin_dir_url( __FILE__ ) );

foreach ( array( 'vendors', 'settings', 'blocker', 'frontend', 'log', 'policy', 'scanner', 'admin', 'updates' ) as $mktgc_part ) {
	require_once MKTGC_DIR . "includes/{$mktgc_part}.php";
}

register_activation_hook( __FILE__, function () {
	MKTGC_Log::install();
	if ( ! wp_next_scheduled( 'mktgc_monthly' ) ) {
		wp_schedule_event( time() + DAY_IN_SECONDS, 'mktgc_monthly', 'mktgc_monthly' );
	}
	if ( ! wp_next_scheduled( 'mktgc_daily' ) ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'mktgc_daily' );
	}
} );

// Settings and consent records stay in the database: they are the proof of consent.
register_deactivation_hook( __FILE__, function () {
	wp_clear_scheduled_hook( 'mktgc_monthly' );
	wp_clear_scheduled_hook( 'mktgc_daily' );
	mktgc_purge_caches();
} );

add_filter( 'cron_schedules', function ( $s ) {
	$s['mktgc_monthly'] = array( 'interval' => 30 * DAY_IN_SECONDS, 'display' => 'Every 30 days' );
	return $s;
} );

MKTGC_Blocker::init();
MKTGC_Frontend::init();
MKTGC_Log::init();
MKTGC_Policy::init();
MKTGC_Scanner::init();
MKTGC_Admin::init();
MKTGC_Updates::init();
