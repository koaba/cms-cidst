import { expect, test } from '@playwright/test';
import { expectDashboard, login } from './support.js';

test('le bon mot de passe ouvre le tableau de bord', async ({ page }) => {
    await login(page);
    await expectDashboard(page);
});

test('un mauvais mot de passe laisse dehors', async ({ page }) => {
    await login(page, 'faux-mot-de-passe');
    await expect(page).toHaveURL(/\/login$/);

    await page.goto('/admin');
    await expect(page).toHaveURL(/\/login$/);
});
