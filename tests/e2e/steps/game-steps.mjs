import assert from 'node:assert/strict';
import { After, AfterAll, Before, BeforeAll, Given, Then, When, setDefaultTimeout, setWorldConstructor, World } from '@cucumber/cucumber';
import { chromium } from '@playwright/test';
import { listenLocalServer } from '../server.mjs';

let browser;
let fixtureServer;
let baseUrl;

setDefaultTimeout(15_000);

class GameWorld extends World {
    async openGame(direction = 'clockwise') {
        await this.page.goto(`${baseUrl}/tests/e2e/fixtures/index.html?arrow=${encodeURIComponent(direction)}`);
        await this.page.locator('#tnh-table').waitFor();
    }
}

setWorldConstructor(GameWorld);

BeforeAll(async () => {
    ({ server: fixtureServer, url: baseUrl } = await listenLocalServer());
    browser = await chromium.launch();
});

AfterAll(async () => {
    await browser?.close();
    if (fixtureServer) {
        await new Promise((resolve, reject) => fixtureServer.close((error) => error ? reject(error) : resolve()));
    }
});

Before(async function () {
    this.page = await browser.newPage();
});

After(async function () {
    await this.page?.close();
});

Given('a local three-player game is loaded with a {string} arrow', async function (direction) {
    await this.openGame(direction);
});

Given('the receiver already has two penalty cards', async function () {
    await this.page.evaluate(() => globalThis.__seedPenalties(2, 2));
});

When('the active player draws a card', async function () {
    await this.page.getByRole('button', { name: 'Draw a card' }).click();
    await this.page.locator('#tnh-hand-flip-48').waitFor();
});

Then('the drawn card is visible during the inspection delay', async function () {
    await this.page.locator('#tnh-hand-flip-48').waitFor({ state: 'visible' });
    await this.page.locator('#tnh-picker').waitFor({ state: 'hidden' });
    assert.equal(
        await this.page.evaluate(() =>
            globalThis.__game.gamedatas.cards.length + globalThis.__game.gamedatas.deck_count
        ),
        48,
    );
    await this.page.waitForTimeout(5100);
});

Then('the declaration picker opens automatically', async function () {
    await this.page.locator('#tnh-picker.tnh-picker--open').waitFor();
});

When('the active player opens the declaration picker', async function () {
    if (await this.page.getByRole('button', { name: 'Pass Gift' }).count() === 0) {
        await this.page.evaluate(() => globalThis.__enterState('PassCard', {}, 1, true));
    }
    await this.page.getByRole('button', { name: 'Pass Gift' }).click();
    await this.page.locator('#tnh-picker.tnh-picker--open').waitFor();
});

When('the active player announces the custom gift {string}', async function (name) {
    await this.page.locator('#tnh-picker-search').fill(name);
    await this.page.locator('#tnh-picker-custom-btn').click();
    await this.page.evaluate(() => globalThis.__waitForServer());
});

When('the active player announces the known card {string}', async function (name) {
    await this.page.locator('#tnh-picker-grid .tnh-picker-item')
        .filter({ hasText: name }).first().click();
    await this.page.evaluate(() => globalThis.__waitForServer());
});

Then('the gift reaches player {int} following its arrow', async function (playerId) {
    await this.page.waitForFunction((id) =>
        Number(globalThis.__game.gamedatas.current_receiver) === id, playerId);
    assert.equal(
        await this.page.evaluate(() => Number(globalThis.__game.gamedatas.gamestate.active_player)),
        playerId,
    );
});

Then('the receiver can accept or challenge', async function () {
    await this.page.getByRole('button', { name: 'Accept', exact: true }).waitFor();
    await this.page.getByRole('button', { name: "That's not a Hat!" }).waitFor();
});

When('the receiver accepts the gift', async function () {
    await this.page.getByRole('button', { name: 'Accept', exact: true }).click();
    await this.page.evaluate(() => globalThis.__waitForServer());
});

Then('the accept action is sent and the receiver prepares their next pass', async function () {
    assert.deepEqual(
        await this.page.evaluate(() => globalThis.__lastAction),
        { name: 'actAccept', args: {} },
    );
    await this.page.getByRole('button', { name: 'Pass Gift' }).waitFor();
    assert.equal(
        await this.page.evaluate(() => Number(globalThis.__game.gamedatas.gamestate.active_player)),
        2,
    );
});

