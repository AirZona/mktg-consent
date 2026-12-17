<?php
/**
 * Privacy policy, cookie policy and terms of use, written from the site's settings.
 *
 * The prose is saved into ordinary WordPress pages, so an attorney's edits stick and a plugin update never rewrites it.
 * Only the tool list and cookie table are live ([mktgc_tools], [mktgc_cookie_table]), because they must match what the site runs.
 */
defined( 'ABSPATH' ) || exit;

class MKTGC_Policy {

	public static function init() {
		add_shortcode( 'mktgc_tools', array( __CLASS__, 'tools' ) );
		add_shortcode( 'mktgc_cookie_table', array( __CLASS__, 'table' ) );
		add_shortcode( 'cookie_declaration', array( __CLASS__, 'table' ) );
		add_action( 'wp_enqueue_scripts', function () {
			$p = get_post();
			if ( is_singular() && $p && preg_match( '/\[(mktgc_cookie_table|cookie_declaration)|mktgc-policy/', $p->post_content ) ) {
				wp_enqueue_style( 'mktgc-consent', MKTGC_URL . 'assets/consent.css', array(), MKTGC_VERSION );
			}
		} );
	}

	private static function cat_label( $c ) {
		$l = array( 'necessary' => 'Necessary', 'functional' => 'Videos, maps and chat', 'analytics' => 'Analytics', 'marketing' => 'Marketing' );
		return isset( $l[ $c ] ) ? $l[ $c ] : $c;
	}

	public static function tools() {
		$h = '';
		foreach ( MKTGC_Frontend::in_use() as $v ) {
			$h .= '<li><strong>' . esc_html( $v['name'] ) . '</strong>' . ( $v['company'] && false === stripos( $v['name'], strtok( $v['company'], ' ,' ) ) ? ' (' . esc_html( $v['company'] ) . ')' : '' ) . ', ' . esc_html( strtolower( self::cat_label( $v['show'] ) ) ) . ': ' . esc_html( $v['purpose'] )
				. ( $v['privacy'] ? ' <a href="' . esc_url( $v['privacy'] ) . '" rel="noopener nofollow">Privacy information</a>' : '' ) . '</li>';
		}
		return $h ? '<ul>' . $h . '</ul>' : '<p>We don’t currently use any outside measurement tools on this site.</p>';
	}

	public static function table() {
		$rows = array( 'necessary' => '', 'functional' => '', 'analytics' => '', 'marketing' => '' );
		$row  = function ( $n, $who, $why, $how ) {
			return '<tr><td><code>' . esc_html( $n ) . '</code></td><td>' . esc_html( $who ) . '</td><td>' . esc_html( $why ) . '</td><td>' . esc_html( $how ) . '</td></tr>';
		};
		$days = (int) mktgc_get( 'cookie_days' );
		$rows['necessary'] .= $row( 'mktg_consent', 'This site', 'Remembers your cookie choice', $days >= 360 ? '1 year' : $days . ' days' );
		$rows['necessary'] .= $row( 'wordpress_*, wp-settings-*', 'This site', 'Keeps site staff signed in (not set for visitors)', 'Up to 1 year' );
		foreach ( MKTGC_Frontend::in_use() as $id => $v ) {
			foreach ( $v['cookies'] as $n => $c ) {
				$rows[ $v['show'] ] .= $row( $n, $v['name'], $c[0], $c[1] );
			}
			if ( ! $v['cookies'] && 'gtm' !== $id ) {
				$rows[ $v['show'] ] .= $row( 'No cookie on this site', $v['name'], $v['purpose'], '–' );
			}
		}
		$h = '';
		foreach ( $rows as $c => $r ) {
			if ( $r ) {
				$h .= '<h3>' . esc_html( self::cat_label( $c ) ) . ( 'necessary' === $c ? ' (always on)' : '' ) . '</h3><div class="mktgc-table-wrap"><table class="mktgc-table"><thead><tr><th scope="col">Cookie</th><th scope="col">Set by</th><th scope="col">What it does</th><th scope="col">How long it lasts</th></tr></thead><tbody>' . $r . '</tbody></table></div>';
			}
		}
		return $h;
	}

