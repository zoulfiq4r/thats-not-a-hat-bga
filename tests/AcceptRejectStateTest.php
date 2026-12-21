<?php

declare(strict_types=1);

require_once __DIR__ . '/Support/TestRunner.php';
require_once __DIR__ . '/Support/BgaTestHarness.php';

use Bga\GameFramework\UserException;
use Bga\Games\ThatIsNotAHatGameProject\States\AcceptReject;
use Bga\Games\ThatIsNotAHatGameProject\States\ChallengeResolution;
use Bga\Games\ThatIsNotAHatGameProject\States\PassCard;
use Bga\Games\ThatIsNotAHatGameProject\States\SwitchToReceiver;
use Tests\Support\FakeGame;
use Tests\Support\TestRunner;

TestRunner::suite('SwitchToReceiver & AcceptReject States', function ($suite): void {
    $makeGiftGame = static function (
        int $giverId = 1,
        int $receiverId = 2,
        int $announcedType = 5,
        string $customName = ''
    ): FakeGame {
        $game = new FakeGame();
        $game->setGameStateValue('current_giver', $giverId);
        $game->setGameStateValue('current_receiver', $receiverId);
        $game->setGameStateValue('pending_card_id', 101);
        $game->setGameStateValue('announced_card_type', $announcedType);
        $game->setGameStateValue('next_card_received_order', 5);
        $game->bga->globals->set('announced_card_name', $customName);

        // Card in transit to receiver
        $game->fakeDeck->addCard(101, 1, 'gift', $receiverId, 0, 1, 0);
        // Existing oldest card in receiver's hand (face-up from start or earlier)
        $game->fakeDeck->addCard(102, 7, 'hand', $receiverId, 2, 0, 1);

        return $game;
    };

    $suite->test('SwitchToReceiver updates active player to current_receiver and enters AcceptReject', function () use ($makeGiftGame): void {
        $game = $makeGiftGame(1, 3);
        $state = new SwitchToReceiver($game);

        $next = $state->onEnteringState();

        TestRunner::expectSame(AcceptReject::class, $next);
        TestRunner::expectSame(3, $game->fakeGamestate->activePlayerId);
    });

    $suite->test('AcceptReject::getArgs returns predefined gift info accurately', function () use ($makeGiftGame): void {
        $game = $makeGiftGame(1, 2, 5, '');
        $args = (new AcceptReject($game))->getArgs();

        TestRunner::expectSame(1, $args['giverId']);
        TestRunner::expectSame('Alice', $args['giverName']);
        TestRunner::expectSame(5, $args['announcedCardType']);
        TestRunner::expectSame('Duck', $args['announcedCardName']);
        TestRunner::expectFalse($args['isCustomAnnouncement']);
    });

    $suite->test('AcceptReject::getArgs handles custom gift announcement without crashing on index 0', function () use ($makeGiftGame): void {
        $game = $makeGiftGame(1, 2, 0, 'Wallet');
        $args = (new AcceptReject($game))->getArgs();

        TestRunner::expectSame(0, $args['announcedCardType']);
        TestRunner::expectSame('Wallet', $args['announcedCardName']);
        TestRunner::expectTrue($args['isCustomAnnouncement']);
    });

    $suite->test('actAccept moves gift to hand face-down, prepares oldest card face-down, clears announcement, and transitions to PassCard', function () use ($makeGiftGame): void {
        $game = $makeGiftGame(1, 2, 0, 'Wallet');
        $state = new AcceptReject($game);

        $next = $state->actAccept(2);

        TestRunner::expectSame(PassCard::class, $next);

        // Received card 101 is now in player 2 hand face-down with order 6
        TestRunner::expectSame('hand', $game->fakeDeck->cards[101]['location']);
        TestRunner::expectSame(2, $game->fakeDeck->cards[101]['location_arg']);
        TestRunner::expectSame(1, $game->fakeDeck->cards[101]['card_is_face_down']);
        TestRunner::expectSame(6, $game->fakeDeck->cards[101]['card_received_order']);

        // Oldest card 102 is now face-down and set as pending_card_id
        TestRunner::expectSame(1, $game->fakeDeck->cards[102]['card_is_face_down']);
        TestRunner::expectSame(2, $game->getGameStateValue('current_giver'));
        TestRunner::expectSame(102, $game->getGameStateValue('pending_card_id'));
        TestRunner::expectSame(0, $game->getGameStateValue('announced_card_type'));
        TestRunner::expectSame('', $game->bga->globals->get('announced_card_name'));

        // Emitted cardAccepted and cardPreparedToPass
        TestRunner::expectCount(2, $game->fakeNotify->events);
        TestRunner::expectSame('cardAccepted', $game->fakeNotify->events[0]['event']);
        TestRunner::expectSame(6, $game->fakeNotify->events[0]['args']['card_received_order']);
        TestRunner::expectSame('cardPreparedToPass', $game->fakeNotify->events[1]['event']);
        TestRunner::expectSame(102, $game->fakeNotify->events[1]['args']['card_id']);
        TestRunner::expectSame(-1, $game->fakeNotify->events[1]['args']['arrow']);
        TestRunner::expectSame('black', $game->fakeNotify->events[1]['args']['arrow_color']);
    });

    $suite->test('actAccept throws UserException if receiver has no existing card in hand', function () use ($makeGiftGame): void {
        $game = $makeGiftGame(1, 2);
        unset($game->fakeDeck->cards[102]);

        $state = new AcceptReject($game);
        TestRunner::expectException(
            UserException::class,
            fn () => $state->actAccept(2),
            'no card in hand to pass'
        );
    });

    $suite->test('actAccept and actReject reject wrong player or unavailable gift card', function () use ($makeGiftGame): void {
        $game1 = $makeGiftGame(1, 2);
        TestRunner::expectException(
            UserException::class,
            fn () => (new AcceptReject($game1))->actAccept(3),
            'not the receiver'
        );
        TestRunner::expectException(
            UserException::class,
            fn () => (new AcceptReject($game1))->actReject(3),
            'not the receiver'
        );

        $game2 = $makeGiftGame(1, 2);
        $game2->fakeDeck->cards[101]['location'] = 'hand';
        TestRunner::expectException(
            UserException::class,
            fn () => (new AcceptReject($game2))->actAccept(2),
            'received card is not available'
        );
    });

    $suite->test('actReject validates gift and transitions to ChallengeResolution', function () use ($makeGiftGame): void {
        $game = $makeGiftGame(1, 2);
        $state = new AcceptReject($game);

        $next = $state->actReject(2);

        TestRunner::expectSame(ChallengeResolution::class, $next);
        TestRunner::expectSame('gift', $game->fakeDeck->cards[101]['location']);
    });

    $suite->test('zombie returns either PassCard or ChallengeResolution cleanly', function () use ($makeGiftGame): void {
        $game = $makeGiftGame(1, 2);
        $next = (new AcceptReject($game))->zombie(2);

        TestRunner::expectTrue(
            in_array($next, [PassCard::class, ChallengeResolution::class], true),
            "Unexpected zombie transition: $next"
        );
    });
});

TestRunner::runIfEntryPoint(__FILE__);

