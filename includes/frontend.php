<?php
defined( 'ABSPATH' ) || exit;

class MKTGC_Frontend {

	// Tells optimisation plugins (Rocket, Autoptimize, LiteSpeed, Cloudflare Rocket Loader, our own cih-performance) to leave these alone.
	const KEEP = 'data-mktgc-own data-cfasync="false" data-noptimize="1" data-no-optimize="1" data-no-defer="1" data-no-minify="1" data-cih-skip nowprocket';

	public static function init() {
		add_shortcode( 'cookie_settings', array( __CLASS__, 'settings_link' ) );
		add_filter( 'rocket_delay_js_exclusions', array( __CLASS__, 'exclude' ) );
		add_filter( 'rocket_exclude_js', array( __CLASS__, 'exclude' ) );
		add_filter( 'rocket_exclude_defer_js', array( __CLASS__, 'exclude' ) );
	}

	public static function exclude( $list ) {
		$list   = (array) $list;
		$list[] = '/mktg-consent/assets/(.*)';
		$list[] = 'mktgConsent';
		return $list;
	}

	public static function settings_link( $atts ) {
		$atts = shortcode_atts( array( 'text' => 'Cookie settings' ), $atts );
		return '<a href="#cookie-settings">' . esc_html( $atts['text'] ) . '</a>';
	}

	public static function strings() {
		$biz = mktgc_get( 'biz_name' );
		$en  = array(
			'strict'   => array( 'title' => 'Is it OK if we measure our website?', 'text' => 'With your permission, we use cookies and similar tools to learn which pages, ads and phone numbers help people find us. The site works the same either way.' ),
			'standard' => array( 'title' => 'We use cookies to improve this site', 'text' => 'Cookies and similar tools show us which pages, ads and phone numbers help people find us. Allow them, or decline and we’ll turn them off. The site works the same either way.' ),
			'measure'  => array( 'title' => 'We measure visits to improve this site', 'text' => 'We use analytics cookies to see which pages and listings help people find us. Advertising and call tracking stay off unless you allow them. You can decline analytics too, and the site works the same either way.' ),
			'accept' => 'Allow all', 'reject' => 'Decline', 'prefs' => 'Choose what to allow', 'save' => 'Save my choices', 'close' => 'Close',
			'privacy' => 'Privacy Policy', 'cookies' => 'Cookie Policy', 'settings' => 'Cookie settings',
			'pm_title' => 'Cookie settings', 'pm_text' => 'Choose what ' . ( $biz ? esc_html( $biz ) : 'this site' ) . ' may use. You can change this any time with the “Cookie settings” link.',
			'gpc' => 'Your browser’s privacy signal (Global Privacy Control) is on, so we’ve turned off ' . ( 'all' === mktgc_get( 'gpc_scope' ) ? 'optional tracking.' : 'advertising and call tracking.' ),
			'more' => 'More information', 'id' => 'Your consent ID:', 'noid' => 'You haven’t made a choice yet.', 'th' => array( 'Tool', 'What it does' ),
			'embed' => 'This content comes from %s, which may set its own cookies.', 'embed_btn' => 'Load it',
			'cats' => array(
				'necessary'  => array( 'Necessary', 'Needed for the site to work: security, forms, and remembering your choice here. Always on.' ),
				'functional' => array( 'Videos, maps and chat', 'Content from other companies shown on our pages.' ),
				'analytics'  => array( 'Analytics', 'Shows us how people find and use the site, so we can improve it.' ),
				'marketing'  => array( 'Marketing', 'Shows us which ads and listings lead to calls and inquiries.' ),
			),
		);
		$es = array(
			'strict'   => array( 'title' => '¿Nos permite medir el uso de nuestro sitio?', 'text' => 'Con su permiso, usamos cookies y herramientas similares para saber qué páginas, anuncios y números de teléfono ayudan a las personas a encontrarnos. El sitio funciona igual en ambos casos.' ),
			'standard' => array( 'title' => 'Usamos cookies para mejorar este sitio', 'text' => 'Las cookies y herramientas similares nos muestran qué páginas, anuncios y números de teléfono ayudan a las personas a encontrarnos. Permítalas o rechácelas y las desactivaremos. El sitio funciona igual en ambos casos.' ),
			'measure'  => array( 'title' => 'Medimos las visitas para mejorar este sitio', 'text' => 'Usamos cookies de análisis para saber qué páginas y anuncios ayudan a las personas a encontrarnos. La publicidad y el seguimiento de llamadas permanecen desactivados a menos que usted los permita. También puede rechazar el análisis; el sitio funciona igual en ambos casos.' ),
			'accept' => 'Permitir todo', 'reject' => 'Rechazar', 'prefs' => 'Elegir qué permitir', 'save' => 'Guardar mis opciones', 'close' => 'Cerrar',
			'privacy' => 'Política de privacidad', 'cookies' => 'Política de cookies', 'settings' => 'Configuración de cookies',
			'pm_title' => 'Configuración de cookies', 'pm_text' => 'Elija qué puede usar ' . ( $biz ? esc_html( $biz ) : 'este sitio' ) . '. Puede cambiarlo en cualquier momento con el enlace “Configuración de cookies”.',
			'gpc' => 'La señal de privacidad de su navegador (Global Privacy Control) está activada, por lo que desactivamos ' . ( 'all' === mktgc_get( 'gpc_scope' ) ? 'el seguimiento opcional.' : 'la publicidad y el seguimiento de llamadas.' ),
			'more' => 'Más información', 'id' => 'Su ID de consentimiento:', 'noid' => 'Aún no ha elegido.', 'th' => array( 'Herramienta', 'Qué hace' ),
			'embed' => 'Este contenido proviene de %s, que puede usar sus propias cookies.', 'embed_btn' => 'Cargar',
			'cats' => array(
				'necessary'  => array( 'Necesarias', 'Necesarias para que el sitio funcione: seguridad, formularios y recordar su elección. Siempre activas.' ),
				'functional' => array( 'Videos, mapas y chat', 'Contenido de otras empresas que se muestra en nuestras páginas.' ),
				'analytics'  => array( 'Análisis', 'Nos muestra cómo las personas encuentran y usan el sitio, para poder mejorarlo.' ),
				'marketing'  => array( 'Marketing', 'Nos muestra qué anuncios generan llamadas y consultas.' ),
			),
		);
		foreach ( array( 'strict', 'measure', 'standard' ) as $m ) { // Custom wording replaces the English text only.
			foreach ( array( 'title', 'text' ) as $k ) {
				if ( '' !== trim( (string) mktgc_get( $k ) ) ) {
					$en[ $m ][ $k ] = esc_html( mktgc_get( $k ) );
				}
			}
		}
		foreach ( array( 'btn_accept' => 'accept', 'btn_reject' => 'reject', 'btn_prefs' => 'prefs' ) as $k => $t ) {
			if ( '' !== trim( (string) mktgc_get( $k ) ) ) {
				$en[ $t ] = esc_html( mktgc_get( $k ) );
			}
		}
		return apply_filters( 'mktgc_strings', array( 'en' => $en, 'es' => $es ) );
	}

