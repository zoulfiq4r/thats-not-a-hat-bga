import { expect, test } from '@playwright/test';

async function openGame(page, direction = 'clockwise') {
    await page.goto(`/tests/e2e/fixtures/index.html?arrow=${direction}`);
    await expect(page.locator('#tnh-table')).toBeVisible();
}

test('draw shows the card during inspection, then passes to the arrow-selected receiver', async ({ page }) => {
    await openGame(page);
    await page.getByRole('button', { name: 'Draw a card' }).click();
    await expect(page.locator('#tnh-hand-flip-48')).toBeVisible();
    await expect(page.locator('#tnh-picker')).toBeHidden();

    await expect(page.locator('#tnh-picker')).toHaveClass(/tnh-picker--open/, { timeout: 7000 });
    await page.locator('#tnh-picker-search').fill('Wallet');
    await page.locator('#tnh-picker-custom-btn').click();
    await expect.poll(() => page.evaluate(() => Number(globalThis.__game.gamedatas.current_receiver))).toBe(2);
    await expect(page.getByRole('button', { name: 'Accept', exact: true })).toBeVisible();
    await expect(page.getByRole('button', { name: "That's not a Hat!" })).toBeVisible();
});

test('custom-name search handles Unicode spacing and keeps fuzzy matches optional', async ({ page }) => {
    await openGame(page);
    await page.evaluate(() => globalThis.__enterState('PassCard', {}, 1, true));
    await page.getByRole('button', { name: 'Pass Gift' }).click();
    await page.locator('#tnh-picker-search').fill('T\u00a0shirt');
    await expect(page.locator('#tnh-picker-custom-btn')).toContainText('T-shirt');
    await page.locator('#tnh-picker-custom-btn').click();
    await expect.poll(() => page.evaluate(() => globalThis.__lastAction.args.announcedCardType)).toBe(3);

    await openGame(page);
    await page.evaluate(() => globalThis.__enterState('PassCard', {}, 1, true));
    await page.getByRole('button', { name: 'Pass Gift' }).click();
    await page.locator('#tnh-picker-search').fill('Duk');
    await expect(page.locator('#tnh-picker-custom')).toContainText('Duck');
    await page.locator('#tnh-picker-custom-btn').click();
    await expect.poll(() => page.evaluate(() => globalThis.__lastAction.args.announcedCustomName)).toBe('Duk');
});

test('accept and challenge actions reveal the card and update the visible penalty', async ({ page }) => {
    await openGame(page);
    await page.evaluate(() => globalThis.__enterState('PassCard', {}, 1, true));
    await page.getByRole('button', { name: 'Pass Gift' }).click();
    await page.locator('#tnh-picker-grid .tnh-picker-item').filter({ hasText: 'Hat' }).first().click();
    await expect(page.getByRole('button', { name: "That's not a Hat!" })).toBeVisible();
    await page.getByRole('button', { name: "That's not a Hat!" }).click();

    await page.evaluate(() => globalThis.__resolveChallenge({ truthful: true }));
    await expect(page.locator('#tnh-pens-2 .tnh-pen-badge')).toHaveText('1/3');
    await expect.poll(() => page.evaluate(() => globalThis.__game.gamedatas.players[2].score)).toBe(-1);
    await expect.poll(() => page.evaluate(() => globalThis.__game.gamedatas.extraTimeGranted)).toEqual([2]);
    await expect.poll(() => page.evaluate(() =>
        globalThis.__game.gamedatas.cards.some(
            (card) => card.location === 'penalty' && Number(card.location_arg) === 2 && Number(card.type) === 1,
        ),
    )).toBe(true);
});

test('counter-clockwise passing, penalty-limit end state, and inactive action gating', async ({ page }) => {
    await openGame(page, 'counter-clockwise');
    await page.evaluate(() => globalThis.__seedPenalties(3, 2));
    await page.evaluate(() => globalThis.__enterState('PassCard', {}, 1, true));
    await page.getByRole('button', { name: 'Pass Gift' }).click();
    await page.locator('#tnh-picker-grid .tnh-picker-item').filter({ hasText: 'Hat' }).first().click();
    await expect.poll(() => page.evaluate(() => Number(globalThis.__game.gamedatas.current_receiver))).toBe(3);
    await page.getByRole('button', { name: "That's not a Hat!" }).click();
    await page.evaluate(() => globalThis.__resolveChallenge({ truthful: true }));

    await expect(page.getByRole('heading', { name: 'Game over' })).toBeVisible();
    await expect(page.locator('#tnh-pens-3 .tnh-pen-badge')).toHaveText('3/3');
    await expect(page.getByRole('button', { name: 'Draw a card' })).toHaveCount(0);
    expect(await page.evaluate(() => globalThis.__tryOutOfTurnAction(1))).toBe(false);
    expect(await page.evaluate(() => globalThis.__lastServerError)).toBe('You are not the active player');
});

test('the zombie draw flow is deterministic and rejects an out-of-turn actor', async ({ page }) => {
    await openGame(page);
    await page.evaluate(() => globalThis.__simulateZombieDraw(1));
    await expect(page.locator('#tnh-hand-flip-48')).toBeVisible();
    await expect(page.locator('#tnh-picker')).toBeHidden();
    expect(await page.evaluate(() => globalThis.__lastServerError)).toBeNull();

    expect(await page.evaluate(() => globalThis.__tryOutOfTurnAction(3))).toBe(false);
    expect(await page.evaluate(() => globalThis.__lastServerError)).toBe('You are not the active player');
});