	/** True when a page the banner links to is missing or still has an open [CONFIRM]. */
	public static function pages_open() {
		foreach ( array( 'page_privacy', 'page_cookie' ) as $k ) {
			$p = get_post( (int) mktgc_get( $k ) );
			if ( ! mktgc_get( $k ) || ! $p || 'publish' !== $p->post_status || false !== strpos( $p->post_content, '[CONFIRM' ) ) {
				return true;
			}
		}
		return false;
	}

	/** Things a person still has to decide. */
	public static function gaps() {
		$s = mktgc_all();
		$g = array();
		foreach ( array( 'biz_name' => 'Business name', 'biz_email' => 'Privacy contact email', 'biz_phone' => 'Phone number', 'biz_address' => 'Mailing address', 'biz_state' => 'State' ) as $k => $l ) {
			if ( '' === trim( (string) $s[ $k ] ) ) {
				$g[] = $l;
			}
		}
		$use   = MKTGC_Frontend::in_use();
		$calls = array_filter( $use, function ( $v ) { return ! empty( $v['calls'] ); } );
		if ( $calls && 'unknown' === $s['call_recording'] ) {
			$g[] = 'Whether phone calls are recorded';
		}
		if ( 'healthcare' === $s['industry'] && 'unknown' === $s['hipaa'] ) {
			$g[] = 'Whether the business is a HIPAA covered entity';
		}
		if ( 'financial' === $s['industry'] && ! $s['glba_url'] ) {
			$g[] = 'Link to the federal (GLBA) privacy notice';
		}
		if ( ! get_option( 'mktgc_scan' ) ) {
			$g[] = 'Run the tracker scan';
		}
		return $g;
	}

	private static function contact( $s ) {
		return '<p>' . esc_html( $s['biz_name'] ) . ( $s['biz_address'] ? '<br>' . nl2br( esc_html( $s['biz_address'] ) ) : '' )
			. ( $s['biz_email'] ? '<br>Email: <a href="mailto:' . esc_attr( $s['biz_email'] ) . '">' . esc_html( $s['biz_email'] ) . '</a>' : '' )
			. ( $s['biz_phone'] ? '<br>Phone: <a href="tel:' . esc_attr( preg_replace( '/[^\d+]/', '', $s['biz_phone'] ) ) . '">' . esc_html( $s['biz_phone'] ) . '</a>' : '' ) . '</p>';
	}

	private static function has( $flag ) {
		foreach ( MKTGC_Frontend::in_use() as $v ) {
			if ( ! empty( $v[ $flag ] ) ) {
				return true;
			}
		}
		return false;
	}

	/** How the banner behaves, in words. Must always match boot.js. */
	private static function choice_text( $s ) {
		$h = '<p>Necessary cookies are always on because the site needs them. ';
		if ( 'strict' === $s['model'] ) {
			$h .= 'Every optional tool stays off until you allow it in our cookie banner. If you decline or ignore the banner, the optional tools don’t load.';
		} else {
			$h .= 'measure' === $s['model']
				? 'Analytics tools are on when you visit, and you can turn them off at any time by choosing “Decline” in our cookie banner. Advertising and marketing tools, including call tracking, stay off until you allow them.'
				: 'Optional tools are on when you visit, and you can turn them off at any time by choosing “Decline” in our cookie banner.';
			if ( $s['strict_zones'] ) {
				$h .= ' If your device is set to a time zone used in California or Europe, optional tools stay off until you allow them.';
			}
		}
		$h .= '</p><p>You can change your choice at any time with the <a href="#cookie-settings">Cookie settings</a> link on every page. If you turn a tool off, we also delete the cookies it set on this site.</p>';
		if ( 'advanced' === $s['google_mode'] && 'strict' !== $s['model'] && ( isset( MKTGC_Frontend::in_use()['ga4'] ) || isset( MKTGC_Frontend::in_use()['gtm'] ) ) ) {
			$h .= '<p>If you decline, Google’s tools stop using cookies, but they still send Google basic, cookie-free signals (such as that a page was viewed) that Google uses to estimate overall traffic.</p>';
		}
		if ( $s['anon_counts'] ) {
			$h .= '<p>Our own site also keeps simple totals for every visit, whatever you choose: how many pages are viewed, what kind of website or ad campaign the visit came from (for example a search engine or a social network), the general area it came from (country, state and city, worked out from the connection; your IP address is not stored), the time of day, and how many calls and forms are started. Each of these is counted separately, as totals only. They use no cookies, store nothing on your device, aren’t linked to you, and aren’t sold or shared with other companies.</p>';
		}
		$h .= '<h3>Global Privacy Control</h3><p>If your browser sends a Global Privacy Control signal, we treat it as a request to opt out and turn off ' . ( 'all' === $s['gpc_scope'] ? 'all optional tools' : 'our marketing tools' ) . ' automatically, unless you choose otherwise in Cookie settings. Browsers also offer an older “Do Not Track” setting. There is no common standard for it, so we don’t respond to it.</p>';
		return $h;
	}

