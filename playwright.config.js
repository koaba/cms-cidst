import { defineConfig, devices } from '@playwright/test';

// Tests navigateur : lances par .github/workflows/e2e.yml sur une base SQLite jetable.
const url = 'http://127.0.0.1:8123';

export default defineConfig({
    testDir: 'tests/e2e',
    // Une seule base partagee : les tests passent l'un apres l'autre.
    workers: 1,
    forbidOnly: !!process.env.CI,
    reporter: [['list'], ['html', { open: 'never' }]],
    use: {
        ...devices['Desktop Chrome'],
        baseURL: url,
        trace: 'retain-on-failure',
        screenshot: 'only-on-failure',
    },
    webServer: {
        command: process.env.E2E_SERVER ?? 'php artisan serve --host=127.0.0.1 --port=8123',
        url: `${url}/login`,
        timeout: 60_000,
    },
});
