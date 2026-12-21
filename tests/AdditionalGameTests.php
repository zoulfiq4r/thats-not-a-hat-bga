<?php

declare(strict_types=1);

require_once __DIR__ . '/Support/TestRunner.php';
require_once __DIR__ . '/Support/BgaTestHarness.php';

use Bga\GameFramework\UserException;
use Bga\Games\ThatIsNotAHatGameProject\Game;
use Bga\Games\ThatIsNotAHatGameProject\States\DrawCard;
use Bga\Games\ThatIsNotAHatGameProject\States\EndScore;
use Bga\Games\ThatIsNotAHatGameProject\States\MemorizePhase;
use Bga\Games\ThatIsNotAHatGameProject\States\PassCard;
use Bga\Games\ThatIsNotAHatGameProject\States\SwitchToReceiver;
use Tests\Support\FakeGame;
use Tests\Support\TestRunner;

TestRunner::suite('Additional Game Tests', function ($suite): void {

    // ---------------------------------------------------------
    // 1. Initial setup
    // ---------------------------------------------------------

    $suite->test(
        '3-player setup deals one card to each player and leaves 45 cards in the deck',
        function (): void {
            $game = new FakeGame();

            $players = [
                1 => ['player_name' => 'Alice'],
                2 => ['player_name' => 'Bob'],
                3 => ['player_name' => 'Charlie'],
            ];

            $next = $game->runSetupNewGame($players);

            TestRunner::expectSame(MemorizePhase::class, $next);
            TestRunner::expectSame(3, $game->fakeDeck->countCardInLocation('hand'));
            TestRunner::expectSame(45, $game->fakeDeck->countCardInLocation('deck'));
        }
    );

    // ---------------------------------------------------------
    // 2. Arrow direction and colour
    // ---------------------------------------------------------

    $suite->test(
        'Arrow variants correctly determine direction and colour',
        function (): void {
            $game = new FakeGame();

            TestRunner::expectSame(1, $game->getCardArrowDirection(0));
            TestRunner::expectSame(1, $game->getCardArrowDirection(1));
            TestRunner::expectSame(-1, $game->getCardArrowDirection(2));
            TestRunner::expectSame(-1, $game->getCardArrowDirection(3));

            TestRunner::expectSame('black', $game->getCardArrowColor(0));
            TestRunner::expectSame('white', $game->getCardArrowColor(1));
            TestRunner::expectSame('black', $game->getCardArrowColor(2));
            TestRunner::expectSame('white', $game->getCardArrowColor(3));
        }
    );

    // ---------------------------------------------------------
    // 3. Turn direction
    // ---------------------------------------------------------

    $suite->test(
        'Clockwise and counter-clockwise arrows select the correct receiver',
        function (): void {
            $game = new FakeGame();

            // Three-player table: clockwise from player 1 is player 2.
            TestRunner::expectSame(
                2,
                $game->getNextPlayerInTurnOrder(1, 1)
            );

            // Counter-clockwise from player 1 is player 3.
            TestRunner::expectSame(
                3,
                $game->getNextPlayerInTurnOrder(1, -1)
            );
        }
    );

    // ---------------------------------------------------------
    // 4. Gift name normalization
    // ---------------------------------------------------------

    $suite->test(
        'Predefined gift names match despite case and punctuation differences',
        function (): void {
            $game = new FakeGame();

            TestRunner::expectSame(
                5,
                $game->findCardTypeByName('Duck')
            );

            TestRunner::expectSame(
                5,
                $game->findCardTypeByName('  d-u-c-k  ')
            );

            TestRunner::expectSame(
                0,
                $game->findCardTypeByName('')
            );

            TestRunner::expectSame(
                0,
                $game->findCardTypeByName('Unknown Object')
            );
        }
    );

    // ---------------------------------------------------------
    // 5. Passing a card using a clockwise arrow
    // ---------------------------------------------------------

    $suite->test(
        'Passing a card moves it to the next  receiver',
        function (): void {
            $game = new FakeGame();

            $game->fakeDeck->addCard(
                101,
                5,
                'hand',
                1,
                0,
                1,
                0
            );

            $game->setGameStateValue('pending_card_id', 101);

            $next = (new PassCard($game))->actAnnounceCard(1, 5);

            TestRunner::expectSame(SwitchToReceiver::class, $next);
            TestRunner::expectSame(2, $game->getGameStateValue('current_receiver'));

            TestRunner::expectSame(
                'gift',
                $game->fakeDeck->cards[101]['location']
            );

            TestRunner::expectSame(
                2,
                $game->fakeDeck->cards[101]['location_arg']
            );

            TestRunner::expectSame(
                1,
                $game->fakeDeck->cards[101]['card_is_face_down']
            );
        }
    );

   

    // ---------------------------------------------------------
    // 7. Custom gift name sanitization
    // ---------------------------------------------------------

    $suite->test(
        'Custom gift names are sanitized before being announced',
        function (): void {
            $game = new FakeGame();

            $game->fakeDeck->addCard(
                103,
                1,
                'hand',
                1,
                0,
                1,
                0
            );

            $game->setGameStateValue('pending_card_id', 103);

            $next = (new PassCard($game))->actAnnounceCard(
                1,
                0,
                '<b>Magic</b>   Wallet'
            );

            TestRunner::expectSame(SwitchToReceiver::class, $next);

            TestRunner::expectSame(
                'Magic Wallet',
                $game->bga->globals->get('announced_card_name')
            );

            TestRunner::expectSame(
                0,
                $game->getGameStateValue('announced_card_type')
            );

            $event = $game->fakeNotify->lastEvent();

            TestRunner::expectSame(
                'Magic Wallet',
                $event['args']['announced_card_name']
            );
        }
    );

    // ---------------------------------------------------------
    // 8. Invalid announcements
    // ---------------------------------------------------------

    $suite->test(
        'Invalid card types and empty custom announcements are rejected',
        function (): void {
            $game = new FakeGame();

            $game->fakeDeck->addCard(104, 1, 'hand', 1, 0, 1, 0);
            $game->setGameStateValue('pending_card_id', 104);

            TestRunner::expectException(
                UserException::class,
                fn () => (new PassCard($game))->actAnnounceCard(1, -1),
                'Invalid announced card'
            );

            TestRunner::expectException(
                UserException::class,
                fn () => (new PassCard($game))->actAnnounceCard(1, 999),
                'Invalid announced card'
            );

            TestRunner::expectException(
                UserException::class,
                fn () => (new PassCard($game))->actAnnounceCard(1, 0, '   '),
                'Please select a card'
            );
        }
    );

    // ---------------------------------------------------------
    // 9. Custom announcement length
    // ---------------------------------------------------------

    $suite->test(
        'Custom gift announcements longer than 40 characters are rejected',
        function (): void {
            $game = new FakeGame();

            $game->fakeDeck->addCard(105, 1, 'hand', 1, 0, 1, 0);
            $game->setGameStateValue('pending_card_id', 105);

            TestRunner::expectException(
                UserException::class,
                fn () => (new PassCard($game))->actAnnounceCard(
                    1,
                    0,
                    str_repeat('A', 41)
                ),
                '40 characters or fewer'
            );
        }
    );

    // ---------------------------------------------------------
    // 10. Card ownership validation
    // ---------------------------------------------------------

    $suite->test(
        'A player cannot pass a card belonging to another player',
        function (): void {
            $game = new FakeGame();

            $game->fakeDeck->addCard(106, 1, 'hand', 2, 0, 1, 0);
            $game->setGameStateValue('pending_card_id', 106);

            TestRunner::expectException(
                UserException::class,
                fn () => (new PassCard($game))->actAnnounceCard(1, 5),
                'This card cannot be passed'
            );
        }
    );


    // ---------------------------------------------------------
    // 12. Empty deck
    // ---------------------------------------------------------

    
    // ---------------------------------------------------------
    // 12. Game ends when deck is empty before three penalties
    // ---------------------------------------------------------

    $suite->test(
        'Game ends when the deck is empty even if no player has three penalties',
        function (): void {
            $game = new FakeGame();

            // Give players fewer than three penalties.
            $game->fakePenalties->initDb([1, 2, 3], 0);

            // Confirm that no player has reached three penalties.
            foreach ([1, 2, 3] as $playerId) {
                TestRunner::expectTrue(
                    $game->fakePenalties->get($playerId) < 3
                );
            }

            // The deck is empty.
            TestRunner::expectSame(
                0,
                $game->fakeDeck->countCardInLocation('deck')
            );

            $drawState = new DrawCard($game);
            $args = $drawState->getArgs();

            TestRunner::expectFalse($args['canDraw']);
            TestRunner::expectSame(0, $args['deckCount']);

            // The game must end because no cards remain.
            $next = $drawState->actDrawCard(1, $args);

            TestRunner::expectSame(EndScore::class, $next);
        }
    );


    // ---------------------------------------------------------
    // 13. Failed card draw
    // ---------------------------------------------------------

    $suite->test(
        'A failed card draw throws an exception instead of continuing',
        function (): void {
            $game = new FakeGame();

            $game->fakeDeck->addCard(109, 5, 'deck', 1, 0, 0, 0);
            $game->fakeDeck->forcePickNull = true;

            TestRunner::expectException(
                UserException::class,
                fn () => (new DrawCard($game))->actDrawCard(1, [
                    'canDraw' => true,
                    'deckCount' => 1,
                ]),
                'No cards remain in the deck'
            );
        }
    );

});

TestRunner::runIfEntryPoint(__FILE__);
