<?php
/** Finds trackers by reading this site's own pages (and its Tag Manager containers) the way they'd be without the blocker. */
defined( 'ABSPATH' ) || exit;

class MKTGC_Scanner {

	public static function init() {
		add_action( 'mktgc_monthly', array( __CLASS__, 'monthly' ) );
	}

	private static function token() {
		return substr( hash_hmac( 'sha256', 'mktgc-scan', wp_salt( 'nonce' ) ), 0, 24 );
	}

	public static function is_scan_request() {
		return isset( $_GET['mktgc_scan'] ) && hash_equals( self::token(), (string) wp_unslash( $_GET['mktgc_scan'] ) ); // phpcs:ignore
	}

	private static function urls() {
		$u = array( home_url( '/' ) );
		foreach ( get_posts( array( 'post_type' => 'page', 'numberposts' => 14, 'orderby' => 'menu_order date', 'order' => 'ASC', 'post_status' => 'publish', 'has_password' => false ) ) as $p ) {
			$u[] = get_permalink( $p );
		}
		foreach ( array_diff( get_post_types( array( 'public' => true ) ), array( 'page', 'attachment', 'elementor_library' ) ) as $t ) {
			foreach ( get_posts( array( 'post_type' => $t, 'numberposts' => 2, 'post_status' => 'publish', 'has_password' => false ) ) as $p ) {
				$u[] = get_permalink( $p );
			}
		}
		return array_slice( array_values( array_unique( $u ) ), 0, 25 );
	}

