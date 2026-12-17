<?php
/**
 * Rewrites the page HTML so listed trackers cannot run until the visitor's choice allows them.
 *
 * The HTML is the same for every visitor, so page caches are safe; the choice is applied in the browser by boot.js.
 * Held scripts are stored base64-encoded so optimisation plugins can't recognise them and switch them back on.
 */
defined( 'ABSPATH' ) || exit;

class MKTGC_Blocker {

	private static $rules = null;

	public static function init() {
		// Latest possible start = innermost buffer: we see the raw HTML before any cache or optimisation plugin does.
		add_action( 'template_redirect', array( __CLASS__, 'start' ), PHP_INT_MAX );
	}

	public static function active() {
		$status = mktgc_get( 'status' );
		if ( 'live' === $status ) {
			return true;
		}
		return 'off' !== $status && isset( $_GET['consent_preview'] ) && current_user_can( 'manage_options' ); // phpcs:ignore
	}

	public static function start() {
		if ( is_admin() || is_feed() || is_robots() || is_embed() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST )
			|| isset( $_GET['elementor-preview'] ) || isset( $_GET['elementor_library'] ) || isset( $_GET['fl_builder'] ) || isset( $_GET['et_fb'] ) || is_customize_preview() // phpcs:ignore
			|| MKTGC_Scanner::is_scan_request() || ! self::active() ) {
			return;
		}
		if ( 'live' !== mktgc_get( 'status' ) ) {
			nocache_headers();
			if ( ! defined( 'DONOTCACHEPAGE' ) ) {
				define( 'DONOTCACHEPAGE', true );
			}
		}
		ob_start( array( __CLASS__, 'filter' ) );
	}

	/** List of array( substring, category, vendor id ), for this page. */
	public static function rules() {
		if ( null !== self::$rules ) {
			return self::$rules;
		}
		$path   = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : '/'; // phpcs:ignore
		$quiet  = false;
		foreach ( preg_split( '/\R/', (string) mktgc_get( 'no_replay_paths' ) ) as $p ) {
			$p = trim( $p );
			if ( '' !== $p && preg_match( '#^' . str_replace( '\*', '.*', preg_quote( $p, '#' ) ) . '#i', $path ) ) {
				$quiet = true;
			}
		}
		$src = array();
		$inl = array();
		foreach ( mktgc_site_vendors() as $id => $v ) {
			if ( 'necessary' === $v['cat'] ) {
				continue;
			}
			$cat = ( $quiet && ! empty( $v['replay'] ) ) ? 'never' : $v['cat'];
			foreach ( $v['src'] as $s ) {
				$src[] = array( $s, $cat, $id );
			}
			foreach ( $v['inline'] as $s ) {
				$inl[] = array( $s, $cat, $id );
			}
		}
		self::$rules = array( 'src' => $src, 'inline' => $inl );
		return self::$rules;
	}

	private static function match( $text, $set ) {
		foreach ( self::rules()[ $set ] as $r ) {
			if ( false !== stripos( $text, $r[0] ) ) {
				return $r;
			}
		}
		return null;
	}

	private static function attrs( $str ) {
		$out = array();
		if ( preg_match_all( '/([^\s=\/"\'>]+)(?:\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'>]+)))?/', $str, $m, PREG_SET_ORDER ) ) {
			foreach ( $m as $a ) {
				$val = '';
				foreach ( array( 2, 3, 4 ) as $i ) {
					if ( isset( $a[ $i ] ) && '' !== $a[ $i ] ) {
						$val = $a[ $i ];
					}
				}
				$out[ strtolower( $a[1] ) ] = html_entity_decode( $val, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			}
		}
		return $out;
	}

	private static function pack( $data ) {
		return base64_encode( wp_json_encode( $data, JSON_INVALID_UTF8_SUBSTITUTE ) ); // phpcs:ignore
	}

	public static function filter( $html ) {
		if ( ! is_string( $html ) || false === stripos( $html, '<head' ) || false === stripos( $html, '</body>' ) ) {
			return $html;
		}
		$tag = '((?:[^>"\']|"[^"]*"|\'[^\']*\')*+)';

		// 1. Scripts.
		$out = preg_replace_callback( '~<script\b' . $tag . '>(.*?)</script\s*>~is', array( __CLASS__, 'script' ), $html );
		$html = is_string( $out ) ? $out : $html; // On a PCRE failure boot.js still holds most loaders in the browser.

		// 2. <noscript> fallbacks for trackers (GTM iframe, pixel images). Without JavaScript nobody can consent, so they go.
		$out = preg_replace_callback( '~<noscript\b[^>]*>(.*?)</noscript\s*>~is', function ( $m ) {
			$r = self::match( $m[1], 'src' );
			$v = $r ? mktgc_vendor_library() : array();
			return ( $r && empty( $v[ $r[2] ]['embed'] ) ) ? '' : $m[0];
		}, $html );
		$html = is_string( $out ) ? $out : $html;

		// 3. Iframes (video, maps, tracking frames).
		$out = preg_replace_callback( '~<iframe\b' . $tag . '>~i', function ( $m ) {
			$a   = self::attrs( $m[1] );
			$key = ! empty( $a['src'] ) && 'about:blank' !== $a['src'] ? 'src' : ( ! empty( $a['data-src'] ) ? 'data-src' : '' );
			$r   = $key ? self::match( $a[ $key ], 'src' ) : null;
			if ( ! $r ) {
				return $m[0];
			}
			$rest = preg_replace( '/\s(?:data-)?src\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s"\'>]+)/i', '', ' ' . $m[1] );
			return '<iframe' . $rest . ' data-mktgc="' . esc_attr( $r[1] ) . '" data-mktgc-v="' . esc_attr( $r[2] ) . '" data-mktgc-p="' . self::pack( array( 's' => $a[ $key ] ) ) . '">';
		}, $html );
		$html = is_string( $out ) ? $out : $html;

		// 4. Pixel images written straight into the page, and connection hints that would contact a tracker early.
		$out = preg_replace_callback( '~<(img|link)\b' . $tag . '>~i', function ( $m ) {
			$a = self::attrs( $m[2] );
			if ( 'img' === strtolower( $m[1] ) ) {
				$r = empty( $a['src'] ) ? null : self::match( $a['src'], 'src' );
				return $r && in_array( $r[2], array( 'meta', 'google_ads', 'bing_uet', 'linkedin', 'pinterest' ), true ) ? '' : $m[0];
			}
			$rel = isset( $a['rel'] ) ? strtolower( $a['rel'] ) : '';
			if ( empty( $a['href'] ) || ! preg_match( '/preload|preconnect|dns-prefetch|prefetch|modulepreload/', $rel ) ) {
				return $m[0];
			}
			$host = wp_parse_url( 0 === strpos( $a['href'], '//' ) ? 'https:' . $a['href'] : $a['href'], PHP_URL_HOST );
			foreach ( self::rules()['src'] as $r ) {
				$rh = strtok( $r[0], '/' );
				if ( $host && ( false !== stripos( $a['href'], $r[0] ) || preg_match( '/(^|\.)' . preg_quote( $rh, '/' ) . '$/i', $host ) ) ) {
					return '';
				}
			}
			return $m[0];
		}, $html );
		$html = is_string( $out ) ? $out : $html;

		// 5. Our own loader goes first in <head>, ahead of anything a theme prints.
		$pos = preg_match( '~<head\b[^>]*>~i', $html, $h, PREG_OFFSET_CAPTURE ) ? $h[0][1] + strlen( $h[0][0] ) : 0;
		return substr( $html, 0, $pos ) . MKTGC_Frontend::head() . substr( $html, $pos );
	}

	public static function script( $m ) {
		$a = self::attrs( $m[1] );
		if ( isset( $a['data-mktgc-own'] ) || isset( $a['data-mktgc'] ) ) {
			return $m[0];
		}
		$type = isset( $a['type'] ) ? strtolower( trim( $a['type'] ) ) : '';
		if ( '' !== $type && ! in_array( $type, array( 'text/javascript', 'application/javascript', 'application/x-javascript', 'module' ), true ) ) {
			return $m[0]; // JSON-LD, templates, speculation rules.
		}
		$src = isset( $a['src'] ) ? $a['src'] : '';
		$r   = '' !== $src ? self::match( $src, 'src' ) : ( '' !== trim( $m[2] ) ? self::match( $m[2], 'inline' ) : null );
		if ( ! $r ) {
			return $m[0];
		}
		unset( $a['src'], $a['type'] );
		$data = array( 'a' => (object) $a, 't' => 'module' === $type ? 'module' : '' );
		if ( '' !== $src ) {
			$data['s'] = $src;
		} else {
			$data['c'] = $m[2];
		}
		return '<script type="text/plain" data-mktgc="' . esc_attr( $r[1] ) . '" data-mktgc-v="' . esc_attr( $r[2] ) . '" data-mktgc-p="' . self::pack( $data ) . '"></script>';
	}
}
