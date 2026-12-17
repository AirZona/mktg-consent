<?php
/** Consent records, cookie-free totals, REST endpoints, CSV export. */
defined( 'ABSPATH' ) || exit;

class MKTGC_Log {

	const DB = '3';

	public static function t( $n ) {
		global $wpdb;
		return $wpdb->prefix . 'mktgc_' . $n;
	}

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'mktgc_daily', array( __CLASS__, 'prune' ) );
		add_action( 'mktgc_daily', array( __CLASS__, 'maybe_report' ) );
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
		dbDelta( 'CREATE TABLE ' . self::t( 'traffic' ) . " (
			day date NOT NULL,
			metric varchar(8) NOT NULL,
			source varchar(60) NOT NULL DEFAULT '',
			medium varchar(30) NOT NULL DEFAULT '',
			campaign varchar(60) NOT NULL DEFAULT '',
			ga tinyint(1) NOT NULL DEFAULT 0,
			n int(10) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (day, metric, source, medium, campaign, ga)
		) $c;" );
		// Visits by place and by hour, each counted on its own so no row describes one person.
		dbDelta( 'CREATE TABLE ' . self::t( 'dims' ) . " (
			day date NOT NULL,
			kind varchar(8) NOT NULL,
			a varchar(60) NOT NULL DEFAULT '',
			b varchar(60) NOT NULL DEFAULT '',
			c varchar(60) NOT NULL DEFAULT '',
			n int(10) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (day, kind, a, b, c)
		) $c;" );
		update_option( 'mktgc_db', self::DB );
	}

	public static function routes() {
		register_rest_route( 'mktgc/v1', '/consent', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'save_consent' ), 'permission_callback' => '__return_true' ) );
		register_rest_route( 'mktgc/v1', '/count', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'save_count' ), 'permission_callback' => '__return_true' ) );
		register_rest_route( 'mktgc/v1', '/feed', array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'feed' ), 'permission_callback' => '__return_true' ) );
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
			'model' => isset( $p['model'] ) && in_array( $p['model'], array( 'standard', 'measure' ), true ) ? $p['model'] : 'strict', 'gpc' => empty( $p['gpc'] ) ? 0 : 1, 'revision' => isset( $p['rev'] ) ? absint( $p['rev'] ) : 0,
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
		if ( preg_match( self::BOTS, (string) $req->get_header( 'user-agent' ) ) ) {
			return new WP_REST_Response( null, 204 );
		}
		$ga   = empty( $p['a'] ) ? 0 : 1;
		$day  = gmdate( 'Y-m-d' );
		// phpcs:disable
		if ( ! $ga ) { // Pages seen by visitors Analytics can't see.
			$path = isset( $p['p'] ) && is_string( $p['p'] ) ? substr( preg_replace( '/[^A-Za-z0-9\/_.~%\-]/', '', strtok( $p['p'], '?#' ) ), 0, 150 ) : '/';
			$path = '' === $path ? '/' : $path;
			$t    = self::t( 'counts' );
			if ( ! $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM $t WHERE day=%s AND metric=%s AND path=%s", $day, $m, $path ) )
				&& (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $t WHERE day=%s", $day ) ) >= 500 ) {
				$path = '(other)'; // Keeps junk requests from filling the table.
			}
			$wpdb->query( $wpdb->prepare( "INSERT INTO $t (day, metric, path, n) VALUES (%s, %s, %s, 1) ON DUPLICATE KEY UPDATE n = n + 1", $day, $m, $path ) );
		}
		$rows = array( array( $m, '', '', '' ) );
		if ( 'view' === $m && isset( $p['src'] ) && is_array( $p['src'] ) ) {
			$rows[] = array_merge( array( 'visit' ), self::classify( $p['src'] ) );
		}
		$t   = self::t( 'traffic' );
		$day = wp_date( 'Y-m-d' ); // Reports follow the site's own calendar.
		if ( 'view' === $m && isset( $p['src'] ) && is_array( $p['src'] ) ) {
			$d    = self::t( 'dims' );
			$loc  = self::location();
			$dims = array( array( 'loc', $loc[0], $loc[1], $loc[2] ), array( 'hour', wp_date( 'H' ), '', '' ) );
			foreach ( $dims as $r ) {
				if ( 'loc' === $r[0] && ! $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM $d WHERE day=%s AND kind='loc' AND a=%s AND b=%s AND c=%s", $day, $r[1], $r[2], $r[3] ) )
					&& (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $d WHERE day=%s", $day ) ) >= 1000 ) {
					$r = array( 'loc', $r[1], $r[2], '(other)' );
				}
				$wpdb->query( $wpdb->prepare( "INSERT INTO $d (day, kind, a, b, c, n) VALUES (%s, %s, %s, %s, %s, 1) ON DUPLICATE KEY UPDATE n = n + 1", $day, $r[0], $r[1], $r[2], $r[3] ) );
			}
		}
		foreach ( $rows as $r ) {
			if ( 'visit' === $r[0] && ! $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM $t WHERE day=%s AND metric='visit' AND source=%s AND medium=%s AND campaign=%s", $day, $r[1], $r[2], $r[3] ) )
				&& (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $t WHERE day=%s", $day ) ) >= 1000 ) {
				$r = array( 'visit', '(other)', $r[2], '' );
			}
			$wpdb->query( $wpdb->prepare( "INSERT INTO $t (day, metric, source, medium, campaign, ga, n) VALUES (%s, %s, %s, %s, %s, %d, 1) ON DUPLICATE KEY UPDATE n = n + 1", $day, $r[0], $r[1], $r[2], $r[3], $ga ) );
		}
		// phpcs:enable
		return new WP_REST_Response( null, 204 );
	}

	/** Country, state and city from Cloudflare's location headers. The IP address itself is never stored. */
	public static function location() {
		$get = function ( $k ) { return isset( $_SERVER[ $k ] ) ? substr( sanitize_text_field( wp_unslash( $_SERVER[ $k ] ) ), 0, 60 ) : ''; }; // phpcs:ignore
		$cc  = strtoupper( $get( 'HTTP_CF_IPCOUNTRY' ) );
		$cc  = preg_match( '/^[A-Z]{2}$/', $cc ) && ! in_array( $cc, array( 'XX', 'T1' ), true ) ? $cc : '';
		return array( '' !== $cc ? $cc : '(unknown)', '' !== $get( 'HTTP_CF_REGION' ) ? $get( 'HTTP_CF_REGION' ) : '(unknown)', '' !== $get( 'HTTP_CF_IPCITY' ) ? $get( 'HTTP_CF_IPCITY' ) : '(unknown)' );
	}

	public static function feed_key( $new = false ) {
		$k = get_option( 'mktgc_feed_key' );
		if ( $new ) {
			$k = wp_generate_password( 32, false );
			update_option( 'mktgc_feed_key', $k, false );
		}
		return $k ? $k : '';
	}

	public static function feed_url() {
		$k = self::feed_key();
		return $k ? add_query_arg( array( 'key' => $k, 'days' => 400 ), rest_url( 'mktgc/v1/feed' ) ) : '';
	}

	/** Daily totals as CSV for Looker Studio (through Google Sheets IMPORTDATA). Totals only: nothing about any one visitor. */
	public static function feed( WP_REST_Request $req ) {
		global $wpdb;
		$k = self::feed_key();
		if ( ! $k || ! hash_equals( $k, (string) $req->get_param( 'key' ) ) ) {
			return new WP_REST_Response( null, 403 );
		}
		$since = wp_date( 'Y-m-d', time() - max( 1, min( 800, (int) $req->get_param( 'days' ) ? (int) $req->get_param( 'days' ) : 400 ) ) * DAY_IN_SECONDS );
		// phpcs:disable
		$tr = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'traffic' ) . ' WHERE day >= %s ORDER BY day', $since ) );
		$dm = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'dims' ) . ' WHERE day >= %s ORDER BY day', $since ) );
		// phpcs:enable
		$f = fopen( 'php://temp', 'w+' );
		$put = function ( $line ) use ( $f ) {
			fputcsv( $f, array_map( function ( $v ) { return preg_match( '/^[=+\-@\t\r]/', (string) $v ) ? "'" . $v : $v; }, $line ), ',', '"', '\\' );
		};
		$put( array( 'date', 'breakdown', 'metric', 'channel', 'source', 'medium', 'campaign', 'country', 'state', 'city', 'hour', 'analytics_on', 'count' ) );
		foreach ( $tr as $r ) {
			$v = 'visit' === $r->metric;
			$put( array( $r->day, $v ? 'source' : 'totals', $r->metric, $v ? self::channel( $r->source, $r->medium ) : '', $r->source, $r->medium, $r->campaign, '', '', '', '', $r->ga, $r->n ) );
		}
		foreach ( $dm as $r ) {
			$l = 'loc' === $r->kind;
			$put( array( $r->day, $l ? 'location' : 'hour', 'visit', '', '', '', '', $l ? $r->a : '', $l ? $r->b : '', $l ? $r->c : '', $l ? '' : $r->a, '', $r->n ) );
		}
		rewind( $f );
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Cache-Control: no-store' );
		header( 'X-Robots-Tag: noindex' );
		echo stream_get_contents( $f ); // phpcs:ignore
		exit;
	}

	const BOTS = '/bot|crawl|spider|slurp|preview|headless|lighthouse|pagespeed|gtmetrix|pingdom|uptime|monitor|curl|wget|python|scrapy|facebookexternalhit/i';

	/** Where a visit came from: campaign tags first, then ad click markers, then the referring site. Returns source, medium, campaign. */
	public static function classify( $src ) {
		$clean = function ( $v, $len ) { return is_string( $v ) ? substr( trim( preg_replace( '/[^a-z0-9 ._+\-]/', '', strtolower( $v ) ) ), 0, $len ) : ''; };
		$s = $clean( isset( $src['s'] ) ? $src['s'] : '', 60 );
		$m = $clean( isset( $src['md'] ) ? $src['md'] : '', 30 );
		$c = $clean( isset( $src['c'] ) ? $src['c'] : '', 60 );
		$k = isset( $src['k'] ) && is_string( $src['k'] ) ? $src['k'] : '';
		if ( '' !== $s ) {
			return array( $s, '' !== $m ? $m : '(none)', $c );
		}
		if ( 'g' === $k || 'b' === $k ) {
			return array( 'g' === $k ? 'google' : 'bing', 'cpc', $c );
		}
		$h = preg_replace( '/^(www|m|l|lm|mobile)\./', '', $clean( isset( $src['r'] ) ? $src['r'] : '', 100 ) );
		if ( '' === $h ) {
			return 'f' === $k ? array( 'facebook', 'social', '' ) : array( '(direct)', '(none)', '' );
		}
		$known = array(
			'ai'      => array( 'chatgpt.com' => 'chatgpt', 'chat.openai.com' => 'chatgpt', 'perplexity.ai' => 'perplexity', 'gemini.google.com' => 'gemini', 'copilot.microsoft.com' => 'copilot', 'claude.ai' => 'claude' ),
			'email'   => array( 'mail.google.com' => 'gmail', 'outlook.live.com' => 'outlook', 'outlook.office.com' => 'outlook', 'mail.yahoo.com' => 'yahoo mail' ),
			'organic' => array( 'google.' => 'google', 'bing.com' => 'bing', 'search.yahoo.' => 'yahoo', 'yahoo.com' => 'yahoo', 'duckduckgo.com' => 'duckduckgo', 'ecosia.org' => 'ecosia', 'search.brave.com' => 'brave', 'yandex.' => 'yandex', 'baidu.com' => 'baidu' ),
			'social'  => array( 'facebook.com' => 'facebook', 'fb.com' => 'facebook', 'instagram.com' => 'instagram', 't.co' => 'x', 'x.com' => 'x', 'twitter.com' => 'x', 'linkedin.com' => 'linkedin', 'lnkd.in' => 'linkedin', 'pinterest.' => 'pinterest', 'youtube.com' => 'youtube', 'tiktok.com' => 'tiktok', 'nextdoor.com' => 'nextdoor', 'reddit.com' => 'reddit', 'threads.net' => 'threads', 'yelp.com' => 'yelp' ),
		);
		foreach ( $known as $medium => $list ) {
			foreach ( $list as $needle => $name ) {
				if ( 0 === strpos( $h, $needle ) || false !== strpos( $h, '.' . $needle ) ) {
					return array( $name, $medium, '' );
				}
			}
		}
		return array( $h, 'referral', '' );
	}

	/** Channel names a client understands. */
	public static function channel( $source, $medium ) {
		$social = '/facebook|instagram|^x$|linkedin|pinterest|youtube|tiktok|nextdoor|reddit|threads|^fb$|^ig$|meta/';
		if ( preg_match( '/^(cpc|ppc|paid.?search|paid|sem|ads?)$/', $medium ) ) {
			return preg_match( $social, $source ) ? 'Paid social' : 'Paid search';
		}
		if ( preg_match( '/^(paid.?social|social.?paid|paidsocial)$/', $medium ) ) {
			return 'Paid social';
		}
		if ( preg_match( '/^(display|cpm|banner|video)$/', $medium ) ) {
			return 'Display ads';
		}
		$map = array( 'organic' => 'Organic search', 'social' => 'Social', 'social-network' => 'Social', 'social-media' => 'Social', 'sm' => 'Social', 'email' => 'Email', 'e-mail' => 'Email', 'newsletter' => 'Email',
			'referral' => 'Referral', 'ai' => 'AI assistants', 'sms' => 'Text message', 'text' => 'Text message', 'print' => 'Print and offline', 'qr' => 'Print and offline', 'offline' => 'Print and offline', 'local' => 'Google Business Profile', 'gbp' => 'Google Business Profile' );
		if ( isset( $map[ $medium ] ) ) {
			return $map[ $medium ];
		}
		if ( '(direct)' === $source ) {
			return 'Direct';
		}
		return 'Other';
	}

	/** Every visitor's totals for a period, from the cookie-free counts. Dates are inclusive, Y-m-d. */
	public static function traffic( $from, $to ) {
		global $wpdb;
		$t = self::t( 'traffic' );
		// phpcs:disable
		$tot  = $wpdb->get_results( $wpdb->prepare( "SELECT metric, ga, SUM(n) n FROM $t WHERE day BETWEEN %s AND %s GROUP BY metric, ga", $from, $to ) );
		$src  = $wpdb->get_results( $wpdb->prepare( "SELECT source, medium, campaign, SUM(n) n FROM $t WHERE day BETWEEN %s AND %s AND metric = 'visit' GROUP BY source, medium, campaign", $from, $to ) );
		// phpcs:enable
		$out = array( 'from' => $from, 'to' => $to, 'visit' => 0, 'view' => 0, 'call' => 0, 'form' => 0, 'unseen_views' => 0, 'channels' => array(), 'sources' => array(), 'campaigns' => array() );
		foreach ( $tot as $r ) {
			$out[ $r->metric ] += (int) $r->n;
			if ( 'view' === $r->metric && ! $r->ga ) {
				$out['unseen_views'] += (int) $r->n;
			}
		}
		foreach ( $src as $r ) {
			$ch = self::channel( $r->source, $r->medium );
			$sm = $r->source . ' / ' . $r->medium;
			$out['channels'][ $ch ] = ( isset( $out['channels'][ $ch ] ) ? $out['channels'][ $ch ] : 0 ) + (int) $r->n;
			$out['sources'][ $sm ]  = ( isset( $out['sources'][ $sm ] ) ? $out['sources'][ $sm ] : 0 ) + (int) $r->n;
			if ( '' !== $r->campaign ) {
				$out['campaigns'][ $r->campaign ] = ( isset( $out['campaigns'][ $r->campaign ] ) ? $out['campaigns'][ $r->campaign ] : 0 ) + (int) $r->n;
			}
		}
		foreach ( array( 'channels', 'sources', 'campaigns' ) as $k ) {
			arsort( $out[ $k ] );
		}
		// phpcs:disable
		$loc = $wpdb->get_results( $wpdb->prepare( 'SELECT a, b, c, SUM(n) n FROM ' . self::t( 'dims' ) . " WHERE day BETWEEN %s AND %s AND kind = 'loc' GROUP BY a, b, c ORDER BY n DESC LIMIT 12", $from, $to ) );
		$hrs = $wpdb->get_results( $wpdb->prepare( 'SELECT a, SUM(n) n FROM ' . self::t( 'dims' ) . " WHERE day BETWEEN %s AND %s AND kind = 'hour' GROUP BY a", $from, $to ) );
		$wd  = $wpdb->get_results( $wpdb->prepare( 'SELECT day, SUM(n) n FROM ' . self::t( 'traffic' ) . " WHERE day BETWEEN %s AND %s AND metric = 'visit' GROUP BY day", $from, $to ) );
		// phpcs:enable
		$out['places'] = array();
		foreach ( $loc as $r ) {
			$out['places'][ implode( ', ', array_filter( array( $r->c, $r->b, $r->a ), function ( $x ) { return '(unknown)' !== $x; } ) ) ?: 'Unknown' ] = (int) $r->n;
		}
		$out['times'] = array( 'Night (12–6 am)' => 0, 'Morning (6 am–12 pm)' => 0, 'Afternoon (12–6 pm)' => 0, 'Evening (6 pm–12 am)' => 0 );
		$keys         = array_keys( $out['times'] );
		foreach ( $hrs as $r ) {
			$out['times'][ $keys[ intdiv( (int) $r->a, 6 ) ] ] += (int) $r->n;
		}
		$out['days'] = array_fill_keys( array( 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday' ), 0 );
		foreach ( $wd as $r ) {
			$out['days'][ gmdate( 'l', strtotime( $r->day . ' 12:00:00 UTC' ) ) ] += (int) $r->n;
		}
		$out['sources']   = array_slice( $out['sources'], 0, 15, true );
		$out['campaigns'] = array_slice( $out['campaigns'], 0, 10, true );
		return $out;
	}

	/** The summary as plain HTML tables: used on the Records tab and in the monthly email. */
	public static function traffic_html( $tr, $email = false ) {
		$n   = 'number_format_i18n';
		$pct = function ( $a, $b ) { return $b ? round( 100 * $a / $b ) . '%' : '–'; };
		$td  = $email ? ' style="padding:6px 12px;border-bottom:1px solid #e3e3e3;text-align:left"' : '';
		$tbl = function ( $head, $rows ) use ( $td ) {
			$h = '<table class="widefat striped mc-table"' . ( $td ? ' style="border-collapse:collapse;margin:8px 0 20px"' : '' ) . '><thead><tr>';
			foreach ( $head as $c ) {
				$h .= "<th$td>" . esc_html( $c ) . '</th>';
			}
			$h .= '</tr></thead><tbody>';
			foreach ( $rows as $r ) {
				$h .= '<tr>';
				foreach ( $r as $c ) {
					$h .= "<td$td>" . esc_html( $c ) . '</td>';
				}
				$h .= '</tr>';
			}
			return $h . '</tbody></table>';
		};
		$h  = $tbl( array( 'Visits', 'Page views', 'Call taps', 'Forms sent' ), array( array( $n( $tr['visit'] ), $n( $tr['view'] ), $n( $tr['call'] ), $n( $tr['form'] ) ) ) );
		$h .= '<p>' . esc_html( sprintf( '%s of page views came from visitors that Google Analytics could not see (they declined, or had not chosen yet on a site that asks first).', $pct( $tr['unseen_views'], $tr['view'] ) ) ) . '</p>';
		if ( $tr['channels'] ) {
			$rows = array();
			foreach ( $tr['channels'] as $k => $v ) {
				$rows[] = array( $k, $n( $v ), $pct( $v, $tr['visit'] ) );
			}
			$h .= ( $email ? '<h3>Where visits came from</h3>' : '<h3>Where visits came from</h3>' ) . $tbl( array( 'Channel', 'Visits', 'Share' ), $rows );
			$rows = array();
			foreach ( $tr['sources'] as $k => $v ) {
				$rows[] = array( $k, $n( $v ) );
			}
			$h .= '<h3>Top sources</h3>' . $tbl( array( 'Source / medium', 'Visits' ), $rows );
		}
		$list = function ( $title, $head, $data ) use ( $tbl, $n, $pct, $tr ) {
			$rows = array();
			foreach ( $data as $k => $v ) {
				$rows[] = array( $k, $n( $v ), $pct( $v, $tr['visit'] ) );
			}
			return '<h3>' . esc_html( $title ) . '</h3>' . $tbl( array( $head, 'Visits', 'Share' ), $rows );
		};
		if ( ! empty( $tr['places'] ) && array_keys( $tr['places'] ) !== array( 'Unknown' ) ) {
			$h .= $list( 'Where visitors are', 'Place', $tr['places'] );
		}
		if ( $tr['visit'] ) {
			$h .= $list( 'Time of day', 'When (site time)', $tr['times'] ) . $list( 'Day of the week', 'Day', $tr['days'] );
		}
		if ( $tr['campaigns'] ) {
			$rows = array();
			foreach ( $tr['campaigns'] as $k => $v ) {
				$rows[] = array( $k, $n( $v ) );
			}
			$h .= '<h3>Campaigns</h3>' . $tbl( array( 'Campaign (utm_campaign)', 'Visits' ), $rows );
		}
		return $h;
	}

	/** Monthly summary email, sent on the 1st for the month before. */
	public static function send_report( $from = null, $to = null ) {
		$list = mktgc_get( 'report_email' );
		if ( ! $list ) {
			return false;
		}
		if ( ! $from ) {
			$first = new DateTime( 'first day of last month', wp_timezone() );
			$from  = $first->format( 'Y-m-d' );
			$to    = $first->format( 'Y-m-t' );
		}
		$tr   = self::traffic( $from, $to );
		$host = preg_replace( '/^www\./', '', (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		$name = mktgc_get( 'biz_name' ) ? mktgc_get( 'biz_name' ) : $host;
		$body = '<div style="font-family:-apple-system,Segoe UI,Helvetica,Arial,sans-serif;font-size:15px;color:#1d2327;max-width:640px">'
			. '<h2 style="margin:0 0 4px">' . esc_html( $name ) . ' website summary</h2><p style="margin:0 0 16px;color:#646970">' . esc_html( wp_date( 'F j', strtotime( $from ) ) . ' to ' . wp_date( 'F j, Y', strtotime( $to ) ) . ' · ' . $host ) . '</p>'
			. self::traffic_html( $tr, true )
			. '<p style="color:#646970;font-size:13px">Counted by the site itself for every visitor, without cookies or personal data, so it includes people who declined tracking. A visit is counted when someone arrives from another site, an ad, a search or directly. Google Analytics and call tracking hold more detail for visitors who allowed them.</p></div>';
		return wp_mail( array_map( 'trim', explode( ',', $list ) ), $name . ' website summary: ' . wp_date( 'F Y', strtotime( $from ) ), $body, array( 'Content-Type: text/html; charset=UTF-8' ) );
	}

	public static function maybe_report() {
		$month = wp_date( 'Y-m' );
		if ( '1' === wp_date( 'j' ) && get_option( 'mktgc_report_month' ) !== $month && mktgc_get( 'report_email' ) && 'live' === mktgc_get( 'status' ) ) {
			update_option( 'mktgc_report_month', $month, false );
			self::send_report();
		}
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
		if ( 'traffic' === $what ) {
			header( 'Content-Type: text/csv; charset=utf-8' );
			header( "Content-Disposition: attachment; filename=$host-traffic-" . gmdate( 'Y-m-d' ) . '.csv' );
			$f = fopen( 'php://output', 'w' );
			fputcsv( $f, array( 'day', 'metric', 'channel', 'source', 'medium', 'campaign', 'analytics_on', 'count' ), ',', '"', '\\' );
			foreach ( $wpdb->get_results( 'SELECT * FROM ' . self::t( 'traffic' ) . ' ORDER BY day, metric, n DESC' ) as $r ) { // phpcs:ignore
				$line = array( $r->day, $r->metric, 'visit' === $r->metric ? self::channel( $r->source, $r->medium ) : '', $r->source, $r->medium, $r->campaign, $r->ga, $r->n );
				fputcsv( $f, array_map( function ( $v ) { return preg_match( '/^[=+\-@\t\r]/', (string) $v ) ? "'" . $v : $v; }, $line ), ',', '"', '\\' );
			}
			exit;
		}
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
