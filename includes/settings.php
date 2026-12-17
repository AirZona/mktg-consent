<?php
defined( 'ABSPATH' ) || exit;

function mktgc_defaults() {
	return array(
		'status'        => 'off',      // off | preview | live
		'industry'      => '',         // '' until someone chooses
		// Business details, used in the policies.
		'biz_name'      => '', 'biz_address' => '', 'biz_email' => '', 'biz_phone' => '', 'biz_state' => 'Arizona', 'biz_county' => '',
		// Tracking rules. Safe values until a preset is applied.
		'model'         => 'strict',   // strict = nothing until Allow | measure = analytics on until Decline, marketing waits for Allow | standard = all on until Decline
		'strict_zones'  => 1,          // standard sites stay strict for visitors in California and Europe
		'google_mode'   => 'basic',    // basic = Google blocked until allowed | advanced = cookieless pings when declined
		'no_ads'        => 0,
		'no_replay'     => 0,
		'no_replay_paths' => '',
		'gpc_scope'     => 'all',      // all | marketing
		'delay'         => 0,
		'anon_counts'   => 1,
		'vendor_cats'   => array(),
		'custom_rules'  => '',
		// Banner.
		'emphasis'      => 'balanced', // balanced = Allow filled, Decline outlined | equal = both filled
		'layout'        => 'card',     // card | bar | corner | center
		'theme'         => 'light',
		'accent'        => '#1f5eff',
		'radius'        => 14,
		'overlay'       => 0,
		'logo'          => '',
		'title'         => '', 'text' => '', 'btn_accept' => '', 'btn_reject' => '', 'btn_prefs' => '',
		'badge'         => 'auto',     // auto = footer link, else badge | badge | none
		'custom_css'    => '',
		'cookie_domain' => '',
		'cookie_days'   => 365,
		'revision'      => 1,
		// Policies.
		'page_privacy'  => 0, 'page_cookie' => 0, 'page_terms' => 0,
		'hipaa'         => 'unknown',  // yes | no | unknown
		'call_recording' => 'unknown',
		'sms'           => 0, 'payments' => 0, 'accounts' => 0, 'careers' => 0,
		'glba_url'      => '', 'npp_url' => '',
		// Records.
		'keep_months'   => 24,
		'alert_email'   => '',
		'report_email'  => '',         // monthly traffic summary, comma-separated
		'update_ring'   => 'stable',   // early = at once | stable = 48 hours after release
	);
}

/** What each industry starts with. Choosing one only fills in the fields; everything stays editable. */
function mktgc_presets() {
	$small = array( 'model' => 'measure', 'strict_zones' => 1, 'google_mode' => 'advanced', 'no_ads' => 0, 'no_replay' => 0, 'gpc_scope' => 'marketing', 'emphasis' => 'balanced' );
	return array(
		'small_business' => array( 'label' => 'Local business (home services, lawn, pest, retail)', 'note' => 'Analytics is on until a visitor declines. Advertising and call tracking wait until they allow it. Visitors in California and Europe are asked first.', 'set' => $small ),
		'healthcare'     => array( 'label' => 'Healthcare or senior care', 'note' => 'Nothing loads until a visitor allows it. Ad pixels and session recording stay off completely.', 'set' => array( 'model' => 'strict', 'strict_zones' => 1, 'google_mode' => 'basic', 'no_ads' => 1, 'no_replay' => 1, 'gpc_scope' => 'all', 'emphasis' => 'equal' ) ),
		'financial'      => array( 'label' => 'Credit union, bank or lender', 'note' => 'Nothing loads until a visitor allows it. Ad measurement is available with permission; session recording stays off.', 'set' => array( 'model' => 'strict', 'strict_zones' => 1, 'google_mode' => 'basic', 'no_ads' => 0, 'no_replay' => 1, 'gpc_scope' => 'all', 'emphasis' => 'balanced' ) ),
		'legal'          => array( 'label' => 'Law firm', 'note' => 'Nothing loads until a visitor allows it. Session recording stays off.', 'set' => array( 'model' => 'strict', 'strict_zones' => 1, 'google_mode' => 'basic', 'no_ads' => 0, 'no_replay' => 1, 'gpc_scope' => 'all', 'emphasis' => 'balanced' ) ),
	);
}

function mktgc_all() {
	$saved = get_option( 'mktgc_settings', array() );
	return array_merge( mktgc_defaults(), is_array( $saved ) ? $saved : array() );
}

function mktgc_get( $key ) {
	$a = mktgc_all();
	return isset( $a[ $key ] ) ? $a[ $key ] : null;
}

