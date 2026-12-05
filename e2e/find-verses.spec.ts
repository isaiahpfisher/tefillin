import { expect, test } from '@playwright/test';

// The fake finder knows "armor": Ephesians 6:10–18 and 2 Corinthians 10:3–5.
test('a description finds passages to tick and add', async ({ page }) => {
    await page.goto('/register');
    await page.getByLabel('Name').fill('Test Finder');
    await page
        .getByLabel('Email address')
        .fill(`finder-${Date.now()}@example.com`);
    await page.locator('#password').fill('password');
    await page.locator('#password_confirmation').fill('password');
    await page.getByRole('button', { name: 'Create account' }).click();
    await expect(page).toHaveURL(/dashboard/);

    await page.goto('/library/add');
    await page
        .getByLabel('Type a reference or what you’re looking for')
        .fill('armor of God');
    // The preview sees it isn't a reference, and offers a search instead.
    await page.getByRole('button', { name: 'Find passages' }).click();

    await expect(page).toHaveURL(/find=armor/);
    await expect(page.getByText('Ephesians 6:10–18 · KJV')).toBeVisible();
    await expect(page.getByText(/Finally, my brethren/)).toBeVisible();
    await expect(
        page.getByRole('button', { name: 'Add 2 passages (12 verses)' }),
    ).toBeVisible();

    await page
        .getByRole('checkbox', { name: 'Add 2 Corinthians 10:3–5' })
        .click();
    await page
        .getByRole('button', { name: 'Add 1 passage (9 verses)' })
        .click();

    await expect(page).toHaveURL(/\/library\/KJV\/49\/6/);
    await expect(page.getByText('Added 9 verses.')).toBeVisible();
});
