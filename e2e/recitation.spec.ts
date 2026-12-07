import { expect, test } from '@playwright/test';
import type { Page } from '@playwright/test';

// Its first word is also its last.
const VERSE = 'Rejoice in the Lord alway: and again I say, Rejoice.';

let users = 0;

const endButton = (page: Page) =>
    page.getByRole('button', { name: 'End recitation' });
const hintButton = (page: Page) =>
    page.getByRole('button', { name: 'Hint', exact: true });
const hints = (page: Page) => page.getByText(/^Hints?:/).locator('span');

// The fake transcriber hears whatever is typed here.
const say = (page: Page, text: string) =>
    page.getByLabel('What the fake transcriber hears').fill(text);

async function start(page: Page) {
    await page.getByRole('button', { name: 'Start', exact: true }).click();
    await expect(endButton(page)).toBeVisible();
}

// A new user with one verse, ready to recite it.
test.beforeEach(async ({ page }) => {
    await page.addInitScript(() => {
        const devices = navigator.mediaDevices;
        const getUserMedia = devices.getUserMedia.bind(devices);

        devices.getUserMedia = async (constraints) => {
            const stream = await getUserMedia(constraints);

            Object.assign(window, { microphone: stream });

            return stream;
        };
    });

    await page.goto('/register');
    await page.getByLabel('Name').fill('Test Reader');
    await page
        .getByLabel('Email address')
        .fill(`reader${++users}-${Date.now()}@example.com`);
    await page.locator('#password').fill('password');
    await page.locator('#password_confirmation').fill('password');
    await page.getByRole('button', { name: 'Create account' }).click();
    await expect(page).toHaveURL(/dashboard/);

    await page.goto('/library/add');
    await page.locator('#references').fill('Phil 4:4');
    await page.getByRole('button', { name: 'Add for later' }).click();
    await expect(page.getByText('Added 1 verse.')).toBeVisible();

    await page.goto('/library/KJV/50/4');
    // A new verse leads with Learn; reciting straight away is in its menu.
    await page.getByRole('button', { name: 'More for Verse 4' }).click();
    await page
        .getByRole('menuitem', { name: 'Recite without learning' })
        .click();
    await expect(
        page.getByRole('button', { name: 'Start', exact: true }),
    ).toBeVisible();
});

test('a repeated word does not end the recitation, but finishing does', async ({
    page,
}) => {
    await say(page, 'Rejoice');
    await start(page);
    await expect(page.locator('article')).toContainText('Rejoice');

    // Longer than the 2 seconds of silence that end a finished recitation.
    await page.waitForTimeout(5000);
    await expect(endButton(page)).toBeVisible();

    await say(page, VERSE);
    await expect(
        page.getByRole('heading', { name: 'Word for word.' }),
    ).toBeVisible({ timeout: 15_000 });
    await expect(
        page.locator('article').getByText('Every word right.'),
    ).toBeVisible();
});

test('the space bar ends the recitation after clicking Hint', async ({
    page,
}) => {
    await start(page);
    await hintButton(page).click();
    await expect(hints(page)).toHaveText(['Rejoice']);

    await page.keyboard.press('Space');
    await expect(page).toHaveURL(/recitations\/(?!new)/);
});

test('H gives a hint, but browser shortcuts using H do not', async ({
    page,
}) => {
    let requests = 0;

    page.on('request', (request) => {
        requests += request.url().endsWith('/hint') ? 1 : 0;
    });

    await start(page);
    await page.keyboard.press('Meta+h');
    await page.keyboard.press('Control+h');
    await page.keyboard.press('h');
    await expect(hints(page)).toHaveText(['Rejoice']);
    expect(requests).toBe(1);
});

test('losing the microphone grades nothing until the user chooses', async ({
    page,
}) => {
    await say(page, 'Rejoice in the Lord');
    await start(page);
    await page.waitForTimeout(1500);
    await page.evaluate(() => {
        const { microphone } = window as unknown as {
            microphone: MediaStream;
        };

        microphone.getTracks().forEach((track) => track.stop());
    });

    await expect(page.getByRole('alert')).toContainText(
        'Nothing has been graded',
    );
    await expect(
        page.getByRole('button', { name: 'Start over' }),
    ).toBeVisible();

    await page.getByRole('button', { name: 'Grade what I said' }).click();
    await expect(
        page.getByRole('heading', { name: 'Not there yet.' }),
    ).toBeVisible();
});

test('results show what was said, marked up with the text', async ({
    page,
}) => {
    await say(page, 'Rejoice in the Lord always and again I Rejoice');
    await start(page);
    await page.waitForTimeout(1200);
    await endButton(page).click();

    await expect(page.getByLabel('Marks')).toContainText('1 missed');
    await expect(page.getByLabel('Marks')).toContainText('1 changed');

    const card = page.locator('article');

    // What was said is struck through, with the text written above it.
    await expect(card.locator('del.said')).toHaveText('(you said always)');
    await expect(card.locator('.correction-above').first()).toHaveText(
        '(should be alway)',
    );
    await expect(card.locator('.correction-above').last()).toContainText('say');
    // Word for word's notes only repeat the marks, so none are listed.
    await expect(card.getByRole('heading', { name: 'Notes' })).toHaveCount(0);
});

test('leaving during a recitation asks first', async ({ page }) => {
    await start(page);

    page.once('dialog', (dialog) => void dialog.dismiss());
    await page.getByRole('link', { name: /^Close/ }).click();
    await expect(endButton(page)).toBeVisible();

    page.once('dialog', (dialog) => void dialog.accept());
    await page.getByRole('link', { name: /^Close/ }).click();
    await expect(page).toHaveURL(/library/);
});

