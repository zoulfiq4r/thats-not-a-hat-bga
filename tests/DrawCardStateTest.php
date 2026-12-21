<?php

declare(strict_types=1);

require_once __DIR__ . '/Support/TestRunner.php';
require_once __DIR__ . '/Support/BgaTestHarness.php';

use Bga\GameFramework\UserException;
use Bga\Games\ThatIsNotAHatGameProject\States\DrawCard;
use Bga\Games\ThatIsNotAHatGameProject\States\EndScore;
use Bga\Games\ThatIsNotAHatGameProject\States\PassCard;
use Tests\Support\FakeGame;
use Tests\Support\TestRunner;

TestRunner::suite('DrawCard State', function ($suite): void {
    $suite->test('getArgs reports canDraw true and exact remaining deckCount', function (): void {
        $game = new FakeGame();
        $game->fakeDeck->addCard(1, 1, 'deck', 1);
        $game->fakeDeck->addCard(2, 2, 'deck', 2);

        $state = new DrawCard($game);
        TestRunner::expectSame(['canDraw' => true, 'deckCount' => 2], $state->getArgs());

        $game->fakeDeck->cards = [];
        TestRunner::expectSame(['canDraw' => false, 'deckCount' => 0], $state->getArgs());
    });

    $suite->test('actDrawCard transitions directly to EndScore when deck is empty', function (): void {
        $game = new FakeGame();
        $game->fakeDeck->addCard(10, 1, 'hand', 1, 0, 0, 1);

        $state = new DrawCard($game);
        $next = $state->actDrawCard(1, $state->getArgs());

        TestRunner::expectSame(EndScore::class, $next);
        TestRunner::expectCount(0, $game->fakeNotify->events);
    });

    $suite->test('actDrawCard draws top card face-up, selects oldest card as pending_card_id, clears old announcement, and notifies', function (): void {
        $game = new FakeGame();
        $game->setGameStateValue('next_card_received_order', 3);
        $game->setGameStateValue('announced_card_type', 4);
        $game->bga->globals->set('announced_card_name', 'StaleGift');

        // Existing card in player 1 hand (oldest)
        $game->fakeDeck->addCard(10, 1, 'hand', 1, 0, 0, 1);
        // Deck cards: 20 is next top after draw (location_arg 5), 21 is top (location_arg 10)
        $game->fakeDeck->addCard(20, 8, 'deck', 5, 3);  // Shoe, RW (arrow=-1, color=white)
        $game->fakeDeck->addCard(21, 5, 'deck', 10, 2); // Duck, RB (arrow=-1, color=black)

        $state = new DrawCard($game);
        $next = $state->actDrawCard(1, $state->getArgs());

        TestRunner::expectSame(PassCard::class, $next);

        // Drawn card 21 is in player 1 hand face-up with received_order 4
        $drawn = $game->fakeDeck->cards[21];
        TestRunner::expectSame('hand', $drawn['location']);
        TestRunner::expectSame(1, $drawn['location_arg']);
        TestRunner::expectSame(0, $drawn['card_is_face_down']);
        TestRunner::expectSame(4, $drawn['card_received_order']);

        // Pending card is oldest card (10), not newly drawn card (21)
        TestRunner::expectSame(10, $game->getGameStateValue('pending_card_id'));
        TestRunner::expectSame(0, $game->getGameStateValue('announced_card_type'));
        TestRunner::expectSame('', $game->bga->globals->get('announced_card_name'));

        // Notification carries card details + new deck top back
        $event = $game->fakeNotify->lastEvent();
        TestRunner::expectNotNull($event);
        TestRunner::expectSame('cardDrawn', $event['event']);
        TestRunner::expectSame(1, $event['args']['player_id']);
        TestRunner::expectSame(21, $event['args']['card_id']);
        TestRunner::expectSame(5, $event['args']['card_type']);
        TestRunner::expectSame(4, $event['args']['card_received_order']);
        TestRunner::expectSame(-1, $event['args']['arrow']);
        TestRunner::expectSame('black', $event['args']['arrow_color']);
        TestRunner::expectSame(-1, $event['args']['deck_top_arrow']);
        TestRunner::expectSame('white', $event['args']['deck_top_arrow_color']);
        TestRunner::expectTrue(count($game->fakeLogger->lines) > 0, 'Expected ActionLogger trace entry');
    });

    $suite->test('actDrawCard throws UserException when player has no existing card to pass', function (): void {
        $game = new FakeGame();
        $game->fakeDeck->addCard(21, 5, 'deck', 10, 0);

        $state = new DrawCard($game);
        TestRunner::expectException(
            UserException::class,
            fn () => $state->actDrawCard(1, $state->getArgs()),
            'no card available to pass'
        );
    });

    $suite->test('actDrawCard throws UserException if pickCard unexpectedly returns null', function (): void {
        $game = new FakeGame();
        $game->fakeDeck->addCard(10, 1, 'hand', 1, 0, 0, 1);
        $game->fakeDeck->addCard(21, 5, 'deck', 10, 0);
        $game->fakeDeck->forcePickNull = true;

        $state = new DrawCard($game);
        TestRunner::expectException(
            UserException::class,
            fn () => $state->actDrawCard(1, $state->getArgs()),
            'No cards remain in the deck'
        );
    });

    $suite->test('zombie delegates to actDrawCard for the timed-out player', function (): void {
        $game = new FakeGame();
        $game->fakeDeck->addCard(10, 1, 'hand', 2, 0, 0, 1);
        $game->fakeDeck->addCard(21, 7, 'deck', 10, 1);

        $state = new DrawCard($game);
        $next = $state->zombie(2);

        TestRunner::expectSame(PassCard::class, $next);
        TestRunner::expectSame(10, $game->getGameStateValue('pending_card_id'));
        TestRunner::expectSame('hand', $game->fakeDeck->cards[21]['location']);
        TestRunner::expectSame(2, $game->fakeDeck->cards[21]['location_arg']);
    });
});

TestRunner::runIfEntryPoint(__FILE__);

