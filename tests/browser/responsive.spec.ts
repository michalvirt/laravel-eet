import { expect, login, openMenu, startReceipt, test } from './fixtures';
import type { Page } from '@playwright/test';

const screens = [
    '/documents',
    '/documents/create',
    '/companies',
    '/companies/select',
    '/companies/create',
    '/eet/queue',
    '/eet/transactions',
    '/exports',
    '/audit',
    '/settings/users',
    '/settings/company',
    '/settings/series',
    '/settings/certificates',
];

/** The page itself never scrolls sideways, and nothing hides under the bottom bar for good. */
async function expectFits(page: Page, path: string) {
    const overflow = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
    expect(overflow, `${path} is wider than the screen`).toBeLessThanOrEqual(0);
    const clipped = await page.evaluate(() =>
        Array.from(document.querySelectorAll('.MuiTableContainer-root')).some(
            (table) => table.scrollWidth > table.clientWidth + 1,
        ),
    );
    expect(clipped, `${path} has a table that needs sideways scrolling`).toBe(false);
}

test('every screen fits phones and tablets', async ({ page, app, viewport }) => {
    await login(page, app, 'admin');
    await startReceipt(page, 'Velmi dlouhý název položky, který se musí zalomit', '1', '12345');
    await page.getByLabel('Odběratel', { exact: true }).fill('Odběratel s dlouhým jménem a.s.');
    await page.getByLabel('Adresa', { exact: true }).fill('Dlouhá ulice 1234/56, 110 00 Praha 1');
    await page.getByRole('button', { name: 'Vystavit', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Poslat e-mailem' })).toBeVisible();
    const receipt = new URL(page.url()).pathname;

    const widths = viewport!.width < 768 ? [375, 390] : [768, 1024];
    for (const width of widths) {
        await page.setViewportSize({ width, height: viewport!.height });
        for (const path of [...screens, receipt]) {
            await page.goto(path);
            await expect(page.getByRole('heading', { level: 1 })).toBeVisible();
            await expectFits(page, `${path} at ${width}px`);
        }
    }

    await page.goto('/documents');
    const menu = await openMenu(page);
    await menu.getByRole('link', { name: 'Certifikáty' }).click();
    await expect(page.getByRole('heading', { name: 'Certifikáty' })).toBeVisible();
    await expect(menu).toBeHidden();
});

test('a receipt can be queued for e-mail from its page', async ({ page, app }) => {
    await login(page, app, 'user');
    await startReceipt(page, 'Čaj', '1', '45');
    await page.getByRole('button', { name: 'Vystavit', exact: true }).click();
    await page.getByLabel('E-mail pro zaslání dokladu').fill('zakaznik@example.test');
    await page.getByRole('button', { name: 'Poslat e-mailem' }).click();

    await expect(page.getByText('E-mail s dokladem je zařazený k odeslání.')).toBeVisible();
    await expect(page.getByText('E-mail odběratele: zakaznik@example.test')).toBeVisible();
});
