<?php
/** Consent records, cookie-free totals, REST endpoints, CSV export. */
defined( 'ABSPATH' ) || exit;

class MKTGC_Log {

	const DB = '1';

	public static function t( $n ) {
		global $wpdb;
		return $wpdb->prefix . 'mktgc_' . $n;
	}

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'mktgc_daily', array( __CLASS__, 'prune' ) );
		add_action( 'admin_post_mktgc_export', array( __CLASS__, 'export' ) );
		add_action( 'admin_init', function () {
			if ( get_option( 'mktgc_db' ) !== self::DB ) {
				self::install();
			}
		} );
	}

	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$c = $wpdb->get_charset_collate();
		dbDelta( 'CREATE TABLE ' . self::t( 'consents' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			created datetime NOT NULL,
			consent_id varchar(64) NOT NULL,
			action varchar(12) NOT NULL,
			changed tinyint(1) NOT NULL DEFAULT 0,
			categories varchar(64) NOT NULL DEFAULT '',
			model varchar(10) NOT NULL DEFAULT '',
			gpc tinyint(1) NOT NULL DEFAULT 0,
			revision int(11) NOT NULL DEFAULT 1,
			banner varchar(16) NOT NULL DEFAULT '',
			lang varchar(8) NOT NULL DEFAULT '',
			ip_hash varchar(32) NOT NULL DEFAULT '',
			ua varchar(190) NOT NULL DEFAULT '',
			PRIMARY KEY  (id),
			KEY created (created),
			KEY consent_id (consent_id),
			KEY ip_hash (ip_hash, created)
		) $c;" );
		dbDelta( 'CREATE TABLE ' . self::t( 'counts' ) . " (
			day date NOT NULL,
			metric varchar(8) NOT NULL,
			path varchar(150) NOT NULL,
			n int(10) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (day, metric, path)
		) $c;" );
		update_option( 'mktgc_db', self::DB );
	}

	public static function routes() {
		register_rest_route( 'mktgc/v1', '/consent', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'save_consent' ), 'permission_callback' => '__return_true' ) );
		register_rest_route( 'mktgc/v1', '/count', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'save_count' ), 'permission_callback' => '__return_true' ) );
	}

	/** One-way: the address can't be read back, but a person who gives us their address can be matched. */
	public static function ip_hash() {
		$ip = isset( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ? $_SERVER['HTTP_CF_CONNECTING_IP'] : ( isset( $_SERVER['REMOTE_ADDR'] ) ? $_SERVER['REMOTE_ADDR'] : '' ); // phpcs:ignore
		return substr( hash_hmac( 'sha256', (string) $ip, wp_salt( 'auth' ) ), 0, 32 );
	}

	private static function same_site( $req ) {
		$o = $req->get_header( 'origin' );
		return ! $o || preg_replace( '/^www\./', '', (string) wp_parse_url( $o, PHP_URL_HOST ) ) === preg_replace( '/^www\./', '', (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
	}

	public static function save_consent( WP_REST_Request $req ) {
		global $wpdb;
		$p  = (array) $req->get_json_params();
		$id = isset( $p['id'] ) && is_string( $p['id'] ) ? $p['id'] : '';
		if ( ! self::same_site( $req ) || ! preg_match( '/^[a-f0-9\-]{16,64}$/i', $id ) || ! in_array( isset( $p['action'] ) ? $p['action'] : '', array( 'accept', 'decline', 'custom', 'gpc' ), true ) ) {
			return new WP_REST_Response( null, 400 );
		}
		$ip = self::ip_hash();
		// phpcs:ignore
		if ( (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . self::t( 'consents' ) . ' WHERE ip_hash = %s AND created > %s', $ip, gmdate( 'Y-m-d H:i:s', time() - 600 ) ) ) >= 40 ) {
			return new WP_REST_Response( null, 429 );
		}
		$cats = array_values( array_intersect( array( 'necessary', 'functional', 'analytics', 'marketing' ), isset( $p['cats'] ) ? (array) $p['cats'] : array() ) );
		$ok   = $wpdb->insert( self::t( 'consents' ), array(
			'created' => gmdate( 'Y-m-d H:i:s' ), 'consent_id' => $id, 'action' => $p['action'], 'changed' => empty( $p['changed'] ) ? 0 : 1, 'categories' => implode( ' ', $cats ),
			'model' => isset( $p['model'] ) && 'standard' === $p['model'] ? 'standard' : 'strict', 'gpc' => empty( $p['gpc'] ) ? 0 : 1, 'revision' => isset( $p['rev'] ) ? absint( $p['rev'] ) : 0,
			'banner' => isset( $p['v'] ) && is_string( $p['v'] ) ? substr( preg_replace( '/[^a-f0-9]/', '', $p['v'] ), 0, 16 ) : '', 'lang' => isset( $p['lang'] ) && is_string( $p['lang'] ) ? substr( sanitize_key( $p['lang'] ), 0, 8 ) : '',
			'ip_hash' => $ip, 'ua' => substr( sanitize_text_field( (string) $req->get_header( 'user-agent' ) ), 0, 190 ),
		) );
		return new WP_REST_Response( null, $ok ? 204 : 500 );
	}

	public static function save_count( WP_REST_Request $req ) {
		global $wpdb;
		$p = (array) $req->get_json_params();
		$m = isset( $p['m'] ) ? $p['m'] : '';
		if ( ! self::same_site( $req ) || ! in_array( $m, array( 'view', 'call', 'form' ), true ) || ! mktgc_get( 'anon_counts' ) ) {
			return new WP_REST_Response( null, 400 );
		}
		$path = isset( $p['p'] ) && is_string( $p['p'] ) ? substr( preg_replace( '/[^A-Za-z0-9\/_.~%\-]/', '', strtok( $p['p'], '?#' ) ), 0, 150 ) : '/';
		$path = '' === $path ? '/' : $path;
		$day  = gmdate( 'Y-m-d' );
		$t    = self::t( 'counts' );
		// phpcs:disable
		if ( ! $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM $t WHERE day=%s AND metric=%s AND path=%s", $day, $m, $path ) )
			&& (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $t WHERE day=%s", $day ) ) >= 500 ) {
			$path = '(other)'; // Keeps junk requests from filling the table.
		}
		$wpdb->query( $wpdb->prepare( "INSERT INTO $t (day, metric, path, n) VALUES (%s, %s, %s, 1) ON DUPLICATE KEY UPDATE n = n + 1", $day, $m, $path ) );
		// phpcs:enable
		return new WP_REST_Response( null, 204 );
	}

	/** Short id for exactly what the visitor was shown; the wording itself is kept so it can be produced later. */
	public static function banner_version( $cfg ) {
		$snap = array_intersect_key( $cfg, array_flip( array( 'rev', 'model', 'gmode', 'noads', 'zones', 'gpc', 'layout', 'emphasis', 'theme', 'table', 'text' ) ) );
		$id   = substr( md5( wp_json_encode( $snap ) ), 0, 12 );
		$all  = get_option( 'mktgc_versions', array() );
		if ( 'live' === mktgc_get( 'status' ) && ! isset( $all[ $id ] ) ) {
			$all[ $id ] = array( 'first_shown' => gmdate( 'c' ), 'plugin' => MKTGC_VERSION, 'shown' => $snap );
			update_option( 'mktgc_versions', $all, false );
		}
		return $id;
	}

	public static function prune() {
		global $wpdb;
		$cut = gmdate( 'Y-m-d H:i:s', strtotime( '-' . (int) mktgc_get( 'keep_months' ) . ' months' ) );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . self::t( 'consents' ) . ' WHERE created < %s', $cut ) ); // phpcs:ignore
	}

	public static function stats( $days = 30 ) {
		global $wpdb;
		$since = gmdate( 'Y-m-d', time() - $days * DAY_IN_SECONDS );
		// phpcs:disable
		return array(
			'actions' => $wpdb->get_results( $wpdb->prepare( 'SELECT action, COUNT(*) n FROM ' . self::t( 'consents' ) . ' WHERE created >= %s AND changed = 0 GROUP BY action', $since ), OBJECT_K ),
			'counts'  => $wpdb->get_results( $wpdb->prepare( 'SELECT metric, SUM(n) n FROM ' . self::t( 'counts' ) . ' WHERE day >= %s GROUP BY metric', $since ), OBJECT_K ),
			'pages'   => $wpdb->get_results( $wpdb->prepare( 'SELECT path, SUM(n) n FROM ' . self::t( 'counts' ) . " WHERE day >= %s AND metric = 'view' GROUP BY path ORDER BY n DESC LIMIT 10", $since ) ),
			'recent'  => $wpdb->get_results( 'SELECT * FROM ' . self::t( 'consents' ) . ' ORDER BY id DESC LIMIT 25' ),
		);
		// phpcs:enable
	}

	public static function export() {
		global $wpdb;
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Not allowed', 403 );
		}
		check_admin_referer( 'mktgc_export' );
		nocache_headers();
		$what = isset( $_GET['what'] ) ? sanitize_key( $_GET['what'] ) : 'consents';
		$host = sanitize_file_name( wp_parse_url( home_url(), PHP_URL_HOST ) );
		if ( 'settings' === $what ) {
			header( 'Content-Type: application/json' );
			header( "Content-Disposition: attachment; filename=$host-consent-settings.json" );
			echo wp_json_encode( array( 'site' => home_url(), 'plugin' => MKTGC_VERSION, 'settings' => mktgc_all(), 'banner_versions' => get_option( 'mktgc_versions', array() ) ), JSON_PRETTY_PRINT );
			exit;
		}
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( "Content-Disposition: attachment; filename=$host-consents-" . gmdate( 'Y-m-d' ) . '.csv' );
		$f    = fopen( 'php://output', 'w' );
		$cols = array( 'id', 'created', 'consent_id', 'action', 'changed', 'categories', 'model', 'gpc', 'revision', 'banner', 'lang', 'ip_hash', 'ua' );
		fputcsv( $f, $cols, ',', '"', '\\' );
		$last = 0;
		do {
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'consents' ) . ' WHERE id > %d ORDER BY id LIMIT 2000', $last ), ARRAY_A ); // phpcs:ignore
			foreach ( $rows as $r ) {
				$last = $r['id'];
				$line = array();
				foreach ( $cols as $c ) {
					$line[] = preg_match( '/^[=+\-@\t\r]/', (string) $r[ $c ] ) ? "'" . $r[ $c ] : $r[ $c ]; // No spreadsheet formulas.
				}
				fputcsv( $f, $line, ',', '"', '\\' );
			}
		} while ( count( $rows ) === 2000 );
		exit;
	}
}
