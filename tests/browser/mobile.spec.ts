import { expect, login, startReceipt, test } from './fixtures';

test('navigace, příprava PDF a předání dokladu k tisku', async ({ page, context, browserName, app }) => {
    await login(page, app, 'user');
    const today = page.getByRole('link', { name: 'Dnes' });
    await expect(today).toBeInViewport();
    await expect(page.getByRole('link', { name: 'Vystavit' })).toBeInViewport();
    await startReceipt(page, 'Čaj s sebou', '1', '45');
    await page.getByRole('button', { name: 'Vystavit', exact: true }).click();
    const number = page.getByRole('heading', { name: /^PH\d{6}$/ });
    await expect(number).toBeVisible();
    const name = await number.innerText();
    const pdfUrl = `${page.url()}/pdf?present=1`;
    const share = page.getByRole('button', { name: 'Sdílet / tisk' });
    await expect(share).toBeDisabled();
    const pdfResponse = page.waitForResponse(pdfUrl);
    await page.getByRole('button', { name: 'Připravit PDF pro tisk' }).click();
    const pdf = await pdfResponse;
    expect(pdf.status()).toBe(200);
    expect(pdf.headers()['content-type']).toBe('application/pdf');
    expect((await pdf.body()).subarray(0, 5).toString()).toBe('%PDF-');
    await expect(share).toBeEnabled();

    if (browserName === 'webkit') {
        // Inspect the file handed to the native sharing UI rather than opening an OS dialog.
        await page.evaluate(() => {
            Object.defineProperty(navigator, 'canShare', {
                value: (data: ShareData) => data.files?.length === 1,
            });
            Object.defineProperty(navigator, 'share', {
                value: async (data: ShareData) => {
                    const file = data.files![0];
                    document.body.dataset.shared = JSON.stringify([
                        file.name,
                        file.type,
                        await file.slice(0, 5).text(),
                    ]);
                },
            });
        });
        await share.click();
        await expect(page.locator('body')).toHaveAttribute(
            'data-shared',
            JSON.stringify([`${name}.pdf`, 'application/pdf', '%PDF-']),
        );
        await page.setViewportSize({ width: 844, height: 390 });
        await expect(today).toBeInViewport();
        await expect(page.getByRole('link', { name: 'Vystavit' })).toBeInViewport();
    } else {
        await page.evaluate(() => Object.defineProperty(navigator, 'canShare', { value: () => false }));
        const opened = context.waitForEvent(
            'request',
            (request) => request.isNavigationRequest() && request.url() === pdfUrl,
        );
        await share.click();
        await opened;
    }

    await today.click();
    await expect(page.getByRole('heading', { name: 'Dnešní doklady' })).toBeVisible();
    await expect(page.getByLabel(name, { exact: true })).toContainText('45,00');
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);
});
