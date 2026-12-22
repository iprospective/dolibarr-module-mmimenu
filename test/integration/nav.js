// Banc navigateur RM4262 (voir nav_setup.php). PLAYWRIGHT_CORE = chemin de playwright-core (défaut : outil browser-check du core PM),
// MMIMENU_BASE = URL de l'instance de dev (obligatoire, ex. https://dolibarr.example), résolue sur 127.0.0.1.
const { chromium } = require(process.env.PLAYWRIGHT_CORE || '/zfs/workspaces/.mmi-pm-core/tools/browser-check/node_modules/playwright-core');
const fs = require('fs');
const info = JSON.parse(fs.readFileSync(process.argv[2]));
const base = process.env.MMIMENU_BASE || '';
if (!base) {
  console.log('MMIMENU_BASE obligatoire (URL de l\'instance de dev)');
  process.exit(2);
}
const host = new URL(base).hostname;
const out = process.argv[3];
const res = [];
const ok = (l, c) => { res.push((c ? 'OK  ' : 'KO  ') + l); };
(async () => {
  const exe = fs.readdirSync(process.env.HOME + '/.cache/ms-playwright').filter(d => d.startsWith('chromium-'))[0];
  const browser = await chromium.launch({ executablePath: process.env.HOME + '/.cache/ms-playwright/' + exe + '/chrome-linux64/chrome', args: ['--host-resolver-rules=MAP ' + host + ' 127.0.0.1'] });
  const ctx = await browser.newContext({ viewport: { width: 1500, height: 900 }, ignoreHTTPSErrors: true });
  const page = await ctx.newPage();
  const errors = [];
  page.on('pageerror', e => errors.push(String(e)));
  page.on('console', m => { if (m.type() === 'error') errors.push(m.text()); });
  await page.goto(base + '/index.php');
  await page.fill('#username', info.login); await page.fill('#password', info.pass);
  await Promise.all([page.waitForNavigation(), page.click('input[type=submit], button[type=submit]')]);
  await page.goto(base + '/societe/index.php?mainmenu=companies&leftmenu=');
  ok('conf injectée', await page.evaluate(() => !!window.mmimenuConf));
  ok('menu de gauche en surimpression', await page.evaluate(() => document.body.classList.contains('mmimenu-left-overlay')));
  const navX = async () => page.evaluate(() => document.querySelector('.side-nav').getBoundingClientRect().right);
  ok('aperçu désactivé par défaut : menu masqué à l\'arrivée', (await navX()) <= 1);
  // pleine largeur (RM4262 retour 1)
  for (const u of ['/societe/index.php?mainmenu=companies', '/societe/list.php?mainmenu=companies', '/comm/propal/list.php?mainmenu=commercial']) {
    await page.goto(base + u);
    const w = await page.evaluate(() => ({ vw: document.documentElement.clientWidth, c: Math.round(document.getElementById('id-container').getBoundingClientRect().width), sw: document.documentElement.scrollWidth }));
    ok('pleine largeur, sans débordement de page : ' + u + ' (' + w.c + '/' + w.vw + ', défilement ' + w.sw + ')', Math.abs(w.c - w.vw) <= 2 && w.sw <= w.vw + 2);
  }
  // maintien (défaut) : un lien cliqué dans le menu de gauche → menu affiché sur la page suivante
  await page.goto(base + '/societe/index.php?mainmenu=companies&leftmenu=');
  await page.mouse.move(1200, 600);
  await page.click('.mmimenu-handle');
  await page.waitForTimeout(300);
  const leftLink = await page.$('#id-left a[href*="societe/list.php"]');
  ok('menu de gauche : lien vers la liste des tiers', !!leftLink);
  if (leftLink) {
    await Promise.all([page.waitForNavigation(), leftLink.click()]);
    ok('maintien : menu affiché à l\'arrivée (souris dessus)', (await navX()) > 100);
    await page.waitForTimeout(1500);
    ok('maintien : toujours affiché, souris immobile dessus', (await navX()) > 100);
    const lb = await (await page.$('#id-left a[href]')).boundingBox();
    await page.mouse.move(lb.x + 10, lb.y + 5, { steps: 3 });
    await page.waitForTimeout(800);
    ok('maintien : souris bougée dans le menu, il reste affiché', (await navX()) > 100);
    await page.mouse.move(1200, 600, { steps: 3 });
    await page.waitForTimeout(900);
    ok('maintien : la souris sort, il se replie', (await navX()) <= 1);
  }
  await page.goto(base + '/societe/index.php?mainmenu=companies&leftmenu=');
  await page.waitForTimeout(500);
  ok('sans clic dans le menu : pas de maintien', (await navX()) <= 1);
  ok('poignée présente', await page.$('.mmimenu-handle') !== null);
  await page.waitForTimeout(800);
  // survol du menu du haut
  const li = await page.$('li#mainmenutd_companies');
  const b = await li.boundingBox();
  await page.mouse.move(b.x + b.width / 2, b.y + b.height / 2);
  await page.waitForTimeout(400);
  ok('volet ouvert au survol', await page.$('.mmimenu-drop.mmimenu-depth-0') !== null);
  const n0 = await page.$$eval('.mmimenu-depth-0 > .mmimenu-item', x => x.length);
  ok('volet : ' + n0 + ' sections', n0 > 0);
  const parent = await page.$('.mmimenu-depth-0 > .mmimenu-item.mmimenu-parent');
  const pb = await parent.boundingBox();
  await page.mouse.move(pb.x + 20, pb.y + pb.height / 2, { steps: 4 });
  await page.waitForTimeout(250);
  ok('sous-volet niveau 2 ouvert', await page.$('.mmimenu-drop.mmimenu-depth-1') !== null);
  const p1 = await page.$('.mmimenu-depth-1 > .mmimenu-item.mmimenu-parent');
  if (p1) { const q = await p1.boundingBox(); await page.mouse.move(q.x + 20, q.y + q.height / 2, { steps: 6 }); await page.waitForTimeout(250); ok('sous-volet niveau 3 ouvert', await page.$('.mmimenu-drop.mmimenu-depth-2') !== null); }
  await page.screenshot({ path: out + '/1-volets.png' });
  const hrefs = await page.$$eval('.mmimenu-drop a.mmimenu-link', a => a.map(x => x.getAttribute('href')));
  ok('liens sans &amp; (' + hrefs.length + ')', hrefs.length > 0 && hrefs.every(h => !h.includes('&amp;')));
  await page.mouse.move(700, 600);
  await page.waitForTimeout(250);
  ok('toujours ouvert avant le délai de disparition', await page.$('.mmimenu-drop') !== null);
  await page.waitForTimeout(450);
  ok('fermé après le délai (500 ms)', await page.$('.mmimenu-drop') === null);
  // menu de gauche : clic sur la poignée, Échap
  await page.click('.mmimenu-handle');
  await page.waitForTimeout(300);
  ok('poignée au clic : menu affiché', (await navX()) > 100);
  await page.screenshot({ path: out + '/2-gauche.png' });
  await page.keyboard.press('Escape');
  await page.waitForTimeout(300);
  ok('Échap : menu masqué', (await navX()) <= 1);
  // survol de la poignée
  const hb = await (await page.$('.mmimenu-handle')).boundingBox();
  await page.mouse.move(hb.x + 5, hb.y + 10);
  await page.waitForTimeout(400);
  ok('Échap avec la souris sur la poignée : ne se rouvre pas tout seul', (await navX()) <= 1);
  await page.mouse.move(600, 400);
  await page.mouse.move(hb.x + 5, hb.y + 10, { steps: 5 });
  await page.waitForTimeout(400);
  ok('poignée au survol : menu affiché', (await navX()) > 100);
  await page.mouse.move(900, 500);
  await page.waitForTimeout(800);
  ok('sortie de la souris : menu masqué après délai', (await navX()) <= 1);
  // épinglage
  await page.click('.mmimenu-handle'); await page.waitForTimeout(250);
  await page.click('.mmimenu-pin'); await page.waitForTimeout(600);
  await page.reload();
  ok('épinglé, mémorisé après rechargement', await page.evaluate(() => document.body.classList.contains('mmimenu-left-pinned')));
  await page.screenshot({ path: out + '/3-epingle.png' });
  await page.click('.mmimenu-pin'); await page.waitForTimeout(600);
  await page.reload();
  ok('détaché après rechargement', await page.evaluate(() => document.body.classList.contains('mmimenu-left-overlay')));
  // lien d'un autre menu principal : le menu de gauche et l'onglet du haut suivent (retour RM4262)
  await page.goto(base + '/societe/index.php?mainmenu=companies&leftmenu=');
  await page.waitForTimeout(1500);
  const lp = await (await page.$('li#mainmenutd_products')).boundingBox();
  await page.mouse.move(lp.x + lp.width / 2, lp.y + lp.height / 2);
  await page.waitForTimeout(400);
  const sec = await page.$('.mmimenu-depth-0 > .mmimenu-item.mmimenu-parent');
  if (sec) { const sb = await sec.boundingBox(); await page.mouse.move(sb.x + 20, sb.y + sb.height / 2, { steps: 3 }); await page.waitForTimeout(250); }
  const prodLink = await page.$('.mmimenu-drop a.mmimenu-link[href*="product/list.php"]');
  ok('volet Produits : lien vers la liste des produits', !!prodLink);
  if (prodLink) {
    ok('lien porteur du menu principal', (await prodLink.getAttribute('href')).includes('mainmenu=products'));
    await Promise.all([page.waitForNavigation(), prodLink.click()]);
    ok('arrivée : onglet Produits surligné', await page.$eval('li#mainmenutd_products', li => li.className.includes('tmenusel')));
    ok('arrivée : menu de gauche des produits', await page.evaluate(() => /product\/(list|card)\.php/.test(document.getElementById('id-left').innerHTML)));
  }
  // préférence utilisateur : clic
  await page.goto(base + '/custom/mmimenu/user.php?id=' + info.uid);
  await page.screenshot({ path: out + '/4-prefs.png', fullPage: true });
  await page.selectOption('select[name=MMIMENU_TOP_MODE]', 'click');
  await page.selectOption('select[name=MMIMENU_LEFT_PEEK]', '1');
  await Promise.all([page.waitForNavigation(), page.click('input.button-save')]);
  await page.mouse.move(1200, 600);
  await page.goto(base + '/societe/index.php?mainmenu=companies&leftmenu=');
  ok('aperçu activé par préférence : menu affiché à l\'arrivée', (await navX()) > 100);
  await page.waitForTimeout(1500);
  ok('aperçu : replié après le délai (1 s)', (await navX()) <= 1);
  ok('préférence appliquée : mode clic', await page.evaluate(() => window.mmimenuConf.top.mode === 'click'));
  await page.waitForTimeout(600);
  const li2 = await (await page.$('li#mainmenutd_commercial')).boundingBox();
  await page.mouse.move(li2.x + li2.width / 2, li2.y + li2.height / 2);
  await page.waitForTimeout(400);
  ok('mode clic : rien au survol', await page.$('.mmimenu-drop') === null);
  await page.mouse.click(li2.x + li2.width / 2, li2.y + li2.height / 2);
  await page.waitForTimeout(300);
  ok('mode clic : ouvert au clic, sans quitter la page', (await page.$('.mmimenu-drop') !== null) && page.url().includes('societe/index.php'));
  ok('mode clic : entrée Tableau de bord en tête', await page.$eval('.mmimenu-depth-0 > .mmimenu-item a', a => a.textContent.trim().length > 0));
  await page.mouse.move(900, 600); await page.waitForTimeout(800);
  ok('mode clic : reste ouvert hors survol', await page.$('.mmimenu-drop') !== null);
  await page.mouse.click(900, 600); await page.waitForTimeout(200);
  ok('mode clic : clic ailleurs ferme', await page.$('.mmimenu-drop') === null);
  ok('aucune erreur JS de mmimenu', errors.filter(e => /mmimenu/.test(e)).length === 0);
  if (errors.length) res.push(...errors.slice(0, 5));
  await browser.close();
  console.log(res.join('\n'));
  process.exit(res.some(l => l.startsWith('KO')) ? 1 : 0);
})().catch(e => { console.log(res.join('\n')); console.log('ERREUR ' + e.message); process.exit(1); });
