import { expect, test as base, type Page } from '@playwright/test';
import { execFileSync, spawn } from 'node:child_process';
import { randomBytes, randomUUID } from 'node:crypto';
import { once } from 'node:events';
import { access, mkdir, rm, writeFile } from 'node:fs/promises';
import { resolve } from 'node:path';
import { createInterface } from 'node:readline';

type Credentials = { password: string; code: string };
type App = Credentials & { origin: string };

export const test = base.extend<{ app: App }>({
    // eslint-disable-next-line no-empty-pattern -- Playwright requires destructuring even without fixture dependencies.
    app: async ({}, use) => {
        await access('public/build/manifest.json');
        const runtime = resolve('tests/browser/.runtime', randomUUID());
        await mkdir(runtime, { recursive: true, mode: 0o700 });
        try {
            await mkdir(`${runtime}/framework/views`, { recursive: true });
            await mkdir(`${runtime}/fonts`);
            await writeFile(`${runtime}/db.sqlite`, '', { flag: 'wx' });
            // Do not inherit a developer's .env, cached configuration, credentials or service URLs.
            const env = {
                PATH: process.env.PATH,
                TMPDIR: runtime,
                BROWSER_RUNTIME: runtime,
                APP_ENV: 'testing',
                APP_KEY: `base64:${randomBytes(32).toString('base64')}`,
                APP_CONFIG_CACHE: `${runtime}/config.php`,
                APP_ROUTES_CACHE: `${runtime}/routes.php`,
                APP_EVENTS_CACHE: `${runtime}/events.php`,
                DB_CONNECTION: 'sqlite',
                DB_DATABASE: `${runtime}/db.sqlite`,
                CACHE_STORE: 'database',
                SESSION_DRIVER: 'database',
                QUEUE_CONNECTION: 'sync',
                MAIL_MAILER: 'array',
                LOG_CHANNEL: 'single',
                TWO_FACTOR_ENABLED: 'true',
                TWO_FACTOR_REQUIRED: 'true',
                REGISTRATION_ENABLED: 'false',
                APP_LOCALE: 'cs',
                APP_FALLBACK_LOCALE: 'en',
                INERTIA_SSR_ENABLED: 'false',
            };
            const credentials: Credentials = JSON.parse(
                execFileSync('php', ['tests/browser/seed.php'], { env, encoding: 'utf8' }),
            );
            const server = spawn('php', ['-S', '127.0.0.1:0', '-t', 'public', 'tests/browser/router.php'], {
                env,
                stdio: ['ignore', 'ignore', 'pipe'],
            });
            const closed = once(server, 'close');
            try {
                const lines = createInterface({ input: server.stderr });
                for await (const line of lines) {
                    const origin = line.match(
                        /Development Server \((http:\/\/127\.0\.0\.1:\d+)\) started/,
                    )?.[1];
                    if (origin) {
                        await use({ origin, ...credentials });
                        return;
                    }
                }
                throw new Error('PHP did not start a loopback test server.');
            } finally {
                server.kill();
                await closed;
            }
        } finally {
            await rm(runtime, { recursive: true, force: true });
        }
    },
    baseURL: async ({ app }, use) => use(app.origin),
    context: async ({ context, app }, use) => {
        const blocked = new Set<string>();
        await context.route('**/*', async (route) => {
            const target = new URL(route.request().url());
            if (target.origin === app.origin) {
                await route.continue();
            } else {
                blocked.add(target.origin);
                await route.abort();
            }
        });
        await context.routeWebSocket('**/*', (socket) => socket.close());
        await use(context);
        expect([...blocked], 'Unexpected outbound requests').toEqual([]);
    },
});

export { expect };

export async function login(page: Page, app: App, role: 'admin' | 'user') {
    await page.goto('/documents');
    await expect(page.getByRole('heading', { name: 'Přihlášení' })).toBeVisible();
    await page.getByLabel('E-mail', { exact: true }).fill(`${role}@example.test`);
    await page.getByLabel('Heslo').fill(app.password);
    await page.getByRole('button', { name: 'Přihlásit' }).click();
    if (role === 'admin') {
        await page.getByLabel('Kód z aplikace').fill(app.code);
        await page.getByRole('button', { name: 'Ověřit' }).click();
    }
    await chooseCompany(page, 'Pražská kavárna');
}

export async function chooseCompany(page: Page, name: string) {
    await expect(page.getByRole('heading', { name: 'Výběr firmy' })).toBeVisible();
    await page.getByRole('article', { name }).getByRole('button', { name: 'Vybrat' }).click();
    await expect(page.getByRole('heading', { name: 'Dnešní doklady' })).toBeVisible();
}

/** Opens the navigation menu and returns it. */
export async function openMenu(page: Page) {
    await page.getByRole('button', { name: 'Menu', exact: true }).click();
    const menu = page.getByRole('navigation', { name: 'Účet' });
    await expect(menu).toBeVisible();

    return menu;
}

export async function startReceipt(page: Page, item: string, quantity: string, price: string) {
    await page.getByRole('link', { name: 'Vystavit', exact: true }).click();
    await page.getByLabel('Položka', { exact: true }).fill(item);
    await page.getByLabel('Mn.', { exact: true }).fill(quantity);
    await page.getByLabel('Kč', { exact: true }).fill(price);
}
