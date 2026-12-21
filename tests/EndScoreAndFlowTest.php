<?php

declare(strict_types=1);

require_once __DIR__ . '/Support/TestRunner.php';
require_once __DIR__ . '/Support/BgaTestHarness.php';

use Bga\Games\ThatIsNotAHatGameProject\States\AcceptReject;
use Bga\Games\ThatIsNotAHatGameProject\States\ChallengeResolution;
use Bga\Games\ThatIsNotAHatGameProject\States\DrawCard;
use Bga\Games\ThatIsNotAHatGameProject\States\EndScore;
use Bga\Games\ThatIsNotAHatGameProject\States\MemorizePhase;
use Bga\Games\ThatIsNotAHatGameProject\States\PassCard;
use Bga\Games\ThatIsNotAHatGameProject\States\SwitchToReceiver;
use const Bga\Games\ThatIsNotAHatGameProject\States\ST_END_GAME;
use Tests\Support\FakeGame;
use Tests\Support\TestRunner;

TestRunner::suite('MemorizePhase, EndScore & End-to-End Flow', function ($suite): void {
    $suite->test('MemorizePhase advances active player and enters DrawCard', function (): void {
        $game = new FakeGame();
        $game->setCurrentPlayerId(1);

        $next = (new MemorizePhase($game))->onEnteringState();

        TestRunner::expectSame(DrawCard::class, $next);
        TestRunner::expectSame(2, $game->getCurrentPlayerId());
    });

    $suite->test('EndScore computes negative scores, awards single winner, and tracks perfect games', function (): void {
        $game = new FakeGame();
        $game->fakePenalties->initDb([1, 2, 3], 0);
        $game->fakePenalties->set(1, 0); // winner + perfect game
        $game->fakePenalties->set(2, 1);
        $game->fakePenalties->set(3, 3);

        $result = (new EndScore($game))->onEnteringState();

        TestRunner::expectSame(ST_END_GAME, $result);
        TestRunner::expectSame(0, $game->fakeScore->scores[1]);
        TestRunner::expectSame(-1, $game->fakeScore->scores[2]);
        TestRunner::expectSame(-3, $game->fakeScore->scores[3]);

        TestRunner::expectSame(1, $game->fakeStats->totalFor('games_played', 1));
        TestRunner::expectSame(1, $game->fakeStats->totalFor('games_played', 2));
        TestRunner::expectSame(1, $game->fakeStats->totalFor('games_played', 3));

        TestRunner::expectSame(1, $game->fakeStats->totalFor('perfect_games', 1));
        TestRunner::expectSame(0, $game->fakeStats->totalFor('perfect_games', 2));
        TestRunner::expectSame(0, $game->fakeStats->totalFor('perfect_games', 3));

        TestRunner::expectSame(1, $game->fakeStats->totalFor('games_won', 1));
        TestRunner::expectSame(0, $game->fakeStats->totalFor('games_won', 2));
        TestRunner::expectSame(0, $game->fakeStats->totalFor('games_won', 3));
    });

    $suite->test('EndScore awards games_won to all tied winners when multiple players share fewest penalties', function (): void {
        $game = new FakeGame();
        $game->fakePenalties->initDb([1, 2, 3], 0);
        $game->fakePenalties->set(1, 1);
        $game->fakePenalties->set(2, 1);
        $game->fakePenalties->set(3, 2);

        (new EndScore($game))->onEnteringState();

        TestRunner::expectSame(1, $game->fakeStats->totalFor('games_won', 1));
        TestRunner::expectSame(1, $game->fakeStats->totalFor('games_won', 2));
        TestRunner::expectSame(0, $game->fakeStats->totalFor('games_won', 3));
        TestRunner::expectSame(0, $game->fakeStats->totalFor('perfect_games', 1));
    });

    $suite->test('End-to-end turn flow: DrawCard -> PassCard (custom gift) -> SwitchToReceiver -> Accept -> Pass -> Challenge -> DrawCard', function (): void {
        $game = new FakeGame();
        $game->runSetupNewGame([
            1 => ['player_name' => 'Alice'],
            2 => ['player_name' => 'Bob'],
            3 => ['player_name' => 'Charlie'],
        ]);

        // Deterministic starting hands and deck top for flow verification
        $game->fakeDeck->cards = [];
        $game->fakeDeck->addCard(10, 1, 'hand', 1, 0, 0, 1); // Alice's starting card: Hat (clockwise)
        $game->fakeDeck->addCard(11, 2, 'hand', 2, 0, 0, 2); // Bob's starting card: Bicycle (clockwise)
        $game->fakeDeck->addCard(12, 3, 'hand', 3, 0, 0, 3); // Charlie's starting card
        $game->fakeDeck->addCard(20, 5, 'deck', 10, 1);      // Top of deck: Duck
        $game->fakeDeck->addCard(21, 6, 'deck', 5, 0);       // Next in deck: Key
        $game->setGameStateValue('next_card_received_order', 3);

        // 1. MemorizePhase -> DrawCard (player 2 starts after player 1 activeNextPlayer, or set player 1)
        $game->setCurrentPlayerId(3);
        $next = (new MemorizePhase($game))->onEnteringState();
        TestRunner::expectSame(DrawCard::class, $next);
        TestRunner::expectSame(1, $game->getCurrentPlayerId());

        // 2. Alice draws Duck (card 20); it is face-up, while Hat (card 10) becomes pending_card_id
        $drawState = new DrawCard($game);
        $next = $drawState->actDrawCard(1, $drawState->getArgs());
        TestRunner::expectSame(PassCard::class, $next);
        TestRunner::expectSame(0, $game->fakeDeck->cards[20]['card_is_face_down']);
        TestRunner::expectSame(10, $game->getGameStateValue('pending_card_id'));

        // 3. Alice passes card 10 claiming custom "Wallet"; drawn card 20 flips face-down
        $passState = new PassCard($game);
        $next = $passState->actAnnounceCard(1, 0, 'Wallet');
        TestRunner::expectSame(SwitchToReceiver::class, $next);
        TestRunner::expectSame(1, $game->fakeDeck->cards[20]['card_is_face_down']);
        TestRunner::expectSame('gift', $game->fakeDeck->cards[10]['location']);

        // 4. SwitchToReceiver -> Bob (player 2)
        $next = (new SwitchToReceiver($game))->onEnteringState();
        TestRunner::expectSame(AcceptReject::class, $next);
        TestRunner::expectSame(2, $game->fakeGamestate->activePlayerId);

        // 5. Bob inspects args & accepts "Wallet", preparing his oldest card 11 (Bicycle)
        $acceptReject = new AcceptReject($game);
        $arArgs = $acceptReject->getArgs();
        TestRunner::expectSame('Wallet', $arArgs['announcedCardName']);
        TestRunner::expectTrue($arArgs['isCustomAnnouncement']);

        $next = $acceptReject->actAccept(2);
        TestRunner::expectSame(PassCard::class, $next);
        TestRunner::expectSame(11, $game->getGameStateValue('pending_card_id'));

        // 6. Bob passes card 11 claiming "Space Helmet" to Charlie (player 3)
        $next = $passState->actAnnounceCard(2, 0, 'Space Helmet');
        TestRunner::expectSame(SwitchToReceiver::class, $next);
        $next = (new SwitchToReceiver($game))->onEnteringState();
        TestRunner::expectSame(AcceptReject::class, $next);
        TestRunner::expectSame(3, $game->fakeGamestate->activePlayerId);

        // 7. Charlie challenges Bob's custom gift -> Bob gets penalty -> back to DrawCard with Bob active
        $next = $acceptReject->actReject(3);
        TestRunner::expectSame(ChallengeResolution::class, $next);
        $next = (new ChallengeResolution($game))->onEnteringState();
        TestRunner::expectSame(DrawCard::class, $next);
        TestRunner::expectSame(1, $game->fakePenalties->get(2));
        TestRunner::expectSame(2, $game->fakeGamestate->activePlayerId);
    });

    $suite->test('8-player table setup deals 8 cards leaving 40 in deck and EndScore handles 8-way zero-penalty tie', function (): void {
        $game = new FakeGame();
        $players = [];
        for ($i = 1; $i <= 8; $i++) {
            $players[$i] = ['player_name' => "Player$i"];
        }

        $next = $game->runSetupNewGame($players);
        TestRunner::expectSame(MemorizePhase::class, $next);
        TestRunner::expectSame(40, $game->fakeDeck->countCardInLocation('deck'));
        TestRunner::expectSame(8, $game->fakeDeck->countCardInLocation('hand'));

        (new EndScore($game))->onEnteringState();
        for ($i = 1; $i <= 8; $i++) {
            TestRunner::expectSame(0, $game->fakeScore->scores[$i]);
            TestRunner::expectSame(1, $game->fakeStats->totalFor('perfect_games', $i));
            TestRunner::expectSame(1, $game->fakeStats->totalFor('games_won', $i));
        }
    });
});

TestRunner::runIfEntryPoint(__FILE__);

