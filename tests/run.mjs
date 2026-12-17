// Loads the test site in real Chrome and checks which trackers were contacted in each situation.
import puppeteer from 'puppeteer-core';
import { execFileSync } from 'node:child_process';
import { mkdirSync } from 'node:fs';
const BASE = 'http://localhost:8099', dir = new URL('.', import.meta.url).pathname, shots = dir + 'shots/'; mkdirSync(shots, { recursive: true });
const wp = (...a) => execFileSync('docker-compose', ['-f', dir + 'docker-compose.yml', 'run', '--rm', '-T', 'cli', 'wp', ...a], { encoding: 'utf8', stdio: ['ignore', 'pipe', 'ignore'] });
const settings = o => wp('eval', `mktgc_save(mktgc_sanitize(json_decode(base64_decode('${Buffer.from(JSON.stringify(o)).toString('base64')}'),true),array_merge(mktgc_defaults(),array('status'=>'live'))));`);
const PRE = JSON.parse(wp('eval', 'echo json_encode(array_map(function($p){return $p["set"];},mktgc_presets()));'));
const STUB = {
  'googletagmanager.com/gtm.js': `(function(){['https://js.callrail.com/group/2/swap.js','https://static.hotjar.com/c/hotjar-1.js','https://googleads.g.doubleclick.net/pagead/viewthroughconversion/1/?x'].forEach(function(u,i){var s=document.createElement('script');if(i==1){s.setAttribute('src',u)}else{s.src=u}document.head.appendChild(s)})})();fetch('https://pagead2.googlesyndication.com/ccm/f');navigator.sendBeacon('https://pagead2.googlesyndication.com/ccm/b');new Image().src='https://pagead2.googlesyndication.com/ccm/i';var x=new XMLHttpRequest();x.open('GET','https://pagead2.googlesyndication.com/ccm/x');x.send();fetch('https://www.google-analytics.com/g/collect');document.cookie='_ga=GA1.1.1;path=/';document.cookie='_ga_TEST=1;path=/'`,
  'fbevents.js': `document.cookie='_fbp=1;path=/'`, 'cdn.callrail.com': `document.cookie='calltrk_session=1;path=/';localStorage.setItem('calltrk_x','1')`,
};
const browser = await puppeteer.launch({ executablePath: '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome', headless: true, args: ['--disable-blink-features=AutomationControlled', '--no-first-run'] });
let fails = 0;
const ok = (name, cond, info = '') => { if (!cond) fails++; console.log((cond ? '  ok   ' : '  FAIL ') + name + (cond ? '' : '  → ' + info)); };
async function visit({ tz = 'America/Phoenix', gpc = false, w = 1280, h = 860, mobile = false, path = '/' } = {}) {
  const ctx = await browser.createBrowserContext(), page = await ctx.newPage(), hits = [], errors = [], posts = [];
  await page.setUserAgent({ userAgent: 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 Chrome/143.0 Safari/537.36' });
  await page.setViewport({ width: w, height: h, isMobile: mobile, hasTouch: mobile, deviceScaleFactor: mobile ? 2 : 1 });
  await page.emulateTimezone(tz);
  if (gpc) await page.evaluateOnNewDocument(() => Object.defineProperty(Navigator.prototype, 'globalPrivacyControl', { get: () => true }));
  page.on('pageerror', e => errors.push(String(e)));
  await page.setRequestInterception(true);
  page.on('request', r => {
    const u = r.url();
    if (u.startsWith(BASE) || u.startsWith('data:') || u.startsWith('about:')) { if (r.method() === 'POST') posts.push(u.split('/v1/')[1] + ' ' + r.postData()); return r.continue(); }
    hits.push(u.replace(/^https?:\/\//, '').split('?')[0]);
    const k = Object.keys(STUB).find(k => u.includes(k));
    r.respond({ status: 200, contentType: r.resourceType() === 'document' ? 'text/html' : 'text/javascript', body: k ? STUB[k] : '' });
  });
  const go = async () => { await page.goto(BASE + path, { waitUntil: 'networkidle0' }); };
  await go();
  return { page, hits, errors, posts, go, close: () => ctx.close(),
    has: s => hits.some(h => h.includes(s)), trackers: () => [...new Set(hits)].filter(h => !h.includes('unknown-widget')),
    click: async role => { await page.click(`#cc-main .cm [data-role="${role}"]`); await page.waitForNetworkIdle({ idleTime: 700 }); },
    banner: () => page.evaluate(() => document.documentElement.classList.contains('show--consent')),
    consent: () => page.evaluate(() => dataLayer.filter(x => x[0] === 'consent').map(x => [x[1], x[2].analytics_storage, x[2].ad_storage].join(' '))) };
}
const TRK = ['googletagmanager.com/gtm.js', 'gtag/js', 'clarity.ms', 'connect.facebook.net', 'cdn.callrail.com', 'js.callrail.com', 'hotjar.com', 'youtube.com/embed', 'doubleclick.net', 'googlesyndication.com/ccm/f', 'googlesyndication.com/ccm/b', 'googlesyndication.com/ccm/i', 'googlesyndication.com/ccm/x'];

async function suite(label) {
  console.log(`\n=== ${label} ===`);
  settings({ ...PRE.legal, no_replay: 0, biz_name: 'Test Co' });
  let v;
  console.log('Strict, no choice yet');
  v = await visit(); ok('banner shows', await v.banner()); ok('no tracker contacted', v.trackers().length === 0, v.trackers().join(' '));
  ok('site scripts still run', await v.page.evaluate(() => window.__siteScript === 1)); ok('unknown script not blocked', v.has('unknown-widget'));
  ok('consent default denied', (await v.consent())[0] === 'default denied denied', JSON.stringify(await v.consent()));
  ok('video panel shown', await v.page.$('.mktgc-embed') !== null); ok('footer link added', await v.page.$eval('footer a[href="#cookie-settings"]', a => a.textContent) === 'Cookie settings');
  ok('cookie-free count sent', v.posts.some(p => p.startsWith('count') && p.includes('"view"')), v.posts.join()); ok('no JS errors', !v.errors.length, v.errors.join());
  await v.click('necessary'); ok('Decline: still nothing', v.trackers().length === 0, v.trackers().join(' ')); ok('Decline recorded', v.posts.some(p => p.includes('"decline"')));
  await v.go(); ok('Decline remembered, no banner', !(await v.banner()) && v.trackers().length === 0, v.trackers().join(' ')); await v.close();
  v = await visit(); await v.page.click('.mktgc-embed button'); await v.page.waitForNetworkIdle(); ok('"Load it" loads only the video', v.trackers().length === 1 && v.has('youtube'), v.trackers().join(' ')); await v.close();
  console.log('Strict, Allow all');
  v = await visit(); await v.click('all'); for (const t of TRK) ok('loads ' + t, v.has(t)); ok('consent update granted', (await v.consent()).includes('update granted granted'), JSON.stringify(await v.consent()));
  ok('inline code intact (UTF-8)', (await v.page.evaluate(() => window.__order || '')).includes('ga é ✓'));
  v.hits.length = 0; await v.go(); ok('still allowed on the next page, no banner', v.has('gtm.js') && v.has('cdn.callrail.com') && !(await v.banner()));
  console.log('Withdrawing'); ok('cookies present before', (await v.page.cookies()).some(c => c.name === '_ga'));
  await v.page.click('footer a[href="#cookie-settings"]'); await new Promise(r => setTimeout(r, 500)); v.hits.length = 0;
  await Promise.all([v.page.waitForNavigation({ waitUntil: 'networkidle0' }), v.page.click('#cc-main .pm [data-role="necessary"]')]);
  ok('page reloaded with nothing running', v.trackers().length === 0, v.trackers().join(' ')); const left = (await v.page.cookies()).map(c => c.name).filter(n => /^_ga|_fbp|calltrk/.test(n)); ok('tracker cookies deleted', !left.length, left.join());
  ok('tracker localStorage deleted', await v.page.evaluate(() => localStorage.getItem('calltrk_x') === null)); await v.close();
  console.log('Strict + Global Privacy Control');
  v = await visit({ gpc: true }); ok('no banner, nothing loads', !(await v.banner()) && v.trackers().length === 0, v.trackers().join(' ')); ok('recorded as gpc', v.posts.some(p => p.includes('"gpc"') && p.startsWith('consent')), v.posts.join()); ok('notice shown', await v.page.$('.mktgc-toast') !== null); await v.close();
  console.log('Healthcare, Allow all');
  settings({ ...PRE.healthcare, biz_name: 'Test Co' }); v = await visit(); await v.click('all');
  for (const t of ['gtm.js', 'cdn.callrail.com', 'js.callrail.com']) ok('loads ' + t, v.has(t)); ok('Analytics itself still reports', v.has('google-analytics.com/g/collect')); for (const t of ['clarity.ms', 'hotjar.com', 'facebook', 'doubleclick', 'googlesyndication']) ok('never loads ' + t, !v.has(t));
  ok('ad signals stay denied', (await v.consent()).includes('update granted denied'), JSON.stringify(await v.consent())); await v.close();
  console.log('Measure (local business default)');
  settings({ ...PRE.small_business, biz_name: 'Test Co' });
  v = await visit(); ok('banner shows, analytics on before a choice', (await v.banner()) && v.has('gtm.js') && v.has('google-analytics.com/g/collect'), v.trackers().join(' '));
  ok('marketing waits: no CallRail, Facebook or ad calls', !v.has('callrail') && !v.has('facebook') && !v.has('doubleclick') && !v.has('googlesyndication'), v.trackers().join(' '));
  ok('consent default: analytics granted, ads denied', (await v.consent())[0] === 'default granted denied', JSON.stringify(await v.consent()));
  ok('Measure wording shown', (await v.page.$eval('#cc-main .cm__title', e => e.textContent)).includes('measure visits'));
  await v.click('all'); ok('Allow all then loads marketing', v.has('cdn.callrail.com') && v.has('connect.facebook.net'), v.trackers().join(' ')); ok('recorded as measure', v.posts.some(p => p.startsWith('consent') && p.includes('"measure"')), v.posts.join()); await v.close();
  v = await visit(); v.hits.length = 0; await Promise.all([v.page.waitForNavigation({ waitUntil: 'networkidle0' }), v.page.click('#cc-main .cm [data-role="necessary"]')]);
  ok('Decline: analytics cookies gone, only cookie-free Google', v.trackers().every(x => /googletagmanager\.com|google-analytics\.com/.test(x)) && (await v.consent())[0] === 'default denied denied', v.trackers().join(' ') + JSON.stringify(await v.consent())); await v.close();
  console.log('Standard');
  settings({ ...PRE.small_business, model: 'standard', biz_name: 'Test Co' });
  v = await visit(); ok('Arizona visitor: banner + tracking on', (await v.banner()) && TRK.every(t => v.has(t)), TRK.filter(t => !v.has(t)).join()); ok('consent default granted', (await v.consent())[0] === 'default granted granted'); v.hits.length = 0;
  await Promise.all([v.page.waitForNavigation({ waitUntil: 'networkidle0' }), v.page.click('#cc-main .cm [data-role="necessary"]')]);
  const t = v.trackers(); ok('Decline: only cookie-free Google left', t.length > 0 && t.every(x => /googletagmanager\.com|google-analytics\.com/.test(x)), t.join(' ')); ok('consent denied after decline', (await v.consent())[0] === 'default denied denied', JSON.stringify(await v.consent())); await v.close();
  v = await visit({ path: '/?utm_source=Google&utm_medium=cpc&utm_campaign=Spring+Promo' }); ok('visit source sent with the page view', v.posts.some(p => p.startsWith('count') && p.includes('"src"') && p.includes('Spring')), v.posts.join()); await v.close();
  for (const tz of ['America/Los_Angeles', 'Europe/Berlin']) { v = await visit({ tz }); ok(tz + ': nothing before a choice', v.trackers().length === 0, v.trackers().join(' ')); await v.close(); }
  v = await visit({ gpc: true }); ok('GPC: marketing off, analytics on', v.has('gtm.js') && !v.has('callrail') && !v.has('facebook') && !v.has('doubleclick'), v.trackers().join(' ')); await v.close();
}
const only = process.argv[2] === 'shots';
if (!only) {
await suite('Plugin alone');
wp('eval', `copy('/var/www/html/wp-content/plugins/mktg-consent/tests/fixtures/cih-performance.php', WPMU_PLUGIN_DIR.'/cih-performance.php');`);
await suite('With a script-delaying speed plugin');
wp('eval', `unlink(WPMU_PLUGIN_DIR.'/cih-performance.php');`);
console.log('\n=== Off and preview ===');
settings({ ...PRE.legal, status: 'preview' }); const v = await visit({ path: '/?consent_preview=1' }); ok('preview URL does nothing for the public', !(await v.page.evaluate(() => !!window.mktgConsent)) && v.has('gtm.js')); await v.close();

}
// Screens
const look = { ...PRE.small_business, accent: '#2f6f3e', biz_name: 'Test Co' };
for (const [n, s, o] of [['card', look, {}], ['card-mobile', look, { w: 390, h: 844, mobile: true }], ['card-equal', { ...PRE.healthcare, accent: '#433a5e', biz_name: 'Test Co' }, {}], ['corner', { ...look, layout: 'corner' }, {}], ['center', { ...look, layout: 'center' }, {}], ['bar', { ...look, layout: 'bar' }, {}], ['dark', { ...look, theme: 'dark', accent: '#ffb020' }, {}]]) {
  settings(s); const x = await visit(o); await new Promise(r => setTimeout(r, 500)); await x.page.screenshot({ path: shots + n + '.png' });
  if (n === 'card' || n === 'card-mobile') { await x.page.click('#cc-main .cm [data-role="show"]'); await new Promise(r => setTimeout(r, 600)); await x.page.screenshot({ path: shots + n + '-prefs.png' }); }
  await x.close();
}
await browser.close(); console.log(fails ? `\n${fails} FAILED` : '\nALL PASSED'); process.exit(fails ? 1 : 0);
