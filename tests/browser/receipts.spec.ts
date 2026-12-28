import { readFile } from 'node:fs/promises';
import { chooseCompany, expect, login, openMenu, startReceipt, test } from './fixtures';

test('vlastník vystaví hotovostní doklad ze šablony a přepne firmu', async ({ page, app }) => {
    await login(page, app, 'admin');
    await expect(page.getByRole('banner').getByRole('heading', { name: 'Pražská kavárna' })).toBeVisible();
    let account = await openMenu(page);
    for (const name of [
        'Firmy',
        'Nastavení firmy',
        'Nastavení účetních řad',
        'Certifikáty',
        'Export pro účetní',
    ]) {
        await expect(account.getByRole('link', { name, exact: true })).toBeVisible();
    }
    await page.keyboard.press('Escape');
    for (const size of [
        { width: 390, height: 844 },
        { width: 844, height: 390 },
    ]) {
        await page.setViewportSize(size);
        await expect(page.getByRole('link', { name: 'Dnes' })).toBeInViewport();
        await expect(page.getByRole('button', { name: 'Menu' })).toBeInViewport();
        expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(
            true,
        );
    }
    await page.setViewportSize({ width: 1280, height: 720 });
    await startReceipt(page, 'Cappuccino', '2', '65');
    await expect(page.getByText(/^K úhradě 130,00\sKč/)).toBeVisible();
    await page.getByRole('button', { name: 'Přidat položku' }).click();
    await page.getByLabel('Položka', { exact: true }).nth(1).fill('Voda');
    await page.getByLabel('Kč', { exact: true }).nth(1).fill('25');
    await expect(page.getByText(/^K úhradě 155,00\sKč/)).toBeVisible();
    await page.getByLabel('Název šablony').fill('Odpolední káva');
    await page.getByRole('button', { name: 'Uložit šablonu' }).click();
    await expect(page.getByText('Šablona Odpolední káva je uložená.')).toBeVisible();

    await page.reload();
    await expect(page.getByLabel('Položka', { exact: true })).toBeEmpty();
    await page.getByRole('combobox', { name: 'Šablona' }).click();
    await page.getByRole('option', { name: 'Odpolední káva' }).click();
    await expect(page.getByLabel('Položka', { exact: true }).first()).toHaveValue('Cappuccino');
    await expect(page.getByText(/^K úhradě 155,00\sKč/)).toBeVisible();
    await page.getByRole('button', { name: 'Vystavit', exact: true }).click();
    const number = page.getByRole('heading', { name: /^PH\d{6}$/ });
    await expect(number).toBeVisible();
    const receiptUrl = page.url();
    const numberText = await number.innerText();
    await expect(page.getByText('155,00 Kč', { exact: true }).first()).toBeVisible();
    const lines = page.getByRole('list', { name: 'Položky' }).getByRole('listitem');
    await expect(lines.filter({ hasText: 'Cappuccino' })).toContainText('130,00');
    await expect(lines.filter({ hasText: 'Voda' })).toContainText('25,00');
    await expect(page.getByText('EET: odesláno', { exact: true })).toBeVisible();
    await expect(page.getByText('POK-TEST', { exact: true })).toBeVisible();

    await page.getByRole('link', { name: 'Dnes' }).click();
    await expect(page.getByRole('row', { name: numberText })).toContainText('155,00');
    account = await openMenu(page);
    await account.getByRole('link', { name: 'Firmy', exact: true }).click();
    await page.getByRole('button', { name: 'Přepnout' }).click();
    await expect(page.getByRole('banner').getByRole('button', { name: 'Brněnský čaj' })).toBeVisible();
    await expect(page.getByRole('row', { name: numberText })).toHaveCount(0);
    expect((await page.request.get(receiptUrl)).status()).toBe(404);
    await page.getByRole('link', { name: 'Vystavit' }).click();
    await page.getByRole('combobox', { name: 'Šablona' }).click();
    await expect(page.getByRole('option', { name: 'Bez šablony' })).toBeVisible();
    await expect(page.getByRole('option', { name: 'Odpolední káva' })).toHaveCount(0);

    await page.goto('/companies');
    await page.getByRole('button', { name: 'Archivovat' }).click();
    const archive = page.getByRole('dialog', { name: 'Archivovat firmu' });
    await expect(archive).toContainText('nedá přepnout');
    await archive.getByRole('button', { name: 'Archivovat' }).click();
    await expect(page.getByText('Firma je archivovaná.')).toBeVisible();
    await expect(page.getByRole('button', { name: 'Přepnout' })).toHaveCount(0);
    await expect(page.getByRole('row', { name: 'Pražská kavárna' })).toContainText('Archivováno');
});