	/** Tools this site really uses: found by the scanner, or assigned by hand. */
	public static function in_use() {
		$found = (array) get_option( 'mktgc_found', array() );
		$out   = array();
		foreach ( mktgc_site_vendors() as $id => $v ) {
			if ( 'never' !== $v['cat'] && ( isset( $found[ $id ] ) || ! empty( $v['custom'] ) ) ) {
				$v['show']  = isset( $v['show'] ) ? $v['show'] : ( 'google' === $v['cat'] ? 'analytics' : $v['cat'] );
				$out[ $id ] = $v;
			}
		}
		return $out;
	}

	public static function config() {
		$s     = mktgc_all();
		$table = array( 'necessary' => array(), 'functional' => array(), 'analytics' => array(), 'marketing' => array() );
		$names = array();
		foreach ( self::in_use() as $id => $v ) {
			$table[ $v['show'] ][] = array( esc_html( $v['name'] ), esc_html( $v['purpose'] ) );
		}
		$clear = array( 'functional' => array(), 'analytics' => array(), 'marketing' => array() );
		foreach ( mktgc_site_vendors() as $id => $v ) {
			$names[ $id ] = $v['name'];
			$c            = isset( $v['show'] ) ? $v['show'] : $v['cat'];
			foreach ( 'never' === $c ? array_keys( $clear ) : array( $c ) as $k ) {
				if ( isset( $clear[ $k ] ) ) {
					$clear[ $k ] = array_merge( $clear[ $k ], array_keys( $v['cookies'] ) );
				}
			}
		}
		$rules = array();
		foreach ( MKTGC_Blocker::rules()['src'] as $r ) {
			$rules[] = array( strtolower( $r[0] ), $r[1] );
		}
		$links = array();
		foreach ( array( 'privacy' => 'page_privacy', 'cookies' => 'page_cookie' ) as $t => $k ) {
			if ( $s[ $k ] && 'publish' === get_post_status( $s[ $k ] ) ) {
				$links[] = array( $t, esc_url( get_permalink( $s[ $k ] ) ) );
			}
		}
		$cfg = array(
			'cookie' => 'mktg_consent', 'rev' => (int) $s['revision'], 'days' => (int) $s['cookie_days'], 'domain' => $s['cookie_domain'],
			'model'  => $s['model'], 'gmode' => $s['google_mode'], 'noads' => (int) $s['no_ads'], 'delay' => (int) $s['delay'], 'counts' => (int) $s['anon_counts'],
			// Time zones that get strict treatment on "standard" sites: Europe, and Pacific time (California). Arizona has its own zone, so it isn't caught by this.
			'zones'  => $s['strict_zones'] ? array( 'Europe/', 'Atlantic/Reykjavik', 'Atlantic/Canary', 'Atlantic/Madeira', 'Atlantic/Azores', 'Asia/Nicosia', 'America/Los_Angeles', 'US/Pacific', 'PST8PDT' ) : array(),
			'gpc'    => 'all' === $s['gpc_scope'] ? array( 'functional', 'analytics', 'marketing' ) : array( 'marketing' ),
			'layout' => $s['layout'], 'theme' => $s['theme'], 'emphasis' => $s['emphasis'], 'overlay' => (int) $s['overlay'], 'logo' => $s['logo'], 'badge' => $s['badge'], 'newtab' => 0,
			'rules'  => $rules, 'table' => $table, 'names' => $names, 'scanned' => get_option( 'mktgc_scan' ) ? 1 : 0, 'clear' => $clear, 'links' => $links, 'text' => self::strings(),
			'rest'   => esc_url_raw( rest_url( 'mktgc/v1/' ) ),
		);
		$cfg['version'] = MKTGC_Log::banner_version( $cfg );
		return $cfg;
	}

