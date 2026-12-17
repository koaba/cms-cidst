import { expect } from '@playwright/test';

// Memes valeurs que database/seeders/E2eSeeder.php.
export const admin = { email: 'e2e@example.test', password: 'mot-de-passe-e2e', code: '4242' };

export async function login(page, password = admin.password) {
    await page.goto('/login');
    await page.locator('#email').fill(admin.email);
    await page.locator('#password').fill(password);
    await Promise.all([
        page.waitForResponse((response) => response.request().method() === 'POST' && new URL(response.url()).pathname === '/login'),
        page.locator('#password').press('Enter'),
    ]);
    await page.waitForLoadState();
}

export async function expectDashboard(page) {
    await expect(page).toHaveURL(/\/admin$/);
    await expect(page.getByRole('heading', { level: 1, name: 'Tableau de bord' })).toBeVisible();
}
