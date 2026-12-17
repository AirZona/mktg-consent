<?php
defined( 'ABSPATH' ) || exit;

class MKTGC_Admin {

	private static $tabs = array( 'setup' => 'Setup', 'banner' => 'Banner', 'trackers' => 'Trackers', 'policies' => 'Policies', 'records' => 'Records' );

	public static function init() {
		add_action( 'admin_menu', function () {
			add_options_page( 'Consent', 'Consent', 'manage_options', 'mktgc', array( __CLASS__, 'page' ) );
		} );
		add_action( 'admin_enqueue_scripts', function ( $h ) {
			if ( 'settings_page_mktgc' === $h ) {
				wp_enqueue_style( 'mktgc-admin', MKTGC_URL . 'assets/admin.css', array(), MKTGC_VERSION );
				wp_enqueue_script( 'mktgc-admin', MKTGC_URL . 'assets/admin.js', array(), MKTGC_VERSION, true );
				wp_localize_script( 'mktgc-admin', 'mktgcPresets', array_map( function ( $p ) { return $p['set']; }, mktgc_presets() ) );
			}
		} );
		add_action( 'admin_post_mktgc_save', array( __CLASS__, 'save' ) );
		add_action( 'admin_post_mktgc_do', array( __CLASS__, 'act' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( MKTGC_FILE ), function ( $l ) {
			array_unshift( $l, '<a href="' . esc_url( self::url() ) . '">Settings</a>' );
			return $l;
		} );
	}

	private static function url( $tab = 'setup', $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => 'mktgc', 'tab' => $tab ), $args ), admin_url( 'options-general.php' ) );
	}

	private static function guard( $nonce ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Not allowed', 403 );
		}
		check_admin_referer( $nonce );
	}

	public static function save() {
		self::guard( 'mktgc_save' );
		$in  = isset( $_POST['s'] ) ? (array) wp_unslash( $_POST['s'] ) : array(); // phpcs:ignore
		$tab = isset( $_POST['tab'], self::$tabs[ $_POST['tab'] ] ) ? sanitize_key( $_POST['tab'] ) : 'setup';
		mktgc_save( mktgc_sanitize( $in, mktgc_all() ) );
		wp_safe_redirect( self::url( $tab, array( 'done' => 'saved' ) ) );
		exit;
	}

	public static function act() {
		self::guard( 'mktgc_do' );
		$do  = isset( $_POST['do'] ) ? sanitize_text_field( wp_unslash( $_POST['do'] ) ) : '';
		$s   = mktgc_all();
		$to  = self::url();
		if ( 'scan' === $do ) {
			MKTGC_Scanner::scan();
			$to = self::url( 'trackers', array( 'done' => 'scan' ) );
		} elseif ( in_array( $do, array( 'off', 'preview', 'live' ), true ) ) {
			$s['status'] = $do;
			mktgc_save( $s );
			$to = self::url( 'setup', array( 'done' => 'status' ) );
		} elseif ( 'report' === $do ) {
			$sent = MKTGC_Log::send_report( gmdate( 'Y-m-d', time() - 29 * DAY_IN_SECONDS ), gmdate( 'Y-m-d' ) );
			$to   = self::url( 'records', array( 'done' => $sent ? 'report' : 'nomail' ) );
		} elseif ( 'feed' === $do ) {
			MKTGC_Log::feed_key( true );
			$to = self::url( 'records', array( 'done' => 'feed' ) ) . '#feed';
		} elseif ( 'reask' === $do ) {
			$s['revision']++;
			mktgc_save( $s );
			$to = self::url( 'records', array( 'done' => 'reask' ) );
		} elseif ( 0 === strpos( $do, 'draft-' ) && isset( MKTGC_Policy::types()[ substr( $do, 6 ) ] ) ) {
			$id = MKTGC_Policy::make_draft( substr( $do, 6 ) );
			$to = is_wp_error( $id ) ? self::url( 'policies', array( 'done' => 'fail' ) ) : self::url( 'policies', array( 'done' => 'draft', 'id' => $id ) );
		}
		wp_safe_redirect( $to );
		exit;
	}

	// --- Form helpers ---------------------------------------------------------------------------------------------

	private static function row( $label, $field, $help = '', $for = '' ) {
		echo '<div class="mc-row"><label' . ( $for ? ' for="mc-' . esc_attr( $for ) . '"' : '' ) . '>' . esc_html( $label ) . '</label><div>' . $field . ( $help ? '<p class="mc-help">' . esc_html( $help ) . '</p>' : '' ) . '</div></div>'; // phpcs:ignore
	}
	private static function text( $k, $label, $help = '', $type = 'text', $ph = '' ) {
		self::row( $label, '<input id="mc-' . $k . '" type="' . $type . '" name="s[' . $k . ']" value="' . esc_attr( mktgc_get( $k ) ) . '" placeholder="' . esc_attr( $ph ) . '">', $help, $k );
	}
	private static function area( $k, $label, $help = '', $ph = '' ) {
		self::row( $label, '<textarea id="mc-' . $k . '" rows="3" name="s[' . $k . ']" placeholder="' . esc_attr( $ph ) . '">' . esc_textarea( mktgc_get( $k ) ) . '</textarea>', $help, $k );
	}
	private static function select( $k, $label, $opts, $help = '' ) {
		$h = '<select id="mc-' . $k . '" name="s[' . $k . ']">';
		foreach ( $opts as $v => $l ) {
			$h .= '<option value="' . esc_attr( $v ) . '"' . selected( (string) mktgc_get( $k ), (string) $v, false ) . '>' . esc_html( $l ) . '</option>';
		}
		self::row( $label, $h . '</select>', $help, $k );
	}
	private static function check( $k, $label, $text, $help = '' ) {
		self::row( $label, '<input type="hidden" name="s[' . $k . ']" value="0"><label class="mc-check"><input id="mc-' . $k . '" type="checkbox" name="s[' . $k . ']" value="1"' . checked( mktgc_get( $k ), 1, false ) . '> ' . esc_html( $text ) . '</label>', $help );
	}
	private static function pages( $k, $label ) {
		self::row( $label, wp_dropdown_pages( array( 'name' => "s[$k]", 'id' => "mc-$k", 'echo' => 0, 'show_option_none' => 'Not chosen', 'option_none_value' => 0, 'selected' => (int) mktgc_get( $k ) ) ) ?: '<em>No published pages yet.</em>', '', $k );
	}
	private static function open( $tab ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="mktgc_save"><input type="hidden" name="tab" value="' . esc_attr( $tab ) . '">';
		wp_nonce_field( 'mktgc_save' );
	}
	private static function button( $do, $label, $class = '', $confirm = '' ) {
		return '<form method="post" class="mc-inline" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"' . ( $confirm ? ' data-confirm="' . esc_attr( $confirm ) . '"' : '' ) . '><input type="hidden" name="action" value="mktgc_do"><input type="hidden" name="do" value="' . esc_attr( $do ) . '">' . wp_nonce_field( 'mktgc_do', '_wpnonce', true, false ) . '<button class="button ' . esc_attr( $class ) . '">' . esc_html( $label ) . '</button></form>';
	}

	public static function page() {
		$tab  = isset( $_GET['tab'], self::$tabs[ $_GET['tab'] ] ) ? sanitize_key( $_GET['tab'] ) : 'setup'; // phpcs:ignore
		$s    = mktgc_all();
		$done = isset( $_GET['done'] ) ? sanitize_key( $_GET['done'] ) : ''; // phpcs:ignore
		$msg  = array( 'saved' => 'Saved.', 'scan' => 'Scan finished.', 'status' => 'Updated.', 'reask' => 'Every visitor will be asked again.', 'fail' => 'The page could not be created.', 'report' => 'Summary sent.', 'feed' => 'New feed link created. Any old link no longer works.', 'nomail' => 'The email could not be sent. Check the site’s mail setup.' );
		echo '<div class="wrap mc"><header class="mc-head"><h1>Consent</h1><span class="mc-status mc-' . esc_attr( $s['status'] ) . '">' . esc_html( array( 'off' => 'Off', 'preview' => 'Preview: only admins see it', 'live' => 'Live' )[ $s['status'] ] ) . '</span></header>';
		echo '<nav class="nav-tab-wrapper">';
		foreach ( self::$tabs as $k => $l ) {
			echo '<a class="nav-tab' . ( $k === $tab ? ' nav-tab-active' : '' ) . '" href="' . esc_url( self::url( $k ) ) . '">' . esc_html( $l ) . '</a>';
		}
		echo '</nav>';
		if ( isset( $msg[ $done ] ) ) {
			echo '<div class="notice notice-' . ( in_array( $done, array( 'fail', 'nomail' ), true ) ? 'error' : 'success' ) . ' inline"><p>' . esc_html( $msg[ $done ] ) . '</p></div>';
		}
		if ( 'draft' === $done && ! empty( $_GET['id'] ) ) { // phpcs:ignore
			$id = absint( $_GET['id'] ); // phpcs:ignore
			echo '<div class="notice notice-success inline"><p>Draft created. <a href="' . esc_url( get_preview_post_link( $id ) ) . '" target="_blank">Read it</a> or <a href="' . esc_url( get_edit_post_link( $id ) ) . '">edit it</a>.</p></div>';
		}
		call_user_func( array( __CLASS__, 'tab_' . $tab ), $s );
		echo '</div>';
	}

	private static function tab_setup( $s ) {
		$scan  = get_option( 'mktgc_scan' );
		$unk   = $scan && $scan['unknown'] ? count( array_diff_key( $scan['unknown'], self::ruled( $scan['unknown'] ) ) ) : 0;
		$steps = array(
			array( '' !== $s['industry'] && '' !== $s['biz_name'] && '' !== $s['biz_email'], 'Choose the industry and fill in the business details below' ),
			array( (bool) $scan, 'Scan the site for trackers' ),
			array( $scan && ! $unk, $unk ? "Assign a category to $unk unrecognized " . ( 1 === $unk ? 'tool' : 'tools' ) : 'Review the tools that were found' ),
			array( ! MKTGC_Policy::pages_open(), 'Create the policies, settle anything marked [CONFIRM], have them reviewed, publish them, and choose them on the Policies tab' ),
			array( 'live' === $s['status'], 'Check the preview, then go live' ),
		);
		echo '<section class="mc-card"><h2>Launch checklist</h2><ol class="mc-steps">';
		foreach ( $steps as $x ) {
			echo '<li class="' . ( $x[0] ? 'is-done' : '' ) . '">' . esc_html( $x[1] ) . ( $x[0] ? '<span class="screen-reader-text"> (done)</span>' : '' ) . '</li>';
		}
		echo '</ol><div class="mc-actions">';
		echo self::button( 'scan', $scan ? 'Scan again' : 'Scan this site' ); // phpcs:ignore
		if ( 'off' === $s['status'] ) {
			echo self::button( 'preview', 'Turn on preview', 'button-primary' ); // phpcs:ignore
		} else {
			echo '<a class="button" target="_blank" href="' . esc_url( add_query_arg( 'consent_preview', '1', home_url( '/' ) ) ) . '">Open preview</a>';
			echo 'live' === $s['status'] ? self::button( 'preview', 'Take offline (back to preview)', '', 'The banner will disappear and every tracker will load without asking. Continue?' ) : self::button( 'live', 'Go live', 'button-primary', 'Visitors will start seeing the banner. Continue?' ); // phpcs:ignore
		}
		echo '</div></section>';

		self::open( 'setup' );
		echo '<section class="mc-card"><h2>Business</h2>';
		self::select( 'industry', 'Industry', array_merge( array( '' => 'Choose one…' ), array_map( function ( $p ) { return $p['label']; }, mktgc_presets() ) ) );
		echo '<p class="mc-preset" data-notes="' . esc_attr( wp_json_encode( array_map( function ( $p ) { return $p['note']; }, mktgc_presets() ) ) ) . '"></p>';
		self::text( 'biz_name', 'Business name', '', 'text', get_bloginfo( 'name' ) );
		self::area( 'biz_address', 'Mailing address' );
		self::text( 'biz_email', 'Privacy contact email', 'Shown in the policies.', 'email' );
		self::text( 'biz_phone', 'Phone', '', 'tel' );
		self::text( 'biz_state', 'State' );
		self::text( 'biz_county', 'County', 'Used in the terms for where disputes are handled.', 'text', 'Pima County' );
		echo '</section><section class="mc-card"><h2>Tracking rules</h2><p class="mc-lead">Choosing an industry fills these in. Change them only if you have a reason to.</p>';
		self::select( 'model', 'Before a visitor chooses', array( 'strict' => 'Strict: nothing optional loads', 'measure' => 'Measure: analytics is on until they decline; marketing waits for Allow', 'standard' => 'Standard: all tracking is on until they decline' ), 'Measure and Standard keep more data but leave some legal risk. Let the client decide.' );
		self::check( 'strict_zones', 'Stricter places', 'Use Strict for visitors in California and Europe', 'Judged by the device’s time zone, so travelers and Washington, Oregon and Nevada visitors may get Strict too.' );
		self::select( 'google_mode', 'Google when declined', array( 'basic' => 'Fully blocked', 'advanced' => 'Cookie-free signals, so Google can estimate lost data' ), 'Applies to Measure and Standard sites. Strict always blocks Google.' );
		self::select( 'gpc_scope', 'Global Privacy Control', array( 'all' => 'Turns off all optional tools', 'marketing' => 'Turns off marketing tools' ) );
		self::check( 'no_ads', 'Ad pixels', 'Never load ad pixels or Google ad features' );
		self::check( 'no_replay', 'Session recording', 'Never load session recording (Clarity, Hotjar and similar)' );
		self::area( 'no_replay_paths', 'Pages never recorded', 'One path per line. * matches anything. Only matters if session recording is allowed.', "/contact*\n/services/*" );
		self::check( 'anon_counts', 'Cookie-free totals', 'Count visits by source, page views, calls and forms for every visitor', 'No cookies and no personal data. Includes visitors who declined, so monthly reports are complete.' );
		self::check( 'delay', 'Page speed', 'Wait for the first scroll, tap or 5 seconds before loading trackers', 'Helps speed scores, but very short visits may be missed.' );
		echo '</section>';
		submit_button( 'Save' );
		echo '</form>';
	}

	private static function tab_banner() {
		self::open( 'banner' );
		echo '<section class="mc-card"><h2>Look</h2>';
		self::text( 'accent', 'Brand color', 'Button text switches between white and black so it stays readable.', 'color' );
		self::select( 'layout', 'Position', array( 'card' => 'Wide card, bottom center', 'bar' => 'Full-width bar, bottom', 'corner' => 'Small card, bottom left', 'center' => 'Center of the screen, page dimmed' ) );
		self::select( 'emphasis', 'Buttons', array( 'balanced' => 'Highlight “Allow all” (Decline is outlined, same size)', 'equal' => 'Identical buttons' ), 'Decline is always the same size, on the same screen, and one click.' );
		self::select( 'theme', 'Theme', array( 'light' => 'Light', 'dark' => 'Dark' ) );
		self::text( 'radius', 'Corner roundness', 'In pixels, 0 to 32.', 'number' );
		self::check( 'overlay', 'Dim the page', 'Dim the page until the visitor chooses' );
		self::text( 'logo', 'Logo URL', 'Optional.', 'url' );
		self::select( 'badge', 'Cookie settings link', array( 'auto' => 'Next to the footer’s privacy link, or a small button if there isn’t one', 'badge' => 'Always a small button', 'none' => 'I’ll add it myself' ), 'To add it yourself, link to #cookie-settings or use the [cookie_settings] shortcode.' );
		echo '</section><section class="mc-card"><h2>Wording</h2><p class="mc-lead">Leave blank to use the standard wording. Spanish pages use the Spanish version automatically.</p>';
		$t = MKTGC_Frontend::strings()['en'];
		$m = $t[ mktgc_get( 'model' ) ];
		self::text( 'title', 'Headline', '', 'text', $m['title'] );
		self::area( 'text', 'Text', 'It must match how the site behaves: say if tracking is on by default.', $m['text'] );
		self::text( 'btn_accept', 'Allow button', '', 'text', $t['accept'] );
		self::text( 'btn_reject', 'Decline button', '', 'text', $t['reject'] );
		self::text( 'btn_prefs', 'Choose link', '', 'text', $t['prefs'] );
		echo '</section><section class="mc-card"><h2>Advanced</h2>';
		self::text( 'cookie_days', 'Remember a choice for (days)', '', 'number' );
		self::text( 'cookie_domain', 'Cookie domain', 'Only to share one choice across subdomains.', 'text', '.example.com' );
		self::area( 'custom_css', 'Custom CSS' );
		echo '</section>';
		submit_button( 'Save' );
		echo '</form>';
	}

	/** Unknown hosts that a custom rule already covers. */
	private static function ruled( $unknown ) {
		$out = array();
		foreach ( mktgc_site_vendors() as $v ) {
			if ( ! empty( $v['custom'] ) ) {
				foreach ( $unknown as $h => $p ) {
					if ( false !== stripos( $h, strtok( $v['src'][0], '/' ) ) ) {
						$out[ $h ] = $p;
					}
				}
			}
		}
		return $out;
	}

	private static function tab_trackers( $s ) {
		$scan  = get_option( 'mktgc_scan' );
		$found = (array) get_option( 'mktgc_found', array() );
		$lib   = mktgc_vendor_library();
		$site  = mktgc_site_vendors();
		$cats  = array( 'functional' => 'Videos, maps and chat', 'analytics' => 'Analytics', 'marketing' => 'Marketing', 'never' => 'Never load' );
		echo '<section class="mc-card"><h2>Last scan</h2><p>' . ( $scan ? esc_html( sprintf( '%s, %d pages read.', wp_date( 'F j, Y g:i a', $scan['when'] ), $scan['pages'] ) ) : 'Not scanned yet.' ) . ' The site is scanned again every month.</p>';
		if ( $scan && $scan['errors'] ) {
			echo '<details><summary>' . count( $scan['errors'] ) . ' pages could not be read</summary><p>' . esc_html( implode( ' · ', $scan['errors'] ) ) . '</p></details>';
		}
		echo self::button( 'scan', $scan ? 'Scan again' : 'Scan this site' ) . '</section>'; // phpcs:ignore
		self::open( 'trackers' );
		echo '<section class="mc-card"><h2>Tools found</h2><table class="widefat striped mc-table"><thead><tr><th>Tool</th><th>Found on</th><th>Category</th></tr></thead><tbody>';
		foreach ( $lib as $id => $v ) {
			$sel = '';
			if ( 'necessary' === $v['cat'] ) {
				$sel = ! empty( $v['edge'] ) ? 'Cookie-free. Added by Cloudflare itself; turn it off there if you don’t want it.' : 'Necessary';
			} elseif ( ( ! empty( $v['ads'] ) && $s['no_ads'] ) || ( ! empty( $v['replay'] ) && $s['no_replay'] ) ) {
				$sel = 'Never loads (tracking rules)';
			} else {
				$cur = isset( $s['vendor_cats'][ $id ] ) ? $s['vendor_cats'][ $id ] : 'default';
				$def = 'google' === $v['cat'] ? 'Follows Analytics and Marketing' : $cats[ $v['cat'] ];
				$sel = '<select name="s[vendor_cats][' . esc_attr( $id ) . ']" aria-label="Category for ' . esc_attr( $v['name'] ) . '"><option value="default">' . esc_html( $def ) . ' (default)</option>';
				foreach ( $cats as $c => $l ) {
					$sel .= '<option value="' . $c . '"' . selected( $cur, $c, false ) . '>' . esc_html( $l ) . '</option>';
				}
				$sel .= '</select>';
			}
			if ( isset( $found[ $id ] ) ) {
				echo '<tr><td><strong>' . esc_html( $v['name'] ) . '</strong></td><td>' . esc_html( implode( ', ', $found[ $id ] ) ) . '</td><td>' . $sel . '</td></tr>'; // phpcs:ignore
			} elseif ( isset( $s['vendor_cats'][ $id ] ) ) {
				echo '<input type="hidden" name="s[vendor_cats][' . esc_attr( $id ) . ']" value="' . esc_attr( $s['vendor_cats'][ $id ] ) . '">';
			}
		}
		echo $found ? '' : '<tr><td colspan="3">Nothing yet. Run a scan.</td></tr>';
		echo '</tbody></table></section>';
		$unk = $scan ? array_diff_key( $scan['unknown'], self::ruled( $scan['unknown'] ) ) : array();
		echo '<section class="mc-card"><h2>Not recognized</h2>';
		if ( $unk ) {
			echo '<p class="mc-lead">These outside scripts load without consent. If one tracks visitors, add a rule for it. If it only makes the site work (fonts, forms, scheduling), add it as necessary.</p><ul class="mc-unk">';
			foreach ( $unk as $h => $p ) {
				echo '<li><code>' . esc_html( $h ) . '</code> <span>on ' . esc_html( $p ) . '</span></li>';
			}
			echo '</ul>';
		} else {
			echo '<p>' . ( $scan ? 'Every outside script is accounted for.' : 'Run a scan first.' ) . '</p>';
		}
		self::area( 'custom_rules', 'Your rules', 'One per line: address | category | name | what it does. Categories: necessary, functional, analytics, marketing, never.', 'widget.example.com | functional | Example Scheduler | Lets you book online' );
		self::text( 'alert_email', 'Alert email', 'Gets a message when the monthly scan finds something new.', 'email' );
		echo '</section>';
		submit_button( 'Save' );
		echo '</form>';
	}

	private static function tab_policies( $s ) {
		$gaps = MKTGC_Policy::gaps();
		self::open( 'policies' );
		echo '<section class="mc-card"><h2>Facts the policies need</h2>';
		self::select( 'call_recording', 'Are phone calls recorded?', array( 'unknown' => 'Not confirmed', 'yes' => 'Yes, with a recorded notice', 'no' => 'No' ) );
		if ( 'healthcare' === $s['industry'] ) {
			self::select( 'hipaa', 'HIPAA covered entity?', array( 'unknown' => 'Not confirmed', 'yes' => 'Yes', 'no' => 'No' ), 'Usually yes if they bill Medicare, Medicaid or insurance electronically.' );
			self::text( 'npp_url', 'Notice of Privacy Practices', '', 'url' );
		}
		if ( 'financial' === $s['industry'] ) {
			self::text( 'glba_url', 'Federal (GLBA) privacy notice', '', 'url' );
		}
		self::check( 'sms', 'Text messages', 'The business texts customers' );
		self::check( 'payments', 'Payments', 'Customers can pay on this site' );
		self::check( 'accounts', 'Accounts', 'Customers can sign in on this site' );
		self::check( 'careers', 'Careers', 'People can apply for jobs on this site' );
		echo '</section><section class="mc-card"><h2>Pages in use</h2><p class="mc-lead">The banner links to these. Only published pages can be chosen.</p>';
		self::pages( 'page_cookie', 'Cookie Policy' );
		self::pages( 'page_privacy', 'Privacy Policy' );
		self::pages( 'page_terms', 'Terms of Use' );
		echo '</section>';
		submit_button( 'Save' );
		echo '</form><section class="mc-card"><h2>Create drafts</h2><p class="mc-lead">Each button makes a new draft page from your settings. Your current pages are not changed. Have the client’s attorney review a draft before you publish it.</p>';
		if ( $gaps ) {
			echo '<div class="mc-gaps"><strong>Still missing:</strong> ' . esc_html( implode( ', ', $gaps ) ) . '. Anything missing is left blank or marked [CONFIRM] in the draft.</div>';
		}
		echo '<div class="mc-actions">';
		foreach ( MKTGC_Policy::types() as $k => $t ) {
			echo self::button( "draft-$k", "Draft the $t[0]" ); // phpcs:ignore
		}
		echo '</div></section>';
	}

	private static function tab_records( $s ) {
		$st    = MKTGC_Log::stats();
		$names = array( 'accept' => 'Allowed all', 'decline' => 'Declined', 'custom' => 'Chose some', 'gpc' => 'Privacy signal' );
		$total = array_sum( array_map( function ( $r ) { return (int) $r->n; }, $st['actions'] ) );
		echo '<section class="mc-card"><h2>Choices, last 30 days</h2><dl class="mc-stats">';
		foreach ( $names as $k => $l ) {
			$n = isset( $st['actions'][ $k ] ) ? (int) $st['actions'][ $k ]->n : 0;
			echo '<div><dt>' . esc_html( $l ) . '</dt><dd>' . esc_html( $total ? round( 100 * $n / $total ) . '%' : '–' ) . '</dd><dd class="mc-n">' . esc_html( number_format_i18n( $n ) ) . '</dd></div>';
		}
		echo '</dl></section><section class="mc-card"><h2>Traffic, last 30 days</h2><p class="mc-lead">Every visitor, counted by the site itself without cookies. Includes people who declined.</p>';
		echo MKTGC_Log::traffic_html( MKTGC_Log::traffic( gmdate( 'Y-m-d', time() - 29 * DAY_IN_SECONDS ), gmdate( 'Y-m-d' ) ) ); // phpcs:ignore
		echo '<div class="mc-actions"><a class="button" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=mktgc_export&what=traffic' ), 'mktgc_export' ) ) . '">Download daily traffic (CSV)</a>';
		echo ( mktgc_get( 'report_email' ) ? self::button( 'report', 'Email this summary now' ) : '' ) . '</div>'; // phpcs:ignore
		echo '</section><section class="mc-card" id="feed"><h2>Looker Studio feed</h2>';
		$feed = MKTGC_Log::feed_url();
		if ( $feed ) {
			echo '<p class="mc-lead">In a Google Sheet, put this in cell A1. Then in Looker Studio add the sheet as a data source. It refreshes about once an hour. Daily totals only, no individual visitors. Keep the link private.</p>';
			echo '<p><input type="text" class="large-text code" readonly onclick="this.select()" value="' . esc_attr( '=IMPORTDATA("' . $feed . '")' ) . '"></p>';
			echo '<p class="mc-help">Each row has a “breakdown”: source, location, hour or totals. Filter on it in Looker Studio so visits aren’t counted twice.</p>';
		} else {
			echo '<p class="mc-lead">Daily totals as a link that a Google Sheet can read, for client dashboards in Looker Studio.</p>';
		}
		echo '<div class="mc-actions">' . self::button( 'feed', $feed ? 'Replace the link' : 'Create a feed link', '', $feed ? 'The current link will stop working. Continue?' : '' ) . '</div>'; // phpcs:ignore
		echo '</section><section class="mc-card"><h2>Visitors Analytics can’t see, last 30 days</h2><dl class="mc-stats">';
		foreach ( array( 'view' => 'Page views', 'call' => 'Call taps', 'form' => 'Forms sent' ) as $k => $l ) {
			echo '<div><dt>' . esc_html( $l ) . '</dt><dd>' . esc_html( number_format_i18n( isset( $st['counts'][ $k ] ) ? $st['counts'][ $k ]->n : 0 ) ) . '</dd></div>';
		}
		echo '</dl>';
		if ( $st['pages'] ) {
			echo '<table class="widefat striped mc-table"><thead><tr><th>Page</th><th>Views</th></tr></thead><tbody>';
			foreach ( $st['pages'] as $p ) {
				echo '<tr><td>' . esc_html( $p->path ) . '</td><td>' . esc_html( number_format_i18n( $p->n ) ) . '</td></tr>';
			}
			echo '</tbody></table>';
		}
		echo '</section><section class="mc-card"><h2>Latest records</h2><table class="widefat striped mc-table"><thead><tr><th>When (UTC)</th><th>Choice</th><th>Allowed</th><th>Consent ID</th><th>Banner</th></tr></thead><tbody>';
		foreach ( $st['recent'] as $r ) {
			echo '<tr><td>' . esc_html( $r->created ) . '</td><td>' . esc_html( $names[ $r->action ] . ( $r->changed ? ' (changed)' : '' ) ) . '</td><td>' . esc_html( $r->categories ) . '</td><td><code>' . esc_html( $r->consent_id ) . '</code></td><td><code>' . esc_html( $r->banner ) . '</code></td></tr>';
		}
		echo $st['recent'] ? '' : '<tr><td colspan="5">No records yet.</td></tr>';
		$x = function ( $w ) { return wp_nonce_url( admin_url( "admin-post.php?action=mktgc_export&what=$w" ), 'mktgc_export' ); };
		echo '</tbody></table><div class="mc-actions"><a class="button" href="' . esc_url( $x( 'consents' ) ) . '">Download all records (CSV)</a><a class="button" href="' . esc_url( $x( 'settings' ) ) . '">Download settings and banner history</a>';
		echo self::button( 'reask', 'Ask every visitor again', '', 'Every visitor will see the banner again, including people who already chose. Continue?' ) . '</div></section>'; // phpcs:ignore
		self::open( 'records' );
		echo '<section class="mc-card"><h2>Keeping records and updates</h2>';
		self::text( 'keep_months', 'Keep records for (months)', 'Older records are deleted daily.', 'number' );
		self::text( 'report_email', 'Monthly summary to', 'Sent on the 1st for the month before. Separate addresses with commas.', 'text', 'you@agency.com, owner@client.com' );
		self::select( 'update_ring', 'Plugin updates', array( 'stable' => 'Install 48 hours after a release', 'early' => 'Install right away (test sites)' ) );
		echo '</section>';
		submit_button( 'Save' );
		echo '</form>';
	}
}
