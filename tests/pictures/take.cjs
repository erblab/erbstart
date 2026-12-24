// Takes the pictures of the handbooks. Runs in the container of Playwright; see tests/pictures/make.sh.
const { chromium } = require('/tools/node_modules/playwright');
const { LANGUAGE: language, PASSWORD: password, ADDRESS: address } = process.env;
const t = (english, hungarian) => (language === 'hu' ? hungarian : english);

(async () => {
    const browser = await chromium.launch();
    const open = async (options = {}) => {
        const context = await browser.newContext({ viewport: { width: 1280, height: 760 }, locale: language, ...options });
        const page = await context.newPage();
        page.setDefaultTimeout(20000);
        // Whatever does not belong to the program would be a fault: the handbooks say that nothing is loaded from outside.
        page.on('request', (request) => { if (!/^(data|blob):/.test(request.url()) && !request.url().startsWith(address)) { throw new Error(`Outside: ${request.url()}`); } });
        page.on('pageerror', (error) => { throw error; });
        return page;
    };
    const take = async (page, name) => {
        await page.evaluate(() => document.fonts.ready);
        await page.waitForTimeout(700);
        await page.screenshot({ path: `/pictures/${name}.png` });
        console.log(`${language}/${name}`);
    };
    const go = async (page, path) => { await page.goto(address + path, { waitUntil: 'load' }); };
    // The logo at the bottom has to be the one made for what can be seen.
    const expectLogo = async (page, mode) => {
        const shown = await page.locator('.copyright img').evaluateAll((logos) => logos.filter((logo) => logo.checkVisibility() && logo.naturalWidth > 0).map((logo) => logo.className));
        if (shown.join() !== `on-${mode}`) { throw new Error(`Logo at the bottom in ${mode}: ${shown}`); }
    };
    const login = async (page, user) => {
        await go(page, '/admin/login');
        await page.locator('input[type=text]').fill(user);
        await page.locator('input[type=password]').fill(password);
        await page.locator('button[type=submit]').click();
        await page.waitForURL(/admin\/(?!login)/);
    };

    const visitor = await open({ viewport: { width: 1280, height: 650 } });
    await go(visitor, t('/office', '/iroda'));
    await expectLogo(visitor, 'light');
    await take(visitor, 'start-page');
    const dark = await open({ viewport: { width: 1280, height: 650 }, colorScheme: 'dark' });
    await go(dark, t('/office', '/iroda'));
    await expectLogo(dark, 'dark');
    await take(dark, 'start-page-dark');

    const admin = await open();
    await login(admin, 'admin');
    await go(admin, '/admin/links');
    const cut = await admin.locator('.fi-sidebar-item-label').evaluateAll((labels) => labels.filter((label) => label.scrollWidth > label.clientWidth).map((label) => label.textContent.trim()));
    if (cut.length) { throw new Error(`Too long for the menu: ${cut}`); }
    await take(admin, 'links');
    await admin.locator('table').getByText(t('Stock list', 'Készletlista'), { exact: true }).first().click();
    await admin.locator('.fi-modal-window iframe').waitFor();
    await admin.waitForTimeout(1500);
    await take(admin, 'link');

    await go(admin, '/admin/units');
    await admin.locator('table').getByText(t('Office', 'Iroda'), { exact: true }).first().click();
    await admin.locator('.fi-modal-window').waitFor();
    await admin.waitForTimeout(1200);
    await take(admin, 'unit');
    await go(admin, '/admin/look');
    await admin.waitForTimeout(1200);
    await take(admin, 'look');
    await go(admin, '/admin/network-check');
    await take(admin, 'network-check');
    await go(admin, '/admin/save-and-load');
    await take(admin, 'save-and-load');

    const editor = await open();
    await login(editor, 'editor');
    await go(editor, '/admin/links');
    await editor.locator('table').getByText(t('Canteen', 'Étkezde'), { exact: true }).first().click();
    await editor.locator('.fi-modal-window').waitFor();
    await editor.waitForTimeout(1500);
    await take(editor, 'own-note');
    await browser.close();
})().catch((error) => { console.error(error); process.exit(1); });
