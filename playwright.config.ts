import { defineConfig, devices } from '@playwright/test';

// Failure prompts can contain an accessibility snapshot of a filled-in login/2FA form.
process.env.PLAYWRIGHT_NO_COPY_PROMPT = '1';

export default defineConfig({
    testDir: './tests/browser',
    outputDir: './tests/browser/.results',
    preserveOutput: 'never',
    forbidOnly: Boolean(process.env.CI),
    timeout: 60_000,
    reporter: 'list',
    use: {
        locale: 'cs-CZ',
        timezoneId: 'Europe/Prague',
        serviceWorkers: 'block',
        trace: 'off',
        screenshot: 'off',
        video: 'off',
    },
    projects: [
        { name: 'chromium', use: { ...devices['Desktop Chrome'] } },
        { name: 'mobile-webkit', testMatch: '**/mobile.spec.ts', use: { ...devices['iPhone 13'] } },
    ],
});
