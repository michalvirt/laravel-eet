import { expect, login, startReceipt, test } from './fixtures';

test('vlastník vystaví hotovostní doklad ze šablony a přepne firmu', async ({ page, app }) => {
    await login(page, app, 'owner');
    await expect(page.getByRole('link', { name: 'Pražská kavárna' })).toBeVisible();
    await startReceipt(page, 'Cappuccino', '2', '65');
    await expect(page.getByText(/^K úhradě 130\.00 Kč/)).toBeVisible();
    await page.getByRole('button', { name: 'Přidat položku' }).click();
    await page.getByLabel('Položka', { exact: true }).nth(1).fill('Voda');
    await page.getByLabel('Kč', { exact: true }).nth(1).fill('25');
    await expect(page.getByText(/^K úhradě 155\.00 Kč/)).toBeVisible();
    await page.getByLabel('Název šablony').fill('Odpolední káva');
    await page.getByRole('button', { name: 'Uložit šablonu' }).click();
    await expect(page.getByText('Šablona Odpolední káva je uložená.')).toBeVisible();

    await page.reload();
    await expect(page.getByLabel('Položka', { exact: true })).toBeEmpty();
    await page.getByRole('combobox', { name: 'Šablona' }).click();
    await page.getByRole('option', { name: 'Odpolední káva' }).click();
    await expect(page.getByLabel('Položka', { exact: true }).first()).toHaveValue('Cappuccino');
    await expect(page.getByText(/^K úhradě 155\.00 Kč/)).toBeVisible();
    await page.getByRole('button', { name: 'Vystavit', exact: true }).click();
    const number = page.getByRole('heading', { name: /^PH\d{6}$/ });
    await expect(number).toBeVisible();
    const receiptUrl = page.url();
    const numberText = await number.innerText();
    await expect(page.getByRole('heading', { name: '155.00 Kč' })).toBeVisible();
    await expect(page.getByText('Cappuccino · 130.00 Kč')).toBeVisible();
    await expect(page.getByText('Voda · 25.00 Kč')).toBeVisible();
    await expect(page.getByText('EET: odesláno · POK-TEST')).toBeVisible();

    await page.getByRole('link', { name: 'Dnes' }).click();
    await expect(page.getByText(`${numberText} · 155.00 Kč`)).toBeVisible();
    await page.getByRole('link', { name: 'Pražská kavárna' }).click();
    await page.getByRole('button', { name: 'Přepnout' }).click();
    await expect(page.getByRole('link', { name: 'Brněnský čaj' })).toBeVisible();
    await expect(page.getByText(`${numberText} · 155.00 Kč`)).toHaveCount(0);
    expect((await page.request.get(receiptUrl)).status()).toBe(404);
    await page.getByRole('link', { name: 'Vystavit' }).click();
    await page.getByRole('combobox', { name: 'Šablona' }).click();
    await expect(page.getByRole('option', { name: 'Bez šablony' })).toBeVisible();
    await expect(page.getByRole('option', { name: 'Odpolední káva' })).toHaveCount(0);
});

test('pokladní ukáže kontaktní QR, zruší a teprve poté potvrdí platbu', async ({ page, app }) => {
    await login(page, app, 'cashier');
    await expect(page.getByRole('link', { name: 'Export' })).toHaveCount(0);
    expect((await page.request.get('/exports')).status()).toBe(403);
    // Same authenticated session, but no CSRF header. The real web middleware must reject this.
    expect((await page.request.post('/documents/preview', { data: { lines: [] } })).status()).toBe(419);

    await startReceipt(page, 'Konvice čaje', '1', '85');
    await page.getByRole('combobox', { name: 'Platba' }).click();
    await page.getByRole('option', { name: 'Platba QR kódem' }).click();
    await page.getByRole('switch', { name: 'Kontaktní platba na místě' }).check();
    await expect(page.getByText(/^K úhradě 85\.00 Kč/)).toBeVisible();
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

    const confirm = page.getByRole('button', { name: 'Platba přijata' });
    const dialog = page.getByRole('dialog', { name: 'Platba přijata' });
    await confirm.click();
    await dialog.getByRole('button', { name: 'Zrušit' }).click();
    await expect(dialog).toHaveCount(0);
    await page.reload();
    await expect(waiting).toBeVisible();
    await confirm.click();
    await dialog.getByRole('button', { name: 'Odeslat' }).click();
    await expect(page.getByText('EET: odesláno · POK-TEST')).toBeVisible();
    await page.reload();
    await expect(page.getByText('EET: odesláno · POK-TEST')).toBeVisible();
    await expect(confirm).toHaveCount(0);
});