test.describe('a set of questions', () => {
    const cards = [
        ['What is the chief end of man?', 'To glorify God.'],
        ['What is God?', 'God is a Spirit, infinite and eternal.'],
        ['Are there more Gods than one?', 'There is but one only.'],
    ];
    const answers = cards.map(([, answer]) => answer);

    const question = (page: Page, card: number) =>
        page.locator('article').getByText(cards[card][0], { exact: true });
    const press = (page: Page, name: string) =>
        page.getByRole('button', { name, exact: true }).click();

    // New cards ignore Next for a moment, so it can't skip one by accident.
    const onCard = async (page: Page, card: number) => {
        await expect(
            page.getByText(`Card ${card + 1} of 3`, { exact: true }),
        ).toBeVisible();
        await expect(question(page, card)).toBeVisible();
        // The first card also shows before recording starts.
        await expect(hintButton(page)).toBeVisible();
        await page.waitForTimeout(1100);
    };

    test.beforeEach(async ({ page }) => {
        await page.goto('/library/texts/new');
        await page
            .getByLabel('Paste your text')
            .fill(cards.map(([q, a]) => `Q. ${q}\nA. ${a}`).join('\n\n'));
        await press(page, 'Continue');
        await page.getByLabel('Title').fill('Catechism');
        await press(page, 'Save 3 items');
        await page.getByRole('link', { name: /^Recite all/ }).click();
        await expect(question(page, 0)).toBeVisible();
    });

    test('shows one card at a time, and reading it aloud is fine', async ({
        page,
    }) => {
        await expect(question(page, 1)).toBeHidden();
        await page.getByRole('button', { name: 'Start', exact: true }).click();

        for (const [card, [prompt, answer]] of cards.entries()) {
            await onCard(page, card);
            await say(page, `${prompt} ${answer}`);
            // The question is shown as said, and nothing from the last card.
            await expect(page.locator('article .ruled-lines')).toHaveText(
                `${prompt} ${answer}`,
            );
            await press(page, card < 2 ? 'Next card' : 'Finish');
        }

        await expect(
            page.getByRole('heading', { name: '3 of 3 cards passed.' }),
        ).toBeVisible({ timeout: 15_000 });

        // One card at a time, each under its own tab.
        await expect(page.getByRole('tab')).toHaveCount(3);
        await expect(page.locator('article:visible')).toHaveCount(1);

        // The card is what was said: all correct, so nothing is marked, and
        // the transcript isn't repeated below it.
        const card = page.locator('article:visible');

        await expect(card.locator('.ruled-lines')).toHaveText(answers[0]);
        await expect(card.locator('del.said')).toHaveCount(0);
        await expect(
            page.getByRole('region', { name: 'What you said' }),
        ).toHaveCount(0);

        await page.getByRole('tab', { name: /^Card 2/ }).click();
        await expect(card.locator('.ruled-lines')).toHaveText(answers[1]);
    });

    test('goes to the next card by itself after an answer', async ({
        page,
    }) => {
        await page.getByRole('button', { name: 'Start', exact: true }).click();
        await onCard(page, 0);
        await say(page, answers[0]);
        await expect(page.getByText('Card 2 of 3')).toBeVisible({
            timeout: 10_000,
        });

        // Pressed just as the card changed, so it's ignored.
        await page.locator('body').press('Space');
        await page.waitForTimeout(500);
        await expect(page.getByText('Card 2 of 3')).toBeVisible();
    });

    test('a card that is not known is the only one missed', async ({
        page,
    }) => {
        await page.getByRole('button', { name: 'Start', exact: true }).click();
        await onCard(page, 0);
        await say(page, answers[0]);
        await press(page, 'Next card');
        await onCard(page, 1);
        await press(page, 'I don’t know');
        await onCard(page, 2);
        await say(page, answers[2]);
        await press(page, 'Finish');

        await expect(
            page.getByRole('heading', { name: '2 of 3 cards passed.' }),
        ).toBeVisible({ timeout: 15_000 });
        // Hidden tabs included.
        await expect(page.getByText('Every word right.')).toHaveCount(2);
        await expect(
            page.getByRole('link', { name: 'Learn it again' }),
        ).toBeVisible();
        await expect(
            page.getByText('You didn’t answer this card.'),
        ).toHaveCount(1);
    });

    test('stopping early grades only the cards already answered', async ({
        page,
    }) => {
        await page.getByRole('button', { name: 'Start', exact: true }).click();
        await onCard(page, 0);
        await expect(
            page.getByRole('button', { name: /^Stop after/ }),
        ).toBeHidden();
        await say(page, answers[0]);
        await press(page, 'Next card');
        await onCard(page, 1);
        await press(page, 'Stop after card 1');

        await expect(
            page.getByRole('heading', { name: 'Word for word.' }),
        ).toBeVisible({ timeout: 15_000 });
        await expect(page.getByText(/You stopped early. The 2/)).toBeVisible();
    });

    test('a failed answer is sent again at the end', async ({ page }) => {
        let failures = 0;

        await page.route('**/answers/0', async (route) => {
            if (failures++ === 0) {
                await route.fulfill({ status: 503, json: {} });
            } else {
                await route.continue();
            }
        });

        await page.getByRole('button', { name: 'Start', exact: true }).click();

        for (const [card, answer] of answers.entries()) {
            await onCard(page, card);
            await say(page, answer);
            await press(page, card < 2 ? 'Next card' : 'Finish');
        }

        await expect(
            page.getByRole('heading', { name: '3 of 3 cards passed.' }),
        ).toBeVisible({ timeout: 15_000 });
        expect(failures).toBe(2);
    });
});
