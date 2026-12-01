import { defineConfig, devices } from '@playwright/test'

/**
 * Normalisiert die Basis-URL und entfernt einen abschließenden Schrägstrich.
 *
 * @param value Rohwert aus `PLAYWRIGHT_BASE_URL` oder `APP_URL`.
 * @returns Basis-URL ohne abschließenden Schrägstrich oder ein leerer Text.
 */
function normalizeBaseUrl(value: string | undefined): string {
    return (value ?? '').trim().replace(/\/+$/, '')
}

/**
 * Baut die Optionen für den bereits im Docker-Image installierten Chromium.
 *
 * @returns Startoptionen mit konfigurierbarem Pfad zur Browser-Binärdatei.
 */
function chromiumLaunchOptions(): { executablePath: string; args: string[] } {
    return {
        executablePath:
            process.env.PLAYWRIGHT_CHROMIUM_PATH ??
            process.env.BROWSERSHOT_CHROME_PATH ??
            '/usr/bin/chromium',
        args: ['--no-sandbox', '--disable-dev-shm-usage'],
    }
}

const baseURL = normalizeBaseUrl(process.env.PLAYWRIGHT_BASE_URL ?? process.env.APP_URL)

const webServerCommand = process.env.PLAYWRIGHT_WEB_SERVER_COMMAND?.trim() ?? ''
const launchOptions = chromiumLaunchOptions()

export default defineConfig({
    testDir: './tests/e2e',
    globalSetup: './tests/e2e/global-setup.js',
    outputDir: 'build/playwright-results',
    fullyParallel: false,
    forbidOnly: Boolean(process.env.CI),
    retries: process.env.CI ? 1 : 0,
    workers: Number(process.env.PLAYWRIGHT_WORKERS ?? 1),
    timeout: 60_000,
    expect: { timeout: 15_000 },
    reporter: [['list'], ['html', { outputFolder: 'build/playwright-report', open: 'never' }]],
    use: {
        baseURL,
        launchOptions,
        trace: 'on-first-retry',
        screenshot: 'only-on-failure',
        video: process.env.PLAYWRIGHT_VIDEO === '1' ? 'retain-on-failure' : 'off',
    },
    projects: [
        {
            name: 'chromium',
            use: { ...devices['Desktop Chrome'] },
            testIgnore: /.*\.mobile\.spec\.js$/,
        },
        {
            name: 'mobile-chromium',
            use: { ...devices['Pixel 5'] },
            testMatch: /.*\.mobile\.spec\.js$/,
        },
    ],
    ...(webServerCommand
        ? {
              webServer: {
                  command: webServerCommand,
                  url: baseURL,
                  reuseExistingServer: !process.env.CI,
                  timeout: 120_000,
              },
          }
        : {}),
})
