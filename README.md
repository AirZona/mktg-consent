# MKTG Consent

Self-hosted cookie consent for WordPress: banner, tracker blocking, consent records, policy drafts. No subscription.

## Set up a site
1. Install and activate. Nothing changes for visitors until you go live.
2. **Settings > Consent > Setup:** choose the industry, fill in the business details, save, and scan.
3. **Trackers:** give every unrecognized tool a category.
4. **Policies:** create the drafts, settle every [CONFIRM], have the client's attorney review them, publish, and choose the pages.
5. Turn on preview, check the site, then go live.

## Modes
- **Strict:** nothing optional loads until the visitor allows it. Default for healthcare, financial and legal.
- **Measure:** analytics is on until the visitor declines; marketing (ad pixels, call tracking) waits for Allow. Default for local businesses. California and Europe (by device time zone) still get Strict.
- **Standard:** all tracking is on until the visitor declines. Same California and Europe rule.

## Traffic totals and monthly summary

The site counts every visitor itself, with no cookies, nothing stored in the browser and no identifier: visits by source (campaign tags, ad click markers, referring site), by place (country, state, city from Cloudflare's location headers; the IP is never stored) and by hour, plus page views, call taps and forms. Source, place and hour are counted separately so no row describes one person.

City and state need Cloudflare's "Add visitor location headers" managed transform (Rules > Transform Rules > Managed Transforms). Country works on any Cloudflare site. Visitors who decline are included. Settings > Consent > Records shows the last 30 days and a daily CSV. Put addresses in "Monthly summary to" and a summary email goes out on the 1st for the month before.

The Records tab has a Looker Studio feed: a private link a Google Sheet reads with IMPORTDATA.

These totals are never sent to Google Analytics or anyone else. Sending decliners' visits to another company would break the promise the banner and policies make.

## Release an update
1. Change `Version:` and `MKTGC_VERSION` in `mktg-consent.php`.
2. Run the tests.
3. Publish a GitHub release tagged with that version, such as `v1.0.1`.

Sites set to "early" install it on their next check. The rest install it 48 hours after they first see it. To stop a bad release, delete it within that window.

Sites check https://github.com/AirZona/mktg-consent for releases. A site can point elsewhere by defining `MKTGC_UPDATE_REPO` in wp-config.php.

## Tests
Needs Docker, Node and Chrome. `docker-compose -f tests/docker-compose.yml up -d`, then `node tests/admin.mjs` and `node tests/run.mjs`, one after the other (they share the test site's settings).

## Limits
- Trackers baked into a combined or bundled JavaScript file are only caught if they load from a listed address.
- Scripts Cloudflare adds at its edge (Web Analytics, Zaraz) must be turned off in Cloudflare.
- The scanner reads page code; it doesn't run it. Check a new site once in a browser's network panel.
- The policy drafts are a starting point for an attorney, not legal advice.

## Credits
[vanilla-cookieconsent](https://github.com/orestbida/cookieconsent) and [Plugin Update Checker](https://github.com/YahnisElsts/plugin-update-checker), both MIT.
