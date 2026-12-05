import { expect, test } from '@playwright/test';
import type { Page } from '@playwright/test';

// Its first word is also its last.
const VERSE = 'Rejoice in the Lord alway: and again I say, Rejoice.';

let users = 0;

const round = (page: Page) =>
    page.getByRole('progressbar', { name: /^Round \d of 5$/ });

// The fake transcriber hears whatever is typed here.
const say = (page: Page, text: string) =>
    page.getByLabel('What the fake transcriber hears').fill(text);

// A new user with one verse, on its chapter page.
test.beforeEach(async ({ page }) => {
    await page.goto('/register');
    await page.getByLabel('Name').fill('Test Learner');
    await page
        .getByLabel('Email address')
        .fill(`learner${++users}-${Date.now()}@example.com`);
    await page.locator('#password').fill('password');
    await page.locator('#password_confirmation').fill('password');
    await page.getByRole('button', { name: 'Create account' }).click();
    await expect(page).toHaveURL(/dashboard/);

    await page.goto('/library/add');
    await page.locator('#references').fill('Phil 4:4');
    await page.getByRole('button', { name: 'Add for later' }).click();
    await expect(page.getByText('Added 1 verse.')).toBeVisible();

    await page.goto('/library/KJV/50/4');
});

test('learning a verse fades it over five rounds, then hands off to reciting', async ({
    page,
}) => {
    await page.getByRole('link', { name: 'Learn verse 4' }).click();
    await expect(page.getByRole('heading', { level: 1 })).toHaveText(
        'Learn Philippians 4:4 · KJV',
    );
    await expect(round(page)).toHaveAccessibleName('Round 1 of 5');

    // Claude's memory aid loads after the page. This one is the fake's.
    await expect(
        page.getByRole('button', { name: /^Stuck\? See the memory aid/ }),
    ).toBeVisible();

    await page.getByRole('button', { name: 'Start', exact: true }).click();

    // The first word alone doesn't finish the round, though it's also the last.
    await say(page, 'Rejoice');
    await page.waitForTimeout(1500);
    await expect(round(page)).toHaveAccessibleName('Round 1 of 5');

    for (const next of [2, 3, 4, 5]) {
        await say(page, VERSE);
        await expect(round(page)).toHaveAccessibleName(`Round ${next} of 5`);
    }

    // The last round starts empty: nothing is shown until it's said.
    await expect(page.getByText('Rejoice', { exact: true })).toHaveCount(0);

    await say(page, VERSE);
    await expect(
        page.getByText('You’ve said it from memory. Now recite it for real.'),
    ).toBeVisible();

    await page.getByRole('link', { name: 'Recite it for real' }).click();
    await expect(page).toHaveURL(/recitations\/new/);
    await expect(
        page.getByRole('button', { name: 'End recitation' }),
    ).toBeVisible();
});

test('the next word can be revealed, and a round moved on by hand', async ({
    page,
}) => {
    await page.getByRole('link', { name: 'Learn verse 4' }).click();
    await page.getByRole('button', { name: 'Start', exact: true }).click();

    await page.getByRole('button', { name: 'Next round' }).click();
    await expect(round(page)).toHaveAccessibleName('Round 2 of 5');

    await page.keyboard.press('Space');
    await page.keyboard.press('Space');
    await expect(round(page)).toHaveAccessibleName('Round 4 of 5');

    await page.keyboard.press('h');
    await expect(page.locator('.bg-hint')).toHaveText('Rejoice');
});

test('a new verse offers learning first', async ({ page }) => {
    await expect(page.getByRole('link', { name: 'Learn it' })).toBeVisible();
    await expect(page.getByRole('link', { name: 'Recite it' })).toBeVisible();
});