	public static function scan() {
		$found   = array();
		$unknown = array();
		$pages   = 0;
		$errors  = array();
		$gtm     = array();
		$own     = preg_replace( '/^www\./', '', (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		$lib     = mktgc_vendor_library();
		$hit     = function ( $id, $where ) use ( &$found ) {
			if ( ! isset( $found[ $id ] ) ) {
				$found[ $id ] = array();
			}
			if ( count( $found[ $id ] ) < 3 && ! in_array( $where, $found[ $id ], true ) ) {
				$found[ $id ][] = $where;
			}
		};
		$deadline = time() + 75;
		foreach ( self::urls() as $url ) {
			if ( time() > $deadline ) {
				$errors[] = 'Stopped at the time limit.';
				break;
			}
			$r = wp_remote_get( add_query_arg( 'mktgc_scan', self::token(), $url ), array( 'timeout' => 12, 'user-agent' => 'Mozilla/5.0 (compatible; MKTGConsentScan)', 'headers' => array( 'Accept' => 'text/html' ), 'sslverify' => apply_filters( 'https_local_ssl_verify', false ) ) );
			if ( is_wp_error( $r ) || 200 !== wp_remote_retrieve_response_code( $r ) ) {
				$errors[] = $url . ': ' . ( is_wp_error( $r ) ? $r->get_error_message() : 'HTTP ' . wp_remote_retrieve_response_code( $r ) );
				continue;
			}
			$pages++;
			$h    = wp_remote_retrieve_body( $r );
			$path = (string) wp_parse_url( $url, PHP_URL_PATH );
			if ( wp_remote_retrieve_header( $r, 'cf-ray' ) ) {
				$hit( 'cloudflare', 'Response headers' );
			}
			preg_match_all( '~<(?:script|iframe|img)\b[^>]*?\s(?:data-)?src\s*=\s*["\']?([^"\'\s>]+)~i', $h, $m );
			$srcs = array_map( 'html_entity_decode', $m[1] );
			preg_match_all( '~<(script|iframe)\b[^>]*?\s(?:data-)?src\s*=\s*["\']?([^"\'\s>]+)~i', $h, $m2 );
			preg_match_all( '~<script\b(?![^>]*\ssrc=)[^>]*>(.*?)</script>~is', $h, $m3 );
			$inline = implode( "\n", $m3[1] );
			foreach ( $lib as $id => $v ) {
				foreach ( $v['src'] as $s ) {
					foreach ( $srcs as $x ) {
						if ( false !== stripos( $x, $s ) ) {
							$hit( $id, $path );
						}
					}
				}
				foreach ( $v['inline'] as $s ) {
					if ( false !== stripos( $inline, $s ) ) {
						$hit( $id, $path );
					}
				}
			}
			if ( preg_match( '/youtube_url|"video_type":"youtube"|&quot;youtube_url&quot;/', $h ) ) {
				$hit( 'youtube', $path );
			}
			foreach ( $m2[2] as $x ) {
				$host = (string) wp_parse_url( 0 === strpos( $x, '//' ) ? 'https:' . html_entity_decode( $x ) : html_entity_decode( $x ), PHP_URL_HOST );
				$bare = preg_replace( '/^www\./', '', $host );
				if ( '' === $bare || $bare === $own || substr( $bare, -strlen( ".$own" ) ) === ".$own" ) {
					continue;
				}
				foreach ( $lib as $v ) {
					foreach ( $v['src'] as $s ) {
						if ( false !== stripos( $x, $s ) ) {
							continue 3;
						}
					}
				}
				$unknown[ $host ] = $path;
			}
			if ( preg_match_all( '/\bGTM-[A-Z0-9]{4,10}\b/', $h, $g ) ) {
				$gtm = array_unique( array_merge( $gtm, $g[0] ) );
			}
		}
		foreach ( array_slice( $gtm, 0, 4 ) as $c ) {
			$r = wp_remote_get( 'https://www.googletagmanager.com/gtm.js?id=' . rawurlencode( $c ), array( 'timeout' => 12 ) );
			$b = is_wp_error( $r ) ? '' : str_replace( '\\/', '/', wp_remote_retrieve_body( $r ) );
			// Only the container's own settings, not Google's library code after it (which names its own domains).
			$b = substr( $b, 0, (int) strpos( $b, '"runtime"' ) ?: 200000 );
			foreach ( $lib as $id => $v ) {
				if ( in_array( $id, array( 'gtm', 'google_ads' ), true ) ) {
					continue;
				}
				foreach ( array_merge( $v['src'], $v['inline'] ) as $s ) {
					if ( '' !== $b && false !== stripos( $b, $s ) ) {
						$hit( $id, "Tag Manager $c" );
					}
				}
			}
			if ( preg_match( '/\bG-[A-Z0-9]{6,12}\b|__googtag|__gaawe/', $b ) ) {
				$hit( 'ga4', "Tag Manager $c" );
			}
			if ( preg_match( '/"function":"__(awct|sp|gclidw)"|\bAW-\d{6,}/', $b ) ) {
				$hit( 'google_ads', "Tag Manager $c" );
			}
		}
		$res = array( 'when' => time(), 'pages' => $pages, 'errors' => $errors, 'unknown' => $unknown, 'gtm' => array_values( $gtm ) );
		if ( $pages ) { // A failed scan must not empty the cookie policy.
			update_option( 'mktgc_found', $found );
		}
		update_option( 'mktgc_scan', $res, false );
		mktgc_purge_caches();
		return $res;
	}

	public static function monthly() {
		$before  = array_keys( (array) get_option( 'mktgc_found', array() ) );
		$old     = (array) get_option( 'mktgc_scan', array() );
		$res     = self::scan();
		$new     = array_diff( array_keys( (array) get_option( 'mktgc_found', array() ) ), $before );
		$new_unk = array_diff( array_keys( $res['unknown'] ), array_keys( isset( $old['unknown'] ) ? $old['unknown'] : array() ) );
		$to      = mktgc_get( 'alert_email' );
		if ( ! $to || ( ! $new && ! $new_unk ) ) {
			return;
		}
		$lib = mktgc_vendor_library();
		$msg = 'The monthly scan of ' . home_url() . " found something new.\n\n";
		foreach ( $new as $id ) {
			$msg .= '- ' . $lib[ $id ]['name'] . ": recognized, already covered by the consent banner and added to the cookie policy.\n";
		}
		foreach ( $new_unk as $h ) {
			$msg .= "- $h: not recognized, so it is NOT blocked. Assign it a category in Settings > Consent > Trackers.\n";
		}
		wp_mail( $to, 'New tracker found on ' . wp_parse_url( home_url(), PHP_URL_HOST ), $msg );
	}
}
