<?php

declare(strict_types=1);

require_once __DIR__ . '/Support/TestRunner.php';
require_once __DIR__ . '/Support/BgaTestHarness.php';

use Bga\GameFramework\UserException;
use Bga\Games\ThatIsNotAHatGameProject\States\ChallengeResolution;
use Bga\Games\ThatIsNotAHatGameProject\States\DrawCard;
use Bga\Games\ThatIsNotAHatGameProject\States\EndScore;
use Tests\Support\FakeGame;
use Tests\Support\TestRunner;

TestRunner::suite('ChallengeResolution State', function ($suite): void {
    $makeChallengeGame = static function (
        int $actualType,
        int $announcedType,
        string $customName = '',
        int $deckCardsRemaining = 5
    ): FakeGame {
        $game = new FakeGame();
        $game->fakePenalties->initDb([1, 2, 3], 0);
        $game->setGameStateValue('current_giver', 1);
        $game->setGameStateValue('current_receiver', 2);
        $game->setGameStateValue('pending_card_id', 101);
        $game->setGameStateValue('announced_card_type', $announcedType);
        $game->bga->globals->set('announced_card_name', $customName);

        $game->fakeDeck->addCard(101, $actualType, 'gift', 2, 0, 1, 0);
        for ($i = 1; $i <= $deckCardsRemaining; $i++) {
            $game->fakeDeck->addCard(200 + $i, 1, 'deck', $i);
        }

        return $game;
    };

    $suite->test('Truthful announcement penalizes receiver, updates stats/score, switches active player, and goes to DrawCard', function () use ($makeChallengeGame): void {
        $game = $makeChallengeGame(actualType: 5, announcedType: 5);
        $next = (new ChallengeResolution($game))->onEnteringState();

        TestRunner::expectSame(DrawCard::class, $next);
        TestRunner::expectSame(1, $game->fakePenalties->get(2));
        TestRunner::expectSame(0, $game->fakePenalties->get(1));
        TestRunner::expectSame(-1, $game->fakeScore->scores[2]);

        TestRunner::expectSame('penalty', $game->fakeDeck->cards[101]['location']);
        TestRunner::expectSame(2, $game->fakeDeck->cards[101]['location_arg']);
        TestRunner::expectSame(0, $game->fakeDeck->cards[101]['card_is_face_down']);

        TestRunner::expectSame(1, $game->fakeStats->totalFor('penalties_received', 2));
        TestRunner::expectSame(1, $game->fakeStats->totalFor('challenges_won', 1));
        TestRunner::expectSame(1, $game->fakeStats->totalFor('challenges_lost', 2));

        $event = $game->fakeNotify->lastEvent();
        TestRunner::expectSame('challengeResolved', $event['event']);
        TestRunner::expectSame(2, $event['args']['player_id']);
        TestRunner::expectTrue($event['args']['was_truthful']);
        TestRunner::expectSame('Duck', $event['args']['announced_card_name']);

        TestRunner::expectSame(2, $game->fakeGamestate->activePlayerId);
        TestRunner::expectSame([2], $game->extraTimeGranted);
        TestRunner::expectSame(0, $game->getGameStateValue('pending_card_id'));
        TestRunner::expectSame('', $game->bga->globals->get('announced_card_name'));
    });

    $suite->test('Bluff predefined announcement penalizes giver and awards challenge win to receiver', function () use ($makeChallengeGame): void {
        $game = $makeChallengeGame(actualType: 1, announcedType: 5); // Hat vs Duck
        $next = (new ChallengeResolution($game))->onEnteringState();

        TestRunner::expectSame(DrawCard::class, $next);
        TestRunner::expectSame(1, $game->fakePenalties->get(1));
        TestRunner::expectSame(0, $game->fakePenalties->get(2));
        TestRunner::expectSame(-1, $game->fakeScore->scores[1]);

        TestRunner::expectSame(1, $game->fakeStats->totalFor('challenges_won', 2));
        TestRunner::expectSame(1, $game->fakeStats->totalFor('challenges_lost', 1));
        TestRunner::expectFalse($game->fakeNotify->lastEvent()['args']['was_truthful']);
        TestRunner::expectSame(1, $game->fakeGamestate->activePlayerId);
    });

    $suite->test('Custom non-deck announcement always resolves as bluff, penalizing giver and clearing custom global', function () use ($makeChallengeGame): void {
        $game = $makeChallengeGame(actualType: 5, announcedType: 0, customName: 'Magic Wallet');
        $next = (new ChallengeResolution($game))->onEnteringState();

        TestRunner::expectSame(DrawCard::class, $next);
        TestRunner::expectSame(1, $game->fakePenalties->get(1));
        TestRunner::expectSame(0, $game->fakePenalties->get(2));

        $event = $game->fakeNotify->lastEvent();
        TestRunner::expectFalse($event['args']['was_truthful']);
        TestRunner::expectSame(0, $event['args']['announced_card_type']);
        TestRunner::expectSame('Magic Wallet', $event['args']['announced_card_name']);
        TestRunner::expectSame(5, $event['args']['card_type']);
        TestRunner::expectSame('', $game->bga->globals->get('announced_card_name'));
    });

    $suite->test('Reaching 3 penalties transitions to EndScore immediately', function () use ($makeChallengeGame): void {
        $game = $makeChallengeGame(actualType: 1, announcedType: 5, deckCardsRemaining: 10);
        $game->fakePenalties->set(1, 2); // 3rd penalty coming

        $next = (new ChallengeResolution($game))->onEnteringState();

        TestRunner::expectSame(EndScore::class, $next);
        TestRunner::expectSame(3, $game->fakePenalties->get(1));
        TestRunner::expectSame(-3, $game->fakeScore->scores[1]);
    });

    $suite->test('Empty deck after challenge triggers EndScore even below 3 penalties', function () use ($makeChallengeGame): void {
        $game = $makeChallengeGame(actualType: 5, announcedType: 5, deckCardsRemaining: 0);
        $next = (new ChallengeResolution($game))->onEnteringState();

        TestRunner::expectSame(EndScore::class, $next);
        TestRunner::expectSame(1, $game->fakePenalties->get(2));
    });

    $suite->test('Missing card or completely empty announcement throws UserException', function () use ($makeChallengeGame): void {
        $gameNoCard = $makeChallengeGame(5, 5);
        unset($gameNoCard->fakeDeck->cards[101]);
        TestRunner::expectException(
            UserException::class,
            fn () => (new ChallengeResolution($gameNoCard))->onEnteringState(),
            'cannot be resolved'
        );

        $gameNoAnnouncement = $makeChallengeGame(5, 0, '');
        TestRunner::expectException(
            UserException::class,
            fn () => (new ChallengeResolution($gameNoAnnouncement))->onEnteringState(),
            'cannot be resolved'
        );
    });

    $suite->test('Simultaneous 3rd penalty and empty deck ends game cleanly without changing active player', function () use ($makeChallengeGame): void {
        $game = $makeChallengeGame(actualType: 1, announcedType: 5, deckCardsRemaining: 0);
        $game->fakePenalties->set(1, 2);

        $next = (new ChallengeResolution($game))->onEnteringState();

        TestRunner::expectSame(EndScore::class, $next);
        TestRunner::expectSame(3, $game->fakePenalties->get(1));
        TestRunner::expectSame([], $game->extraTimeGranted);
        TestRunner::expectSame([], $game->fakeGamestate->activePlayerHistory);
    });

    $suite->test('Challenge checks card type equality across duplicate physical copies (e.g. Shoe #2)', function () use ($makeChallengeGame): void {
        $game = $makeChallengeGame(actualType: 8, announcedType: 8, deckCardsRemaining: 5);
        $next = (new ChallengeResolution($game))->onEnteringState();

        TestRunner::expectSame(DrawCard::class, $next);
        TestRunner::expectTrue($game->fakeNotify->lastEvent()['args']['was_truthful']);
        TestRunner::expectSame(1, $game->fakePenalties->get(2));
    });
});

TestRunner::runIfEntryPoint(__FILE__);

