<?php
/**
 * Tracker library. Add a tool here once, release, and every site knows how to block and disclose it.
 *
 * src    : substrings matched against script / iframe / image URLs (PHP and browser)
 * inline : substrings matched against inline <script> contents
 * cat    : necessary | functional | analytics | marketing | google (google = loads if analytics OR marketing is allowed)
 * show   : category shown to visitors, when it differs from cat
 * cookies: name (a trailing * is a wildcard) => array( purpose, duration )
 */
defined( 'ABSPATH' ) || exit;

function mktgc_vendor_library() {
	static $v = null;
	if ( null !== $v ) {
		return $v;
	}
	$v = array(
		// --- Google -----------------------------------------------------------------------------------------
		'gtm'          => array( 'name' => 'Google Tag Manager', 'company' => 'Google LLC', 'cat' => 'google', 'show' => 'analytics',
			'src' => array( 'googletagmanager.com/gtm.js', 'googletagmanager.com/ns.html' ), 'inline' => array( 'googletagmanager.com/gtm.js', 'gtm.start' ),
			'purpose' => 'Loads and manages the other measurement tools listed here.', 'privacy' => 'https://policies.google.com/privacy', 'cookies' => array() ),
		'ga4'          => array( 'name' => 'Google Analytics', 'company' => 'Google LLC', 'cat' => 'google', 'show' => 'analytics',
			'src' => array( 'googletagmanager.com/gtag/js', 'google-analytics.com/' ), 'inline' => array( "gtag('config'", 'gtag("config"', "gtag( 'config'", "gtag('js'", 'gtag("js"', 'google-analytics.com/', "ga('create'" ),
			'purpose' => 'Measures how visitors find and use this site: pages viewed, time on site, approximate location, device and browser type.', 'privacy' => 'https://policies.google.com/technologies/partner-sites',
			'cookies' => array( '_ga' => array( 'Tells visitors apart', '2 years' ), '_ga_*' => array( 'Keeps track of a visit', '2 years' ), '_gid' => array( 'Tells visitors apart', '24 hours' ), '_gat*' => array( 'Limits how often data is sent', '1 minute' ) ) ),
		'google_ads'   => array( 'name' => 'Google Ads', 'company' => 'Google LLC', 'cat' => 'marketing', 'ads' => true,
			'src' => array( 'googleadservices.com', 'googlesyndication.com', 'doubleclick.net' ), 'inline' => array( 'googleadservices.com', 'google_conversion_id' ),
			'purpose' => 'Measures which ads lead to calls and inquiries, and can show our ads to people who have visited this site.', 'privacy' => 'https://policies.google.com/technologies/ads',
			'cookies' => array( '_gcl_*' => array( 'Links an ad click to a later inquiry', '90 days' ), 'IDE' => array( 'Ad measurement and personalization (doubleclick.net)', '13 months' ), 'test_cookie' => array( 'Checks whether cookies work (doubleclick.net)', '15 minutes' ) ) ),
		// --- Session recording --------------------------------------------------------------------------------
		'clarity'      => array( 'name' => 'Microsoft Clarity', 'company' => 'Microsoft Corporation', 'cat' => 'analytics', 'replay' => true,
			'src' => array( 'clarity.ms' ), 'inline' => array( 'clarity.ms/tag' ),
			'purpose' => 'Records how visitors move through pages (clicks, scrolling, mouse movement) so we can improve the design.', 'privacy' => 'https://privacy.microsoft.com/privacystatement',
			'cookies' => array( '_clck' => array( 'Recognizes a returning visitor', '1 year' ), '_clsk' => array( 'Joins page views into one recording', '1 day' ) ) ),
		'hotjar'       => array( 'name' => 'Hotjar', 'company' => 'Hotjar Ltd. (Contentsquare)', 'cat' => 'analytics', 'replay' => true,
			'src' => array( 'hotjar.com', 'hotjar.io', 'contentsquare.net' ), 'inline' => array( 'static.hotjar.com', '_hjSettings' ),
			'purpose' => 'Records how visitors move through pages (clicks, scrolling, mouse movement) and can show short surveys.', 'privacy' => 'https://www.hotjar.com/legal/policies/privacy/',
			'cookies' => array( '_hj*' => array( 'Recognizes a visitor and a visit', 'Up to 1 year' ) ) ),
		'fullstory'    => array( 'name' => 'FullStory', 'company' => 'FullStory, Inc.', 'cat' => 'analytics', 'replay' => true, 'src' => array( 'fullstory.com' ), 'inline' => array( '_fs_org' ),
			'purpose' => 'Records how visitors move through pages so we can improve the design.', 'privacy' => 'https://www.fullstory.com/legal/privacy-policy/', 'cookies' => array( 'fs_*' => array( 'Recognizes a visitor', '1 year' ) ) ),
		'luckyorange'  => array( 'name' => 'Lucky Orange', 'company' => 'Lucky Orange LLC', 'cat' => 'analytics', 'replay' => true, 'src' => array( 'luckyorange.com', 'luckyorange.net' ), 'inline' => array( 'luckyorange.com' ),
			'purpose' => 'Records how visitors move through pages so we can improve the design.', 'privacy' => 'https://www.luckyorange.com/privacy.php', 'cookies' => array( '_lo_*' => array( 'Recognizes a visitor', 'Up to 2 years' ) ) ),
		// --- Call tracking ------------------------------------------------------------------------------------
		'callrail'     => array( 'name' => 'CallRail', 'company' => 'CallRail, Inc.', 'cat' => 'marketing', 'calls' => true,
			'src' => array( 'callrail.com' ), 'inline' => array( 'cdn.callrail.com', 'CallTrk' ),
			'purpose' => 'Shows a tracking phone number so we know which ad or page led to a call.', 'privacy' => 'https://www.callrail.com/privacy',
			'cookies' => array( 'calltrk*' => array( 'Remembers how you found this site and which number to show', 'Up to 1 year' ), 'cr_*' => array( 'Call tracking session', 'Up to 1 year' ) ) ),
		'ctm'          => array( 'name' => 'CallTrackingMetrics', 'company' => 'CallTrackingMetrics, LLC', 'cat' => 'marketing', 'calls' => true, 'src' => array( 'tctm.co' ), 'inline' => array( 'tctm.co' ),
			'purpose' => 'Shows a tracking phone number so we know which ad or page led to a call.', 'privacy' => 'https://www.calltrackingmetrics.com/legal/privacy/', 'cookies' => array( '__ctmid' => array( 'Links a visit to a call', 'Up to 1 year' ) ) ),
		// --- Advertising pixels -------------------------------------------------------------------------------
		'meta'         => array( 'name' => 'Meta Pixel (Facebook and Instagram)', 'company' => 'Meta Platforms, Inc.', 'cat' => 'marketing', 'ads' => true,
			'src' => array( 'connect.facebook.net', 'facebook.com/tr' ), 'inline' => array( 'connect.facebook.net', "fbq('", 'fbq("' ),
			'purpose' => 'Measures our Facebook and Instagram ads and can show our ads to people who have visited this site.', 'privacy' => 'https://www.facebook.com/privacy/policy/',
			'cookies' => array( '_fbp' => array( 'Links a visit to ad results', '90 days' ), '_fbc' => array( 'Remembers an ad click', '90 days' ) ) ),
		'bing_uet'     => array( 'name' => 'Microsoft Advertising', 'company' => 'Microsoft Corporation', 'cat' => 'marketing', 'ads' => true, 'src' => array( 'bat.bing.com', 'bat.bing.net' ), 'inline' => array( 'bat.bing.com' ),
			'purpose' => 'Measures our Bing ads.', 'privacy' => 'https://privacy.microsoft.com/privacystatement', 'cookies' => array( '_uetsid' => array( 'Keeps track of a visit', '1 day' ), '_uetvid' => array( 'Recognizes a returning visitor', '13 months' ) ) ),
		'nextdoor'     => array( 'name' => 'Nextdoor Ads', 'company' => 'Nextdoor Holdings, Inc.', 'cat' => 'marketing', 'ads' => true, 'src' => array( 'ads.nextdoor.com' ), 'inline' => array( 'ads.nextdoor.com', "ndp('" ),
			'purpose' => 'Measures our Nextdoor ads.', 'privacy' => 'https://help.nextdoor.com/s/article/Privacy-Policy', 'cookies' => array() ),
		'tiktok'       => array( 'name' => 'TikTok Pixel', 'company' => 'TikTok Inc.', 'cat' => 'marketing', 'ads' => true, 'src' => array( 'analytics.tiktok.com' ), 'inline' => array( 'analytics.tiktok.com' ),
			'purpose' => 'Measures our TikTok ads.', 'privacy' => 'https://www.tiktok.com/legal/privacy-policy', 'cookies' => array( '_ttp' => array( 'Links a visit to ad results', '13 months' ), '_tt_*' => array( 'Checks whether cookies work', '13 months' ) ) ),
		'linkedin'     => array( 'name' => 'LinkedIn Insight Tag', 'company' => 'LinkedIn Corporation', 'cat' => 'marketing', 'ads' => true, 'src' => array( 'snap.licdn.com', 'px.ads.linkedin.com' ), 'inline' => array( '_linkedin_partner_id', 'snap.licdn.com' ),
			'purpose' => 'Measures our LinkedIn ads.', 'privacy' => 'https://www.linkedin.com/legal/privacy-policy', 'cookies' => array( 'li_*' => array( 'Links a visit to ad results', 'Up to 30 days' ) ) ),
		'pinterest'    => array( 'name' => 'Pinterest Tag', 'company' => 'Pinterest, Inc.', 'cat' => 'marketing', 'ads' => true, 'src' => array( 's.pinimg.com/ct', 'ct.pinterest.com' ), 'inline' => array( 's.pinimg.com/ct' ),
			'purpose' => 'Measures our Pinterest ads.', 'privacy' => 'https://policy.pinterest.com/privacy-policy', 'cookies' => array( '_pin_unauth' => array( 'Links a visit to ad results', '1 year' ) ) ),
		'reddit'       => array( 'name' => 'Reddit Pixel', 'company' => 'Reddit, Inc.', 'cat' => 'marketing', 'ads' => true, 'src' => array( 'redditstatic.com/ads' ), 'inline' => array( 'redditstatic.com/ads' ),
			'purpose' => 'Measures our Reddit ads.', 'privacy' => 'https://www.reddit.com/policies/privacy-policy', 'cookies' => array( '_rdt_uuid' => array( 'Links a visit to ad results', '90 days' ) ) ),
		'x_ads'        => array( 'name' => 'X (Twitter) Pixel', 'company' => 'X Corp.', 'cat' => 'marketing', 'ads' => true, 'src' => array( 'static.ads-twitter.com' ), 'inline' => array( 'static.ads-twitter.com' ),
			'purpose' => 'Measures our ads on X.', 'privacy' => 'https://x.com/en/privacy', 'cookies' => array() ),
		'hubspot'      => array( 'name' => 'HubSpot', 'company' => 'HubSpot, Inc.', 'cat' => 'marketing', 'src' => array( 'js.hs-scripts.com', 'js.hs-analytics.net', 'js.hsadspixel.net', 'js.usemessages.com' ), 'inline' => array( 'js.hs-scripts.com' ),
			'purpose' => 'Connects site visits to inquiries in our customer database.', 'privacy' => 'https://legal.hubspot.com/privacy-policy', 'cookies' => array( '__hs*' => array( 'Keeps track of a visit', 'Up to 6 months' ), 'hubspotutk' => array( 'Recognizes a returning visitor', '6 months' ) ) ),
		'mailchimp'    => array( 'name' => 'Mailchimp', 'company' => 'Intuit Inc.', 'cat' => 'marketing', 'src' => array( 'chimpstatic.com' ), 'inline' => array( 'chimpstatic.com' ),
			'purpose' => 'Shows email sign-up forms and measures email campaigns.', 'privacy' => 'https://www.intuit.com/privacy/statement/', 'cookies' => array( '_mcid' => array( 'Recognizes a visitor', '1 year' ) ) ),
		// --- Other analytics ----------------------------------------------------------------------------------
		'wpstats'      => array( 'name' => 'Jetpack Stats', 'company' => 'Automattic Inc.', 'cat' => 'analytics', 'src' => array( 'stats.wp.com' ), 'inline' => array( '_stq.push' ),
			'purpose' => 'Counts page views.', 'privacy' => 'https://automattic.com/privacy/', 'cookies' => array() ),
		// --- Chat and embeds ----------------------------------------------------------------------------------
		'podium'       => array( 'name' => 'Podium chat', 'company' => 'Podium Corporation, Inc.', 'cat' => 'functional', 'chat' => true, 'src' => array( 'podium.com' ), 'inline' => array( 'connect.podium.com' ),
			'purpose' => 'Runs the chat box on this site.', 'privacy' => 'https://www.podium.com/privacy', 'cookies' => array() ),
		'leadconnector' => array( 'name' => 'LeadConnector chat', 'company' => 'HighLevel Inc.', 'cat' => 'functional', 'chat' => true, 'src' => array( 'widgets.leadconnectorhq.com' ), 'inline' => array( 'widgets.leadconnectorhq.com' ),
			'purpose' => 'Runs the chat box on this site.', 'privacy' => 'https://www.gohighlevel.com/privacy-policy', 'cookies' => array() ),
		'tawk'         => array( 'name' => 'tawk.to chat', 'company' => 'tawk.to inc.', 'cat' => 'functional', 'chat' => true, 'src' => array( 'embed.tawk.to' ), 'inline' => array( 'embed.tawk.to' ),
			'purpose' => 'Runs the chat box on this site.', 'privacy' => 'https://www.tawk.to/privacy-policy/', 'cookies' => array( 'twk_*' => array( 'Remembers your chat', 'Up to 6 months' ) ) ),
		'intercom'     => array( 'name' => 'Intercom chat', 'company' => 'Intercom, Inc.', 'cat' => 'functional', 'chat' => true, 'src' => array( 'widget.intercom.io' ), 'inline' => array( 'widget.intercom.io' ),
			'purpose' => 'Runs the chat box on this site.', 'privacy' => 'https://www.intercom.com/legal/privacy', 'cookies' => array( 'intercom-*' => array( 'Remembers your chat', 'Up to 9 months' ) ) ),
		'youtube'      => array( 'name' => 'YouTube', 'company' => 'Google LLC', 'cat' => 'functional', 'embed' => 'video', 'src' => array( 'youtube.com/embed', 'youtube-nocookie.com/embed', 'youtube.com/iframe_api', 'youtube.com/player_api' ), 'inline' => array(),
			'purpose' => 'Plays videos on this site.', 'privacy' => 'https://policies.google.com/privacy', 'cookies' => array( 'VISITOR_INFO1_LIVE' => array( 'Video playback preferences (youtube.com)', '6 months' ), 'YSC' => array( 'Video view statistics (youtube.com)', 'Session' ) ) ),
		'vimeo'        => array( 'name' => 'Vimeo', 'company' => 'Vimeo.com, Inc.', 'cat' => 'functional', 'embed' => 'video', 'src' => array( 'player.vimeo.com' ), 'inline' => array(),
			'purpose' => 'Plays videos on this site.', 'privacy' => 'https://vimeo.com/privacy', 'cookies' => array( 'vuid' => array( 'Video view statistics (vimeo.com)', '2 years' ) ) ),
		'gmaps'        => array( 'name' => 'Google Maps', 'company' => 'Google LLC', 'cat' => 'functional', 'embed' => 'map', 'src' => array( 'google.com/maps', 'maps.google.com', 'maps.googleapis.com' ), 'inline' => array(),
			'purpose' => 'Shows a map.', 'privacy' => 'https://policies.google.com/privacy', 'cookies' => array( 'NID' => array( 'Map preferences (google.com)', '6 months' ) ) ),
		// --- Never blocked; listed so the policy is complete ----------------------------------------------------
		'recaptcha'    => array( 'name' => 'Google reCAPTCHA', 'company' => 'Google LLC', 'cat' => 'necessary', 'src' => array( 'google.com/recaptcha', 'gstatic.com/recaptcha', 'recaptcha.net' ), 'inline' => array(),
			'purpose' => 'Protects our forms from spam and bots.', 'privacy' => 'https://policies.google.com/privacy', 'cookies' => array( '_GRECAPTCHA' => array( 'Tells people and bots apart', '6 months' ) ) ),
		'turnstile'    => array( 'name' => 'Cloudflare Turnstile', 'company' => 'Cloudflare, Inc.', 'cat' => 'necessary', 'src' => array( 'challenges.cloudflare.com' ), 'inline' => array(),
			'purpose' => 'Protects our forms from spam and bots.', 'privacy' => 'https://www.cloudflare.com/privacypolicy/', 'cookies' => array() ),
		'cloudflare'   => array( 'name' => 'Cloudflare', 'company' => 'Cloudflare, Inc.', 'cat' => 'necessary', 'src' => array(), 'inline' => array(),
			'purpose' => 'Delivers this site quickly and protects it from attacks.', 'privacy' => 'https://www.cloudflare.com/privacypolicy/', 'cookies' => array( '__cf_bm' => array( 'Tells people and bots apart', '30 minutes' ), 'cf_clearance' => array( 'Remembers a passed security check', 'Up to 1 year' ) ) ),
		'cf_insights'  => array( 'name' => 'Cloudflare Web Analytics', 'company' => 'Cloudflare, Inc.', 'cat' => 'necessary', 'edge' => true, 'src' => array( 'static.cloudflareinsights.com' ), 'inline' => array(),
			'purpose' => 'Counts page views and measures page speed without cookies.', 'privacy' => 'https://www.cloudflare.com/privacypolicy/', 'cookies' => array() ),
		'stripe'       => array( 'name' => 'Stripe', 'company' => 'Stripe, Inc.', 'cat' => 'necessary', 'src' => array( 'js.stripe.com' ), 'inline' => array(),
			'purpose' => 'Processes payments and prevents fraud.', 'privacy' => 'https://stripe.com/privacy', 'cookies' => array( '__stripe_*' => array( 'Prevents payment fraud', 'Up to 1 year' ) ) ),
	);
	$v = apply_filters( 'mktgc_vendors', $v );
	return $v;
}

