// Read-only check of a live site as a first-time visitor. Usage: node live-check.mjs https://example.com
import puppeteer from 'puppeteer-core';
const SITE = process.argv[2], shots = new URL('shots/', import.meta.url).pathname;
const b = await puppeteer.launch({ executablePath: '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome', headless: true, args: ['--disable-blink-features=AutomationControlled'] });
const own = new URL(SITE).hostname, out = {};
async function run(name, { act, gpc, mobile, path = '/' } = {}) {
  const ctx = await b.createBrowserContext(), p = await ctx.newPage(), hosts = new Set();
  await p.setUserAgent({ userAgent: 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 Chrome/143.0 Safari/537.36' });
  await p.setViewport(mobile ? { width: 390, height: 844, isMobile: true, hasTouch: true, deviceScaleFactor: 2 } : { width: 1280, height: 860 });
  await p.emulateTimezone('America/Phoenix');
  if (gpc) await p.evaluateOnNewDocument(() => Object.defineProperty(Navigator.prototype, 'globalPrivacyControl', { get: () => true }));
  p.on('request', r => { const h = new URL(r.url()).hostname; if (h && h !== own && !h.endsWith('.' + own)) hosts.add(h); });
  await p.goto(SITE + path, { waitUntil: 'networkidle0', timeout: 60000 });
  await p.mouse.move(300, 300); await p.mouse.wheel({ deltaY: 400 });
  await new Promise(r => setTimeout(r, 2000));
  const banner = await p.evaluate(() => document.documentElement.classList.contains('show--consent'));
  if (name.startsWith('shot')) await p.screenshot({ path: shots + `live-${name}.png` });
  if (act) { hosts.clear(); await p.click(`#cc-main .cm [data-role="${act}"]`); await p.waitForNetworkIdle({ idleTime: 6000, timeout: 30000 }).catch(() => {}); }
  const cookies = (await p.cookies()).map(c => c.name).filter(n => n !== 'mktg_consent' && !n.startsWith('__cf'));
  out[name] = { banner, outside: [...hosts].sort(), cookies, phone: await p.evaluate(() => document.querySelector('a[href^="tel:"]')?.textContent.trim()) };
  await ctx.close();
}
await Promise.all([run('first visit'), run('after Decline', { act: 'necessary' }), run('after Allow all', { act: 'all' }), run('privacy signal on', { gpc: true })]);
await Promise.all([run('shot-desktop'), run('shot-mobile', { mobile: true }), run('shot-cookie-policy', { path: '/cookie-policy/' })]);
console.log(JSON.stringify(out, null, 1)); await b.close();