test('pokladní ukáže kontaktní QR, zruší a teprve poté potvrdí platbu', async ({ page, app }) => {
    await login(page, app, 'user');
    await expect((await openMenu(page)).getByRole('link', { name: 'Export pro účetní' })).toHaveCount(0);
    await page.keyboard.press('Escape');
    expect((await page.request.get('/exports')).status()).toBe(403);
    // Same authenticated session, but no CSRF header. The real web middleware must reject this.
    expect((await page.request.post('/documents/preview', { data: { lines: [] } })).status()).toBe(419);

    await startReceipt(page, 'Konvice čaje', '1', '85');
    await page.getByRole('combobox', { name: 'Platba' }).click();
    await page.getByRole('option', { name: 'Platba QR kódem' }).click();
    await page.getByRole('switch', { name: 'Kontaktní platba na místě' }).check();
    await expect(page.getByText(/^K úhradě 85,00\sKč/)).toBeVisible();
    await page.getByRole('button', { name: 'Vystavit', exact: true }).click();
    const waiting = page.getByText('EET: čeká na potvrzení platby', { exact: true });
    await expect(waiting).toBeVisible();
    await expect(page.getByRole('button', { name: 'Storno' })).toHaveCount(0);

    const presentation = page.waitForResponse((response) => response.url().endsWith('/present-qr'));
    await page.getByRole('button', { name: 'Zobrazit QR zákazníkovi' }).click();
    const presented = await presentation;
    expect(presented.status()).toBe(200);
    expect((await presented.json()).spayd).toContain('*AM:85.00*');
    await expect(page.getByRole('img', { name: 'Platební QR kód' }).locator('svg')).toBeVisible();
    await page.reload();
    await expect(waiting).toBeVisible();

    const confirm = page.getByRole('button', { name: 'Zákazník platbu odeslal' });
    const dialog = page.getByRole('dialog', { name: 'Zákazník platbu odeslal' });
    await confirm.click();
    await dialog.getByRole('button', { name: 'Zrušit' }).click();
    await expect(dialog).toHaveCount(0);
    await page.reload();
    await expect(waiting).toBeVisible();
    await confirm.click();
    await dialog.getByRole('button', { name: 'Odeslat' }).click();
    await expect(page.getByText('EET: odesláno', { exact: true })).toBeVisible();
    await expect(page.getByText('POK-TEST', { exact: true })).toBeVisible();
    await page.reload();
    await expect(page.getByText('EET: odesláno', { exact: true })).toBeVisible();
    await expect(page.getByText('POK-TEST', { exact: true })).toBeVisible();
    await expect(confirm).toHaveCount(0);
});

test('administrátor vypne odesílání, odešle frontu ručně a zkontroluje audit', async ({ page, app }) => {
    await login(page, app, 'admin');
    await (await openMenu(page)).getByRole('link', { name: 'Fronta EET' }).click();
    await page.getByRole('switch', { name: 'Automatické odesílání' }).click();
    const off = page.getByRole('dialog', { name: 'Vypnout odesílání EET' });
    await off.getByRole('button', { name: 'Vypnout' }).click();
    const banner = page.getByRole('alert').filter({ hasText: 'Čekající tržby' });
    await expect(banner).toBeVisible();

    await startReceipt(page, 'Espresso', '1', '65');
    await page.getByRole('button', { name: 'Vystavit', exact: true }).click();
    await expect(page.getByText('EET: čeká na odeslání', { exact: true })).toBeVisible();
    await expect(banner).toContainText('Čekající tržby: 1.');

    await (await openMenu(page)).getByRole('link', { name: 'Fronta EET' }).click();
    await page.getByRole('button', { name: 'Odeslat vše' }).click();
    await page.getByRole('dialog').getByRole('button', { name: 'Odeslat' }).click();
    await expect(page.getByText('Fronta je prázdná.')).toBeVisible();

    await (await openMenu(page)).getByRole('link', { name: 'Audit EET' }).click();
    await expect(page.getByRole('table', { name: 'Komunikace s EET' })).toContainText('Potvrzeno');
    for (const width of [390, 1024]) {
        await page.setViewportSize({ width, height: 800 });
        await expect(page.getByRole('link', { name: 'Detail' })).toBeVisible();
        expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(
            true,
        );
    }
    await page.getByRole('link', { name: 'Detail' }).click();
    await expect(page.getByLabel('Odchozí XML')).toContainText('porad_cis');
    await expect(page.getByLabel('Příchozí XML')).toContainText('POK-TEST');
});