	public static function privacy() {
		$s    = mktgc_all();
		$n    = esc_html( $s['biz_name'] );
		$host = esc_html( preg_replace( '/^www\./', '', (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) );
		$mkt  = self::has( 'ads' ) && ! $s['no_ads'];
		$h    = '<p><strong>Effective date:</strong> ' . esc_html( wp_date( 'F j, Y' ) ) . "</p><p>This policy explains what $n (“we”) collects when you use $host or contact us through it, how we use it, and the choices you have.</p>";

		$h .= '<h2>Information you give us</h2><p>When you call, email, or fill out a form, we receive what you choose to share, such as your name, phone number, email address, street address, and the details of your request.';
		$h .= $s['payments'] ? ' If you pay online, our payment processor handles your card details. We don’t store full card numbers.' : '';
		$h .= $s['accounts'] ? ' If you create an account, we keep your sign-in details and account history.' : '';
		$h .= $s['careers'] ? ' If you apply for a job, we receive your application, resume, and work history, and use them to consider you for employment.' : '';
		$h .= '</p>';

		$h .= '<h2>Information collected automatically</h2><p>Like most websites, our servers and security tools record basic technical details when you visit: your IP address, browser and device type, the page you asked for, and the date and time. We use this to run and protect the site. The tools described below may collect more, depending on your cookie choices.</p>';

		$h .= '<h2>Cookies and similar tools</h2><p>We use these tools on this site:</p>[mktgc_tools]';
		if ( $s['page_cookie'] ) {
			$h .= '<p>Our <a href="' . esc_url( get_permalink( $s['page_cookie'] ) ) . '">Cookie Policy</a> lists each cookie and how long it lasts.</p>';
		}
		$h .= self::choice_text( $s );
		if ( self::has( 'replay' ) ) {
			$h .= '<h3>Session recording</h3><p>When analytics is on, a recording tool may capture how you move through our pages, including clicks, scrolling, and mouse movement. We use it to find and fix problems with the site.</p>';
		}

		if ( self::has( 'calls' ) ) {
			$h .= '<h2>Phone calls</h2><p>When call tracking is on, the phone number you see on this site may be a tracking number that forwards to us. It tells us which ad or page led to the call, along with your phone number and the time and length of the call.';
			$h .= 'yes' === $s['call_recording'] ? ' Calls may be recorded for quality and training. You’ll hear a notice at the start of the call, and you can ask us not to record.' : ( 'no' === $s['call_recording'] ? ' We don’t record calls.' : ' [CONFIRM: are calls recorded?]' );
			$h .= '</p>';
		}
		if ( $s['sms'] ) {
			$h .= '<h2>Text messages</h2><p>If you agree to receive texts from us, we use your number to send messages about your request, appointments, or service. Message frequency varies, and message and data rates may apply. Reply STOP to opt out or HELP for help. We don’t share your mobile number or your consent to receive texts with third parties for their own marketing.</p>';
		}

		$h .= '<h2>How we use information</h2><ul><li>To answer you, prepare estimates, and provide our services</li><li>To schedule, bill, and keep records</li><li>To run, secure, and improve this site</li><li>To understand which of our ads and listings work</li><li>To meet legal obligations and protect our rights</li></ul>';

		$h .= '<h2>When we share information</h2><p>We don’t sell your information for money. We share it only:</p><ul><li>With companies that work for us, such as website hosting, email, scheduling, call tracking, and analytics providers</li><li>When the law requires it, or to protect people, property, or our rights</li><li>As part of a sale or merger of our business</li><li>When you ask us to</li></ul>';
		if ( $mkt ) {
			$h .= '<p>When marketing tools are on, advertising companies such as those listed above receive information about your visit and may use it to show you ads. Some state laws call this “sharing,” “selling,” or “targeted advertising.” You can opt out at any time by turning off Marketing in <a href="#cookie-settings">Cookie settings</a> or by using Global Privacy Control.</p>';
		}

		if ( 'healthcare' === $s['industry'] ) {
			$h .= '<h2>Health information</h2><p>We don’t use advertising pixels or session recording on this site. Please don’t include sensitive medical details in website forms. If you do share health information with us, we use it only to respond to you and provide care.</p>';
			if ( 'yes' === $s['hipaa'] ) {
				$h .= '<p>Health information we hold about our clients is protected by HIPAA and covered by our ' . ( $s['npp_url'] ? '<a href="' . esc_url( $s['npp_url'] ) . '">Notice of Privacy Practices</a>' : 'Notice of Privacy Practices [CONFIRM: link to the notice]' ) . '. If that notice and this policy differ, the notice applies to that information.</p>';
			} elseif ( 'unknown' === $s['hipaa'] ) {
				$h .= '<p>[CONFIRM: is the business a HIPAA covered entity? If yes, link the Notice of Privacy Practices.]</p>';
			}
		}
		if ( 'financial' === $s['industry'] ) {
			$h .= '<h2>Financial information</h2><p>This policy covers our website. How we handle the nonpublic personal information of our members and customers is explained in our ' . ( $s['glba_url'] ? '<a href="' . esc_url( $s['glba_url'] ) . '">federal privacy notice</a>' : 'federal privacy notice [CONFIRM: link to the GLBA notice]' ) . '. If the two differ, the federal notice applies to that information. Please don’t send account numbers or Social Security numbers through website forms.</p>';
		}
		if ( 'legal' === $s['industry'] ) {
			$h .= '<h2>Contacting us about a legal matter</h2><p>Using this site or sending us a message does not create an attorney-client relationship. Please don’t send confidential information until we’ve agreed to represent you.</p>';
		}

		$h .= '<h2>Your choices and rights</h2><p>You can ask us to show you, correct, or delete the personal information we have about you, and you can opt out of marketing messages at any time. Depending on where you live, state law may give you more rights, including the right to appeal if we turn down a request. We won’t treat you differently for asking. To make a request, contact us using the details below. We’ll confirm who you are before we act, and reply within 45 days.</p>';
		$h .= '<h2>How long we keep information</h2><p>We keep information as long as we need it for the purposes above or as the law requires. Records of cookie choices are kept for ' . (int) $s['keep_months'] . ' months.</p>';
		$h .= '<h2>Security</h2><p>We use reasonable safeguards, including encrypted connections, to protect information. No website can guarantee complete security.</p>';
		$h .= '<h2>Children</h2><p>This site is not meant for children under 13, and we don’t knowingly collect their information. If you believe a child has given us information, contact us and we’ll delete it.</p>';
		$h .= '<h2>Other websites</h2><p>Our pages may link to sites we don’t control. Their own policies apply there.</p>';
		$h .= '<h2>Changes to this policy</h2><p>If we change this policy, we’ll post the new version here with a new effective date. If a change affects your cookie choices, we’ll ask you again.</p>';
		$h .= '<h2>Contact us</h2>' . self::contact( $s );
		return $h;
	}

	public static function cookie() {
		$s = mktgc_all();
		$h = '<p><strong>Effective date:</strong> ' . esc_html( wp_date( 'F j, Y' ) ) . '</p><p>Cookies are small files a website saves in your browser. We also use similar tools, such as scripts and pixels, that do comparable work. This page lists what ' . esc_html( $s['biz_name'] ) . ' uses on this site and how to control it.</p>';
		$h .= '<h2>Your choices</h2>' . self::choice_text( $s );
		$h .= '<p>You can also block or delete cookies in your browser’s settings. Some parts of the site may not work as well if you block necessary cookies.</p>';
		$h .= '<h2>Cookies we use</h2><p>Some names end in *, which stands for characters that differ from site to site.</p>[mktgc_cookie_table]';
		return $h . '<h2>Contact us</h2>' . self::contact( $s );
	}

	public static function terms() {
		$s  = mktgc_all();
		$n  = esc_html( $s['biz_name'] );
		$st = esc_html( $s['biz_state'] );
		$h  = '<p><strong>Effective date:</strong> ' . esc_html( wp_date( 'F j, Y' ) ) . "</p><p>These terms cover your use of this website, which is operated by $n. By using the site, you agree to them. If you don’t agree, please don’t use the site. Any estimate, service agreement, or contract we sign with you has its own terms, and those control if they differ from these.</p>";
		$h .= '<h2>Using the site</h2><p>You may use the site for lawful purposes. You may not try to break into it, overload it, copy it in bulk with automated tools, or use it to send spam or harmful code.</p>';
		$h .= '<h2>Information on the site</h2><p>We try to keep the site accurate, but it is general information and may be incomplete or out of date. Prices, availability, and service areas can change, and nothing here is a binding offer.';
		$extra = array( 'healthcare' => ' It is not medical advice. Talk with a qualified health professional about your situation, and call 911 in an emergency.', 'financial' => ' It is not financial, tax, or legal advice. Rates and terms can change, and accounts and loans are subject to approval.', 'legal' => ' It is not legal advice, and using the site does not create an attorney-client relationship.' );
		$h .= ( isset( $extra[ $s['industry'] ] ) ? $extra[ $s['industry'] ] : '' ) . '</p>';
		$h .= "<h2>Our content</h2><p>The text, photos, logos, and design on this site belong to $n or its licensors. You may view and print pages for personal use. Please ask before using them in any other way.</p>";
		$h .= '<h2>What you send us</h2><p>If you send us a review, photo, or comment for the site, you confirm it is yours to share and you allow us to use it in connection with our business.</p>';
		$h .= '<h2>Other websites and services</h2><p>We may link to or embed content from other companies. We don’t control it and aren’t responsible for it.</p>';
		$h .= '<h2>Disclaimer and limit of liability</h2><p>The site is provided “as is,” without warranties of any kind, to the extent the law allows. To the same extent, ' . $n . ' is not liable for indirect or consequential damages that result from using the site. Nothing here limits rights that can’t be limited by law, or any warranty in a written agreement for our services.</p>';
		$h .= '<h2>Privacy</h2><p>Our ' . ( $s['page_privacy'] ? '<a href="' . esc_url( get_permalink( $s['page_privacy'] ) ) . '">Privacy Policy</a>' : 'Privacy Policy' ) . ' explains how we handle information.</p>';
		$h .= "<h2>Governing law</h2><p>The laws of the State of $st apply to these terms. Any dispute about the site will be handled in the state or federal courts located in " . ( $s['biz_county'] ? esc_html( $s['biz_county'] ) . ', ' : '' ) . "$st.</p>";
		$h .= '<h2>Changes</h2><p>We may update these terms by posting a new version here with a new effective date.</p>';
		return $h . '<h2>Contact us</h2>' . self::contact( $s );
	}

	public static function types() {
		return array( 'cookie' => array( 'Cookie Policy', 'page_cookie', 'cookie-policy' ), 'privacy' => array( 'Privacy Policy', 'page_privacy', 'privacy-policy' ), 'terms' => array( 'Terms of Use', 'page_terms', 'terms-of-use' ) );
	}

	/** Page content: a readable column, because many page templates (Elementor ones especially) add no margins of their own. */
	public static function wrap( $type, $title = false ) {
		$h = $title ? '<h1>' . esc_html( self::types()[ $type ][0] ) . '</h1>' : '';
		return "<!-- wp:html -->\n<div class=\"mktgc-policy\">" . $h . call_user_func( array( __CLASS__, $type ) ) . "</div>\n<!-- /wp:html -->";
	}

	/** Always makes a new draft. Existing pages are never changed from here. */
	public static function make_draft( $type ) {
		$t = self::types()[ $type ];
		return wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'draft', 'post_title' => $t[0], 'post_name' => $t[2], 'comment_status' => 'closed', 'ping_status' => 'closed',
			'post_content' => self::wrap( $type ), 'meta_input' => array( '_mktgc_policy' => $type ) ), true );
	}
}