	public static function css_vars() {
		$s      = mktgc_all();
		$accent = $s['accent'];
		$bg     = 'dark' === $s['theme'] ? '#161a1c' : '#ffffff';
		$text   = mktgc_readable( $accent, $bg );
		$on     = mktgc_contrast( $accent, '#ffffff' ) >= 4.5 ? '#ffffff' : ( mktgc_contrast( $accent, '#111111' ) >= 4.5 ? '#111111' : '#ffffff' );
		return ":root{--mc-accent:$accent;--mc-on-accent:$on;--mc-accent-hover:" . mktgc_mix( $accent, '#ffffff' === $on ? '#000000' : '#ffffff', .14 )
			. ";--mc-accent-text:$text;--mc-tint:" . mktgc_mix( $accent, $bg, .92 ) . ';--mc-radius:' . (int) $s['radius'] . 'px}';
	}

	/** Everything that goes first in <head>. */
	public static function head() {
		$cfg  = wp_json_encode( self::config(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE );
		$boot = str_replace( '/*CFG*/null', $cfg, (string) file_get_contents( MKTGC_DIR . 'assets/boot.js' ) ); // phpcs:ignore
		$q    = '?ver=' . MKTGC_VERSION;
		$u    = esc_url( MKTGC_URL . 'assets/' );
		return "\n<!-- MKTG Consent " . MKTGC_VERSION . " -->\n"
			. '<script ' . self::KEEP . '>' . $boot . "</script>\n"
			. '<link rel="stylesheet" href="' . $u . 'cookieconsent.css' . $q . '"><link rel="stylesheet" href="' . $u . 'consent.css' . $q . '">'
			. '<style>' . self::css_vars() . str_replace( '</', '', (string) mktgc_get( 'custom_css' ) ) . "</style>\n"
			. '<script defer src="' . $u . 'cookieconsent.umd.js' . $q . '" ' . self::KEEP . '></script><script defer src="' . $u . 'consent.js' . $q . '" ' . self::KEEP . "></script>\n";
	}
}