When('they search for {string}', async function (query) {
    await this.page.locator('#tnh-picker-search').fill(query);
});

Then('the picker recognizes the exact normalized card as {string}', async function (name) {
    await this.page.getByRole('button', { name: new RegExp(`Select "${name}"`) }).waitFor();
});

When('they choose the matching card', async function () {
    await this.page.locator('#tnh-picker-custom-btn').click();
    await this.page.evaluate(() => globalThis.__waitForServer());
});

Then('the announcement is sent as card type {int}', async function (cardType) {
    const action = await this.page.evaluate(() => globalThis.__lastAction);
    assert.equal(action.name, 'actAnnounceCard');
    assert.equal(action.args.announcedCardType, cardType);
});

Then('the picker suggests {string} without rewriting the custom text', async function (suggestion) {
    await this.page.locator('#tnh-picker-custom').waitFor({ state: 'visible' });
    await this.page.getByText(new RegExp(`Did you mean ${suggestion}`)).waitFor();
});

When('they keep {string} as a custom gift name', async function (name) {
    await this.page.locator('#tnh-picker-custom-btn').click();
    await this.page.evaluate(() => globalThis.__waitForServer());
    this.expectedCustomName = name;
});

Then('the custom announcement {string} is sent unchanged', async function (name) {
    const action = await this.page.evaluate(() => globalThis.__lastAction);
    assert.equal(action.args.announcedCardType, 0);
    assert.equal(action.args.announcedCustomName, name);
    assert.equal(name, this.expectedCustomName);
});

When('they try to announce a name containing only a zero-width space', async function () {
    await this.page.locator('#tnh-picker-search').fill('\u200b');
    await this.page.locator('#tnh-picker-custom-btn').click();
    await this.page.evaluate(() => globalThis.__waitForServer());
});

Then('the simulated server rejects the empty effective gift name', async function () {
    assert.equal(
        await this.page.evaluate(() => globalThis.__lastServerError),
        'Please select a card or type a gift name',
    );
});

When('the receiver challenges the gift', async function () {
    await this.page.getByRole('button', { name: "That's not a Hat!" }).click();
    await this.page.evaluate(() => globalThis.__waitForServer());
});

When('the simulated server reveals the truthful card', async function () {
    await this.page.evaluate(() => globalThis.__resolveChallenge({ truthful: true }));
});

Then('the receiver has one penalty and a score of minus one', async function () {
    await this.page.locator('#tnh-pens-2 .tnh-pen-badge').getByText('1/3').waitFor();
    const result = await this.page.evaluate(() => ({
        score: globalThis.__game.gamedatas.players[2].score,
        revealed: globalThis.__game.gamedatas.cards.some(
            (card) => card.location === 'penalty' && Number(card.location_arg) === 2 && Number(card.type) === 1,
        ),
    }));
    assert.equal(result.score, -1);
    assert.equal(result.revealed, true);
});

Then('the penalized player receives slow-turn time', async function () {
    assert.deepEqual(
        await this.page.evaluate(() => globalThis.__game.gamedatas.extraTimeGranted),
        [2],
    );
});

Then('the game enters its end-score state', async function () {
    await this.page.getByRole('heading', { name: 'Game over' }).waitFor();
    await this.page.locator('#tnh-pens-2 .tnh-pen-badge').getByText('3/3').waitFor();
});

Then('inactive players cannot perform a game action', async function () {
    assert.equal(await this.page.getByRole('button', { name: 'Draw a card' }).count(), 0);
    const result = await this.page.evaluate(() => globalThis.__tryOutOfTurnAction(1));
    assert.equal(result, false);
    assert.equal(
        await this.page.evaluate(() => globalThis.__lastServerError),
        'You are not the active player',
    );
});

When('the active player disconnects during the draw state', async function () {
    await this.page.evaluate(() => globalThis.__simulateZombieDraw(1));
});

Then('the zombie transition draws a card for the active player', async function () {
    await this.page.locator('#tnh-hand-flip-48').waitFor();
    await this.page.locator('#tnh-picker').waitFor({ state: 'hidden' });
    assert.equal(
        await this.page.evaluate(() => globalThis.__lastServerError),
        null,
    );
});

Then('an out-of-turn action is rejected', async function () {
    assert.equal(await this.page.evaluate(() => globalThis.__tryOutOfTurnAction(3)), false);
    assert.equal(
        await this.page.evaluate(() => globalThis.__lastServerError),
        'You are not the active player',
    );
});