test('pozvaný uživatel si nejdřív změní heslo a pak vidí jen své obrazovky', async ({ page, app }) => {
    await page.goto('/login');
    await expect(page.getByRole('link', { name: 'Založit účet' })).toHaveCount(0);
    await page.getByLabel('E-mail', { exact: true }).fill('invited@example.test');
    await page.getByLabel('Heslo').fill(app.password);
    await page.getByRole('button', { name: 'Přihlásit' }).click();

    await expect(page.getByRole('heading', { name: 'Zvolte si vlastní heslo' })).toBeVisible();
    await expect(page.getByRole('link', { name: 'Vystavit' })).toHaveCount(0);
    await page.goto('/documents');
    await expect(page.getByRole('heading', { name: 'Zvolte si vlastní heslo' })).toBeVisible();

    await page.getByLabel('Nové heslo', { exact: true }).fill('vlastni-heslo-nove');
    await page.getByLabel('Nové heslo znovu').fill('vlastni-heslo-nove');
    await page.getByRole('button', { name: 'Uložit heslo' }).click();

    await chooseCompany(page, 'Pražská kavárna');
    const menu = await openMenu(page);
    await expect(menu.getByRole('link', { name: 'Uživatelé' })).toHaveCount(0);
    expect((await page.request.get('/settings/users')).status()).toBe(403);
    await menu.getByRole('button', { name: 'Odhlásit' }).click();
    await expect(page.getByRole('heading', { name: 'Přihlášení' })).toBeVisible();
});

test('administrátor pozve uživatele a vidí jeho stav', async ({ page, app }) => {
    await login(page, app, 'admin');
    await (await openMenu(page)).getByRole('link', { name: 'Uživatelé' }).click();
    await page.getByRole('textbox', { name: 'Jméno' }).fill('Karel');
    await page.getByRole('textbox', { name: 'E-mail' }).fill('karel@example.test');
    await page.getByRole('button', { name: 'Poslat pozvánku' }).click();

    for (const width of [1024, 390]) {
        await page.setViewportSize({ width, height: 800 });
        await expect(page.getByLabel('Uživatelé firmy', { exact: true })).toContainText('karel@example.test');
        expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(
            true,
        );
    }
    await expect(page.getByText('Čeká na první přihlášení').first()).toBeVisible();
});

test('výchozí firma je první a přepínač při vystavování chrání rozepsaný doklad', async ({ page, app }) => {
    await login(page, app, 'admin');
    await page.goto('/companies/select');
    const tea = page.getByRole('article', { name: 'Brněnský čaj' });
    await tea.getByRole('button', { name: 'Nastavit jako výchozí' }).click();
    await expect(page.getByRole('article').first()).toContainText('Brněnský čaj');
    await expect(tea).toContainText('Výchozí');
    await page.setViewportSize({ width: 390, height: 800 });
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);
    await chooseCompany(page, 'Pražská kavárna');

    await startReceipt(page, 'Cappuccino', '1', '65');
    const banner = page.getByRole('banner');
    await banner.getByRole('button', { name: 'Pražská kavárna' }).click();
    await page.getByRole('menuitem', { name: 'Brněnský čaj' }).click();
    const dialog = page.getByRole('dialog', { name: 'Přepnout firmu' });
    await dialog.getByRole('button', { name: 'Zrušit' }).click();
    await expect(page.getByLabel('Položka', { exact: true })).toHaveValue('Cappuccino');

    await banner.getByRole('button', { name: 'Pražská kavárna' }).click();
    await page.getByRole('menuitem', { name: 'Brněnský čaj' }).click();
    await dialog.getByRole('button', { name: 'Přepnout' }).click();
    await expect(banner.getByRole('button', { name: 'Brněnský čaj' })).toBeVisible();
    await expect(page.getByRole('heading', { name: 'Nový doklad' })).toBeVisible();
    await expect(page.getByLabel('Položka', { exact: true })).toHaveValue('');
});

