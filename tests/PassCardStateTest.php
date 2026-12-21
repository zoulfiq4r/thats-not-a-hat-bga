<?php

declare(strict_types=1);

require_once __DIR__ . '/Support/TestRunner.php';
require_once __DIR__ . '/Support/BgaTestHarness.php';

use Bga\GameFramework\UserException;
use Bga\Games\ThatIsNotAHatGameProject\States\PassCard;
use Bga\Games\ThatIsNotAHatGameProject\States\SwitchToReceiver;
use Tests\Support\FakeGame;
use Tests\Support\TestRunner;

TestRunner::suite('PassCard State', function ($suite): void {
    $makePassGame = static function (int $owner = 1, int $arrowVariant = 0): FakeGame {
        $game = new FakeGame();
        $game->fakeDeck->addCard(101, 1, 'hand', $owner, $arrowVariant, 1, 1);
        $game->setGameStateValue('pending_card_id', 101);
        return $game;
    };

    $suite->test('getArgs returns all 44 card types and current pendingCardId', function () use ($makePassGame): void {
        $game = $makePassGame();
        $state = new PassCard($game);
        $args = $state->getArgs();

        TestRunner::expectCount(44, $args['cardTypes']);
        TestRunner::expectSame(101, $args['pendingCardId']);
    });

    $suite->test('Predefined announcement passes clockwise, updates state, notifies with i18n, and increments stats', function () use ($makePassGame): void {
        $game = $makePassGame(1, 0); // variant 0 => arrow=1 (clockwise), black
        $state = new PassCard($game);

        $next = $state->actAnnounceCard(1, 2); // Bicycle

        TestRunner::expectSame(SwitchToReceiver::class, $next);
        TestRunner::expectSame('gift', $game->fakeDeck->cards[101]['location']);
        TestRunner::expectSame(2, $game->fakeDeck->cards[101]['location_arg']);
        TestRunner::expectSame(1, $game->fakeDeck->cards[101]['card_is_face_down']);

        TestRunner::expectSame(1, $game->getGameStateValue('current_giver'));
        TestRunner::expectSame(2, $game->getGameStateValue('current_receiver'));
        TestRunner::expectSame(2, $game->getGameStateValue('announced_card_type'));
        TestRunner::expectSame('', $game->bga->globals->get('announced_card_name'));
        TestRunner::expectSame(101, $game->getGameStateValue('pending_card_id'));

        $event = $game->fakeNotify->lastEvent();
        TestRunner::expectSame('cardAnnounced', $event['event']);
        TestRunner::expectSame(2, $event['args']['announced_card_type']);
        TestRunner::expectSame('Bicycle', $event['args']['announced_card_name']);
        TestRunner::expectSame(['card_name'], $event['args']['i18n']);
        TestRunner::expectSame(1, $game->fakeStats->totalFor('cards_passed', 1));
    });

    $suite->test('Reverse arrow variant (2 or 3) passes counter-clockwise to previous player', function () use ($makePassGame): void {
        $game = $makePassGame(1, 2); // variant 2 => arrow=-1
        $state = new PassCard($game);

        $state->actAnnounceCard(1, 5);

        TestRunner::expectSame(3, $game->getGameStateValue('current_receiver'));
        TestRunner::expectSame(3, $game->fakeDeck->cards[101]['location_arg']);
        TestRunner::expectSame(-1, $game->fakeNotify->lastEvent()['args']['arrow']);
        TestRunner::expectSame('black', $game->fakeNotify->lastEvent()['args']['arrow_color']);
    });

    $suite->test('Announcing flips any newly drawn face-up card in active hand face-down and lists it in flipped_card_ids', function () use ($makePassGame): void {
        $game = $makePassGame(1, 1);
        // Simulate card 102 just drawn face-up into player 1 hand
        $game->fakeDeck->addCard(102, 10, 'hand', 1, 0, 0, 2);

        $state = new PassCard($game);
        $state->actAnnounceCard(1, 5);

        TestRunner::expectSame(1, $game->fakeDeck->cards[102]['card_is_face_down']);
        TestRunner::expectSame([102], $game->fakeNotify->lastEvent()['args']['flipped_card_ids']);
    });

    $suite->test('Custom gift announcement outside deck is stored in globals without i18n', function () use ($makePassGame): void {
        $game = $makePassGame(1, 0);
        $state = new PassCard($game);

        $next = $state->actAnnounceCard(1, 0, 'Golden Wallet');

        TestRunner::expectSame(SwitchToReceiver::class, $next);
        TestRunner::expectSame(0, $game->getGameStateValue('announced_card_type'));
        TestRunner::expectSame('Golden Wallet', $game->bga->globals->get('announced_card_name'));

        $event = $game->fakeNotify->lastEvent();
        TestRunner::expectSame(0, $event['args']['announced_card_type']);
        TestRunner::expectSame('Golden Wallet', $event['args']['announced_card_name']);
        TestRunner::expectSame('Golden Wallet', $event['args']['card_name']);
        TestRunner::expectArrayNotHasKey('i18n', $event['args']);
    });

    $suite->test('Custom input matching an existing CardSet name (including spacing/hyphen normalization) resolves to CardSet ID', function () use ($makePassGame): void {
        $game = $makePassGame(1, 0);
        $state = new PassCard($game);

        $state->actAnnounceCard(1, 0, '  tshirt  ');

        TestRunner::expectSame(3, $game->getGameStateValue('announced_card_type'));
        TestRunner::expectSame('', $game->bga->globals->get('announced_card_name'));
        $event = $game->fakeNotify->lastEvent();
        TestRunner::expectSame(3, $event['args']['announced_card_type']);
        TestRunner::expectSame('T-shirt', $event['args']['announced_card_name']);
        TestRunner::expectSame(['card_name'], $event['args']['i18n']);
    });

    $suite->test('Misspelled custom input like "dock" stays custom rather than silently rewriting to Duck', function () use ($makePassGame): void {
        $game = $makePassGame(1, 0);
        $state = new PassCard($game);

        $state->actAnnounceCard(1, 0, 'dock');

        TestRunner::expectSame(0, $game->getGameStateValue('announced_card_type'));
        TestRunner::expectSame('dock', $game->bga->globals->get('announced_card_name'));
    });

    $suite->test('Custom gift name sanitizes HTML tags, control chars, and extra whitespace', function () use ($makePassGame): void {
        $game = $makePassGame(1, 0);
        $state = new PassCard($game);

        $state->actAnnounceCard(1, 0, "  <b>Magic\t\n  Wallet</b>  ");

        TestRunner::expectSame('Magic Wallet', $game->bga->globals->get('announced_card_name'));
        TestRunner::expectSame('Magic Wallet', $game->fakeNotify->lastEvent()['args']['announced_card_name']);
    });

    $suite->test('Custom gift name enforces 1..40 character length bounds', function () use ($makePassGame): void {
        $game = $makePassGame(1, 0);
        $state = new PassCard($game);

        // Exactly 40 chars succeeds
        $exact40 = str_repeat('a', 40);
        $state->actAnnounceCard(1, 0, $exact40);
        TestRunner::expectSame($exact40, $game->bga->globals->get('announced_card_name'));

        // 41 chars fails
        $game2 = $makePassGame(1, 0);
        $state2 = new PassCard($game2);
        TestRunner::expectException(
            UserException::class,
            fn () => $state2->actAnnounceCard(1, 0, str_repeat('a', 41)),
            '40 characters'
        );
    });

    $suite->test('Empty, whitespace-only, and HTML-tag-only custom names are rejected', function () use ($makePassGame): void {
        foreach (['', '   ', "\t\n", '<script></script>'] as $badInput) {
            $game = $makePassGame(1, 0);
            $state = new PassCard($game);
            TestRunner::expectException(
                UserException::class,
                fn () => $state->actAnnounceCard(1, 0, $badInput),
                'select a card or type a gift name'
            );
        }
    });

    $suite->test('Invalid card type, non-owner card, wrong location, and missing card are rejected', function () use ($makePassGame): void {
        $game1 = $makePassGame(1, 0);
        TestRunner::expectException(
            UserException::class,
            fn () => (new PassCard($game1))->actAnnounceCard(1, 999),
            'Invalid announced card'
        );

        $game2 = $makePassGame(2, 0); // owned by player 2
        TestRunner::expectException(
            UserException::class,
            fn () => (new PassCard($game2))->actAnnounceCard(1, 2),
            'cannot be passed'
        );

        $game3 = $makePassGame(1, 0);
        $game3->fakeDeck->cards[101]['location'] = 'gift';
        TestRunner::expectException(
            UserException::class,
            fn () => (new PassCard($game3))->actAnnounceCard(1, 2),
            'cannot be passed'
        );

        $game4 = new FakeGame();
        $game4->setGameStateValue('pending_card_id', 999);
        TestRunner::expectException(
            UserException::class,
            fn () => (new PassCard($game4))->actAnnounceCard(1, 2),
            'cannot be passed'
        );
    });

    $suite->test('zombie announces a random valid card type and transitions to SwitchToReceiver', function () use ($makePassGame): void {
        $game = $makePassGame(1, 0);
        $state = new PassCard($game);

        $next = $state->zombie(1);

        TestRunner::expectSame(SwitchToReceiver::class, $next);
        TestRunner::expectTrue($game->getGameStateValue('announced_card_type') >= 1);
        TestRunner::expectTrue($game->getGameStateValue('announced_card_type') <= 44);
        TestRunner::expectSame('gift', $game->fakeDeck->cards[101]['location']);
    });

    $suite->test('Negative announcedCardType is rejected even when a custom name is supplied', function () use ($makePassGame): void {
        $game = $makePassGame(1, 0);
        $state = new PassCard($game);

        TestRunner::expectException(
            UserException::class,
            fn () => $state->actAnnounceCard(1, -5, 'Wallet')
        );
    });

    $suite->test('Multi-byte UTF-8 40-char custom name is accepted while 41 UTF-8 chars are rejected', function () use ($makePassGame): void {
        $game40 = $makePassGame(1, 0);
        $utf40 = str_repeat('é', 40); // 80 bytes, 40 characters
        (new PassCard($game40))->actAnnounceCard(1, 0, $utf40);
        TestRunner::expectSame($utf40, $game40->bga->globals->get('announced_card_name'));

        $game41 = $makePassGame(1, 0);
        TestRunner::expectException(
            UserException::class,
            fn () => (new PassCard($game41))->actAnnounceCard(1, 0, str_repeat('é', 41)),
            '40 characters'
        );
    });

    $suite->test('Custom name containing comparison character like "3 < 5" preserves full text safely', function () use ($makePassGame): void {
        $game = $makePassGame(1, 0);
        $state = new PassCard($game);

        $state->actAnnounceCard(1, 0, '3 < 5 Apples');

        TestRunner::expectSame('3 < 5 Apples', $game->bga->globals->get('announced_card_name'));
    });

    $suite->test('Zero-width or non-breaking whitespace-only custom gift name is rejected', function () use ($makePassGame): void {
        $game = $makePassGame(1, 0);
        $state = new PassCard($game);

        TestRunner::expectException(
            UserException::class,
            fn () => $state->actAnnounceCard(1, 0, "\u{00A0}\u{200B}  ")
        );
    });

    $suite->test('flipFaceUpHandCardsDown only flips remaining face-up cards in active hand and leaves other players untouched', function () use ($makePassGame): void {
        $game = $makePassGame(1, 0);
        $game->fakeDeck->addCard(102, 8, 'hand', 1, 0, 0, 2); // player 1 face-up drawn card
        $game->fakeDeck->addCard(103, 8, 'hand', 2, 0, 0, 3); // player 2 face-up card (same type!)

        (new PassCard($game))->actAnnounceCard(1, 8);

        TestRunner::expectSame(1, $game->fakeDeck->cards[102]['card_is_face_down']);
        TestRunner::expectSame(0, $game->fakeDeck->cards[103]['card_is_face_down']);
        TestRunner::expectSame([102], $game->fakeNotify->lastEvent()['args']['flipped_card_ids']);
    });
});

TestRunner::runIfEntryPoint(__FILE__);

