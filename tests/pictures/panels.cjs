// What is half written in the editor does not get lost by accident. Runs in the container of Playwright; see tests/pictures/make.sh.
const { chromium } = require('/tools/node_modules/playwright');
const { LANGUAGE: language, PASSWORD: password, ADDRESS: address } = process.env;
const t = (english, hungarian) => (language === 'hu' ? hungarian : english);
const question = t('What you have written is not saved yet. Close it anyway?', 'Amit beírtál, még nincs elmentve. Mégis bezárod?');

(async () => {
    const browser = await chromium.launch();
    const page = await (await browser.newContext({ viewport: { width: 1280, height: 800 }, locale: language })).newPage();
    page.setDefaultTimeout(15000);
    let asked = [];
    let answer = false;
    let failed = 0;
    page.on('dialog', (dialog) => { asked.push(dialog.type() === 'beforeunload' ? 'leaving' : dialog.message()); return answer ? dialog.accept() : dialog.dismiss(); });
    page.on('pageerror', (error) => { throw error; });

    const panel = page.locator('.fi-modal-open .fi-modal-window');
    const settle = () => page.waitForTimeout(700);
    const name = panel.locator('input[type=text]').first();
    const close = {
        Esc: () => page.keyboard.press('Escape'),
        'a click beside it': () => page.mouse.click(30, 400),
        X: () => panel.locator('.fi-modal-close-btn').click(),
    };
    const go = async (path) => { await page.goto(address + path); };
    const openNew = async () => { await page.locator('.fi-header button').first().click(); await panel.locator('input').first().waitFor(); await page.waitForTimeout(1000); };
    const openFirst = async (text) => { await page.locator('table').getByText(text, { exact: true }).first().click(); await panel.locator('input, .CodeMirror').first().waitFor(); await page.waitForTimeout(1000); };
    // expect <what> <questions> <whether a panel is open>, and forgets the questions
    const expect = async (what, questions, isOpen) => {
        await settle();
        const got = [asked, (await panel.count()) === 1];
        const isGood = JSON.stringify(got) === JSON.stringify([questions, isOpen]);
        console.log(`${isGood ? '✓' : '✗'} ${language}: ${what}${isGood ? '' : `: ${JSON.stringify(got)}`}`);
        failed += isGood ? 0 : 1;
        asked = [];
        answer = false;
    };

    await go('/admin/login');
    await page.locator('input[type=text]').fill('admin');
    await page.locator('input[type=password]').fill(password);
    await page.locator('button[type=submit]').click();
    await page.waitForURL(/admin\/(?!login)/);

    for (const list of ['categories', 'quick-links', 'messages', 'footer-links', 'units', 'users']) {
        await go(`/admin/${list}`);
        await openNew();
        await close.Esc();
        await expect(`${list}, nothing written: closes`, [], false);
        await openNew();
        await name.fill('Half written');
        await close.Esc();
        await expect(`${list}, something written: asks and stays`, [question], true);
        answer = true;
        await close.Esc();
        await expect(`${list}: closes after a yes`, [question], false);
    }

    await go('/admin/links');
    const stock = t('Stock list', 'Készletlista');
    for (const [way, act] of Object.entries(close)) {
        await openFirst(stock);
        await act();
        await expect(`link, nothing changed, ${way}: closes`, [], false);
        await openFirst(stock);
        await name.fill('Half written');
        await act();
        await expect(`link, changed, ${way}: asks and stays`, [question], true);
        await name.fill(stock);
        await settle();
        await act();
        await expect(`link, changed back, ${way}: closes`, [], false);
    }

    await openFirst(t('Timesheet', 'Jelenléti ív'));
    await close.Esc();
    await expect('link with a formatted note, nothing changed: closes', [], false);
    await openFirst(t('Timesheet', 'Jelenléti ív'));
    await panel.locator('.CodeMirror').first().click();
    await page.keyboard.type('More');
    await close.Esc();
    await expect('something written into the note: asks', [question], true);
    await panel.getByText(t('Cancel', 'Mégsem'), { exact: true }).click();
    await expect('"Cancel" is on purpose: does not ask', [], false);

    await openFirst(stock);
    await panel.locator('.start-preview select, .start-preview [role=combobox]').first().evaluate((select) => { if (select.options) { select.value = select.options[1].value; select.dispatchEvent(new Event('change', { bubbles: true })); select.dispatchEvent(new Event('input', { bubbles: true })); } });
    await settle();
    await close.Esc();
    await expect('another unit in the preview is not a change', [], false);

    await openNew();
    await panel.getByText(t('Create', 'Létrehozás'), { exact: true }).click();
    await settle();
    await name.fill('Half written');
    await close.Esc();
    await expect('after a fault in the form: asks', [question], true);
    await page.reload().catch(() => {});
    await expect('leaving the page: asks and stays', ['leaving'], true);
    await panel.getByText(t('Create', 'Létrehozás'), { exact: true }).click();
    await expect('saving does not ask', [], false);
    await openNew();
    await close.Esc();
    await expect('the next panel starts clean', [], false);

    await go('/admin/categories');
    await openNew();
    await name.fill('Half written');
    await panel.locator('.fi-select-input-btn').first().click();
    await settle();
    await close.Esc();
    await expect('Esc in an open list only closes the list', [], true);
    await close.Esc();
    await expect('the next Esc asks', [question], true);
    await panel.getByText(t('Cancel', 'Mégsem'), { exact: true }).click();
    await settle();

    await go('/admin/look');
    await page.waitForTimeout(1000);
    await go('/admin/links');
    await expect('look, nothing changed: leaves', [], false);
    await go('/admin/look');
    await page.waitForTimeout(1000);
    await page.locator('input[type=text]').first().fill('Another title');
    await go('/admin/links').catch(() => {});
    await expect('look, changed: asks and stays', ['leaving'], false);
    await page.locator('main form button[type=submit]').first().click();
    await page.waitForTimeout(2000);
    await go('/admin/links');
    await expect('look, saved: leaves', [], false);

    await browser.close();
    process.exit(failed ? 1 : 0);
})().catch((error) => { console.error(error); process.exit(1); });