test('doklad rozepsaný v jedné záložce se po přepnutí firmy v druhé nevystaví', async ({
    page,
    context,
    app,
}) => {
    await login(page, app, 'admin');
    await startReceipt(page, 'Cappuccino', '1', '65');

    const other = await context.newPage();
    await other.goto('/documents');
    await other.getByRole('banner').getByRole('button', { name: 'Pražská kavárna' }).click();
    await other.getByRole('menuitem', { name: 'Brněnský čaj' }).click();
    await expect(other.getByRole('banner').getByRole('button', { name: 'Brněnský čaj' })).toBeVisible();

    await page.getByRole('button', { name: 'Vystavit', exact: true }).click();

    await expect(page.getByRole('dialog', { name: 'Chyba' })).toContainText(
        'Aktivní firma se mezitím změnila',
    );
    await other.reload();
    await expect(other.getByText(/65,00\sKč/)).toHaveCount(0);
});

test('administrátor vytvoří export pro Pohodu a stáhne ho z historie', async ({ page, app }) => {
    await login(page, app, 'admin');
    await startReceipt(page, 'Cappuccino', '1', '121');
    await page.getByRole('button', { name: 'Vystavit', exact: true }).click();
    await expect(page.getByRole('heading', { name: /^PH\d{6}$/ })).toBeVisible();

    await (await openMenu(page)).getByRole('link', { name: 'Export pro účetní' }).click();
    await page.getByRole('combobox', { name: 'Účetní program' }).click();
    await page.getByRole('option', { name: 'Pohoda' }).click();
    await expect(page.getByRole('alert')).toContainText('K exportu: 1');
    await page.getByRole('button', { name: 'Vytvořit XML' }).click();
    await expect(page.getByText(/Export pro Pohoda je připravený/)).toBeVisible();
    await expect(page.getByRole('button', { name: 'Vytvořit XML' })).toBeDisabled();

    const download = page.waitForEvent('download');
    await page.getByRole('link', { name: 'Stáhnout' }).click();
    const file = await download;
    expect(file.suggestedFilename()).toMatch(/^pohoda-.*\.xml$/);
    const content = await readFile(await file.path(), 'latin1');
    expect(content).toContain('encoding="Windows-1250"');
    expect(content).toContain('<vch:voucherType>receipt</vch:voucherType>');
});

test('administrátor zapíše prodej dodatečně, najde ho a zneplatní certifikát', async ({ page, app }) => {
    await login(page, app, 'admin');
    await startReceipt(page, 'Espresso', '1', '65');
    await page.getByRole('checkbox', { name: 'Dodatečný zápis prodeje (výpadek)' }).check();
    const earlier = new Date(Date.now() - 3 * 86_400_000);
    const local = new Date(earlier.getTime() - earlier.getTimezoneOffset() * 60_000)
        .toISOString()
        .slice(0, 16);
    await page.getByLabel('Skutečný čas prodeje').fill(local);
    await page.getByRole('button', { name: 'Vystavit', exact: true }).click();
    await page
        .getByRole('dialog', { name: 'Dodatečný zápis' })
        .getByRole('button', { name: 'Zapsat' })
        .click();

    await expect(page.getByText(/Zapsáno dodatečně, prodej/)).toBeVisible();
    await expect(page.getByText('po lhůtě')).toBeVisible();
    const number = await page.getByRole('heading', { level: 1 }).innerText();

    await page.goto('/documents');
    await page.getByRole('button', { name: 'Hledat starší doklady' }).click();
    await page.getByRole('textbox', { name: /Číslo dokladu/ }).fill(number);
    await page.getByRole('button', { name: 'Hledat', exact: true }).click();
    await expect(page.getByRole('heading', { name: 'Nalezené doklady' })).toBeVisible();
    await expect(page.getByRole('link', { name: number })).toBeVisible();
    await page.setViewportSize({ width: 375, height: 812 });
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);

    await page.goto('/settings/certificates');
    await page.getByRole('button', { name: 'Zneplatnit' }).click();
    await page.getByRole('dialog').getByRole('button', { name: 'Zneplatnit' }).click();
    await expect(page.getByText('zneplatněný', { exact: true })).toBeVisible();
    await expect(page.getByText('Firma nemá platný certifikát EET. Tržby nelze odeslat.')).toBeVisible();
});

test('neplatná cena ukáže hlášku místo chyby serveru', async ({ page, app }) => {
    await login(page, app, 'user');
    await startReceipt(page, 'Espresso', '1', '121.50');
    await expect(page.getByRole('checkbox', { name: /Dodatečný zápis/ })).toHaveCount(0);
    await page.getByRole('button', { name: 'Vystavit', exact: true }).click();

    await expect(page.getByRole('dialog', { name: 'Chyba' })).toContainText('celých korunách');
});