/** Library + this site's custom rules, with the site's category choices applied. */
function mktgc_site_vendors() {
	$out = array();
	$ov  = (array) mktgc_get( 'vendor_cats' );
	foreach ( mktgc_vendor_library() as $id => $v ) {
		if ( ! empty( $ov[ $id ] ) && 'default' !== $ov[ $id ] && 'necessary' !== $v['cat'] ) {
			$v['cat'] = $ov[ $id ];
			unset( $v['show'] );
		}
		if ( ! empty( $v['ads'] ) && mktgc_get( 'no_ads' ) && 'necessary' !== $v['cat'] ) {
			$v['cat'] = 'never';
		}
		if ( ! empty( $v['replay'] ) && mktgc_get( 'no_replay' ) ) {
			$v['cat'] = 'never';
		}
		$out[ $id ] = $v;
	}
	foreach ( preg_split( '/\R/', (string) mktgc_get( 'custom_rules' ) ) as $line ) {
		$p = array_map( 'trim', explode( '|', $line ) );
		if ( count( $p ) < 2 || strlen( $p[0] ) < 4 || ! in_array( $p[1], array( 'necessary', 'functional', 'analytics', 'marketing', 'never' ), true ) ) {
			continue;
		}
		$out[ 'custom_' . md5( $p[0] ) ] = array( 'name' => empty( $p[2] ) ? $p[0] : $p[2], 'company' => '', 'cat' => $p[1], 'src' => array( $p[0] ), 'inline' => array( $p[0] ),
			'purpose' => isset( $p[3] ) ? $p[3] : '', 'privacy' => '', 'cookies' => array(), 'custom' => true );
	}
	return $out;
}