function mktgc_sanitize( $in, $old ) {
	$d     = mktgc_defaults();
	$out   = $old;
	$enums = array(
		'status' => array( 'off', 'preview', 'live' ), 'industry' => array_merge( array( '' ), array_keys( mktgc_presets() ) ), 'model' => array( 'strict', 'measure', 'standard' ), 'google_mode' => array( 'basic', 'advanced' ),
		'gpc_scope' => array( 'all', 'marketing' ), 'emphasis' => array( 'balanced', 'equal' ), 'layout' => array( 'card', 'bar', 'corner', 'center' ), 'theme' => array( 'light', 'dark' ),
		'badge' => array( 'auto', 'badge', 'none' ), 'hipaa' => array( 'yes', 'no', 'unknown' ), 'call_recording' => array( 'yes', 'no', 'unknown' ), 'update_ring' => array( 'early', 'stable' ),
	);
	$ints  = array( 'radius' => array( 0, 32 ), 'cookie_days' => array( 1, 395 ), 'revision' => array( 1, 99999 ), 'keep_months' => array( 1, 120 ), 'page_privacy' => array( 0, PHP_INT_MAX ), 'page_cookie' => array( 0, PHP_INT_MAX ), 'page_terms' => array( 0, PHP_INT_MAX ) );
	$bools = array( 'strict_zones', 'no_ads', 'no_replay', 'delay', 'anon_counts', 'overlay', 'sms', 'payments', 'accounts', 'careers' );
	$multi = array( 'no_replay_paths', 'custom_rules', 'text', 'biz_address' );
	foreach ( $d as $k => $def ) {
		if ( ! array_key_exists( $k, $in ) ) {
			continue;
		}
		$v = $in[ $k ];
		if ( 'vendor_cats' === $k ) {
			$out[ $k ] = array();
			foreach ( (array) $v as $id => $c ) {
				if ( in_array( $c, array( 'functional', 'analytics', 'marketing', 'never' ), true ) ) {
					$out[ $k ][ sanitize_key( $id ) ] = $c;
				}
			}
		} elseif ( is_array( $v ) ) {
			continue;
		} elseif ( isset( $enums[ $k ] ) ) {
			$out[ $k ] = in_array( $v, $enums[ $k ], true ) ? $v : $def;
		} elseif ( isset( $ints[ $k ] ) ) {
			$out[ $k ] = min( $ints[ $k ][1], max( $ints[ $k ][0], (int) $v ) );
		} elseif ( in_array( $k, $bools, true ) ) {
			$out[ $k ] = $v ? 1 : 0;
		} elseif ( 'accent' === $k ) {
			$out[ $k ] = sanitize_hex_color( $v ) ? sanitize_hex_color( $v ) : $def;
		} elseif ( in_array( $k, array( 'logo', 'glba_url', 'npp_url' ), true ) ) {
			$out[ $k ] = esc_url_raw( $v );
		} elseif ( 'report_email' === $k ) {
			$out[ $k ] = implode( ', ', array_filter( array_map( 'sanitize_email', preg_split( '/[\s,;]+/', (string) $v ) ) ) );
		} elseif ( in_array( $k, array( 'biz_email', 'alert_email' ), true ) ) {
			$out[ $k ] = sanitize_email( $v );
		} elseif ( 'custom_css' === $k ) {
			$out[ $k ] = str_replace( '<', '', wp_strip_all_tags( $v ) );
		} elseif ( 'cookie_domain' === $k ) {
			$out[ $k ] = preg_replace( '/[^a-z0-9.\-]/', '', strtolower( $v ) );
		} elseif ( in_array( $k, $multi, true ) ) {
			$out[ $k ] = sanitize_textarea_field( $v );
		} else {
			$out[ $k ] = sanitize_text_field( $v );
		}
	}
	return $out;
}

function mktgc_save( $new ) {
	update_option( 'mktgc_settings', $new );
	mktgc_purge_caches();
}

function mktgc_purge_caches() {
	if ( class_exists( 'Cache_Enabler' ) && method_exists( 'Cache_Enabler', 'clear_complete_cache' ) ) {
		Cache_Enabler::clear_complete_cache();
	}
	if ( function_exists( 'rocket_clean_domain' ) ) {
		rocket_clean_domain();
	}
	if ( function_exists( 'w3tc_flush_posts' ) ) {
		w3tc_flush_posts();
	}
	if ( function_exists( 'wp_cache_clear_cache' ) ) {
		wp_cache_clear_cache();
	}
	if ( function_exists( 'sg_cachepress_purge_cache' ) ) {
		sg_cachepress_purge_cache();
	}
	do_action( 'litespeed_purge_all' );
	do_action( 'wpfc_clear_all_cache' );
	do_action( 'mktgc_purge_caches' );
}

/** Relative luminance helpers, so button text is always readable on the client's brand colour. */
function mktgc_lum( $hex ) {
	$hex = ltrim( $hex, '#' );
	if ( 3 === strlen( $hex ) ) {
		$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
	}
	$l = 0;
	foreach ( array( 0.2126, 0.7152, 0.0722 ) as $i => $w ) {
		$c  = hexdec( substr( $hex, $i * 2, 2 ) ) / 255;
		$l += $w * ( $c <= 0.03928 ? $c / 12.92 : pow( ( $c + 0.055 ) / 1.055, 2.4 ) );
	}
	return $l;
}
function mktgc_contrast( $a, $b ) {
	$x = mktgc_lum( $a );
	$y = mktgc_lum( $b );
	return ( max( $x, $y ) + 0.05 ) / ( min( $x, $y ) + 0.05 );
}
function mktgc_mix( $hex, $with, $amt ) {
	$hex  = ltrim( $hex, '#' );
	$hex  = 3 === strlen( $hex ) ? $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2] : $hex;
	$with = ltrim( $with, '#' );
	$o    = '#';
	for ( $i = 0; $i < 6; $i += 2 ) {
		$o .= str_pad( dechex( (int) round( hexdec( substr( $hex, $i, 2 ) ) * ( 1 - $amt ) + hexdec( substr( $with, $i, 2 ) ) * $amt ) ), 2, '0', STR_PAD_LEFT );
	}
	return $o;
}
/** Shift a colour until it reads at 4.5:1 on the given background. */
function mktgc_readable( $hex, $bg ) {
	$to = mktgc_lum( $bg ) > 0.4 ? '#000000' : '#ffffff';
	for ( $i = 0; $i <= 10; $i++ ) {
		$c = mktgc_mix( $hex, $to, $i / 10 );
		if ( mktgc_contrast( $c, $bg ) >= 4.5 ) {
			return $c;
		}
	}
	return $to;
}
