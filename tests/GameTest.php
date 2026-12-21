<?php

declare(strict_types=1);

require_once __DIR__ . '/Support/TestRunner.php';
require_once __DIR__ . '/Support/BgaTestHarness.php';

use Bga\Games\ThatIsNotAHatGameProject\States\MemorizePhase;
use Tests\Support\FakeGame;
use Tests\Support\TestRunner;

TestRunner::suite('Game Core Logic & Helpers', function ($suite): void {
    $suite->test('Arrow variants 0..3 decode direction and color correctly', function (): void {
        $game = new FakeGame();
        TestRunner::expectSame(1, $game->getCardArrowDirection(0));
        TestRunner::expectSame(1, $game->getCardArrowDirection(1));
        TestRunner::expectSame(-1, $game->getCardArrowDirection(2));
        TestRunner::expectSame(-1, $game->getCardArrowDirection(3));

        TestRunner::expectSame('black', $game->getCardArrowColor(0));
        TestRunner::expectSame('white', $game->getCardArrowColor(1));
        TestRunner::expectSame('black', $game->getCardArrowColor(2));
        TestRunner::expectSame('white', $game->getCardArrowColor(3));
    });

    $suite->test('Turn order handles clockwise and counter-clockwise wrap-around for 2, 3, and 4 players', function (): void {
        $game = new FakeGame();

        // 2 players
        $game->setPlayers([
            10 => ['player_name' => 'A'],
            20 => ['player_name' => 'B'],
        ]);
        TestRunner::expectSame(20, $game->getNextPlayerInTurnOrder(10, 1));
        TestRunner::expectSame(10, $game->getNextPlayerInTurnOrder(20, 1));
        TestRunner::expectSame(20, $game->getNextPlayerInTurnOrder(10, -1));
        TestRunner::expectSame(10, $game->getNextPlayerInTurnOrder(20, -1));

        // 4 players
        $game->setPlayers([
            1 => ['player_name' => 'P1'],
            2 => ['player_name' => 'P2'],
            3 => ['player_name' => 'P3'],
            4 => ['player_name' => 'P4'],
        ]);
        TestRunner::expectSame(2, $game->getNextPlayerInTurnOrder(1, 1));
        TestRunner::expectSame(1, $game->getNextPlayerInTurnOrder(4, 1));
        TestRunner::expectSame(4, $game->getNextPlayerInTurnOrder(1, -1));
        TestRunner::expectSame(2, $game->getNextPlayerInTurnOrder(3, -1));
    });

    $suite->test('getGameProgression computes accurate percentage from remaining deck count', function (): void {
        $game = new FakeGame();
        $game->fakeDeck->createCards([['type' => 1, 'type_arg' => 0, 'nbr' => 48]], 'deck');
        TestRunner::expectSame(0, $game->getGameProgression());

        // Remove 24 cards from deck
        for ($i = 1; $i <= 24; $i++) {
            $game->fakeDeck->cards[$i]['location'] = 'hand';
        }
        TestRunner::expectSame(50, $game->getGameProgression());

        // Remove all remaining cards
        for ($i = 25; $i <= 48; $i++) {
            $game->fakeDeck->cards[$i]['location'] = 'penalty';
        }
        TestRunner::expectSame(100, $game->getGameProgression());
    });

    $suite->test('normalizeGiftName strips whitespace, punctuation, and case while preserving letters and digits', function (): void {
        $game = new FakeGame();
        TestRunner::expectSame('tshirt', $game->normalizeGiftName('  T-shirt  '));
        TestRunner::expectSame('icecream', $game->normalizeGiftName('Ice   Cream!'));
        TestRunner::expectSame('teddybear', $game->normalizeGiftName('Teddy-Bear'));
        TestRunner::expectSame('gift2', $game->normalizeGiftName('Gift #2'));
        TestRunner::expectSame('', $game->normalizeGiftName('   --- !!!   '));
    });

    $suite->test('findCardTypeByName matches exact and formatting variants, and rejects non-matching words', function (): void {
        $game = new FakeGame();
        TestRunner::expectSame(1, $game->findCardTypeByName('Hat'));
        TestRunner::expectSame(1, $game->findCardTypeByName('  hat  '));
        TestRunner::expectSame(3, $game->findCardTypeByName('tshirt'));
        TestRunner::expectSame(3, $game->findCardTypeByName('T Shirt'));
        TestRunner::expectSame(25, $game->findCardTypeByName('icecream'));
        TestRunner::expectSame(41, $game->findCardTypeByName('teddy bear'));

        // Custom / misspelled words must not silently resolve to a CardSet ID
        TestRunner::expectSame(0, $game->findCardTypeByName('wallet'));
        TestRunner::expectSame(0, $game->findCardTypeByName('dock'));
        TestRunner::expectSame(0, $game->findCardTypeByName(''));
        TestRunner::expectSame(0, $game->findCardTypeByName('---'));
    });

    $suite->test('getAnnouncedGiftInfo and clearAnnouncedGift handle predefined, custom, and empty announcements', function (): void {
        $game = new FakeGame();

        // Initially empty
        $empty = $game->getAnnouncedGiftInfo();
        TestRunner::expectSame(['type' => 0, 'name' => '', 'isCustom' => false], $empty);

        // Predefined card type
        $game->setGameStateValue('announced_card_type', 5);
        $game->bga->globals->set('announced_card_name', 'ShouldBeIgnored');
        TestRunner::expectSame(['type' => 5, 'name' => 'Duck', 'isCustom' => false], $game->getAnnouncedGiftInfo());

        // Custom gift name
        $game->setGameStateValue('announced_card_type', 0);
        $game->bga->globals->set('announced_card_name', '  Leather Wallet  ');
        TestRunner::expectSame(['type' => 0, 'name' => 'Leather Wallet', 'isCustom' => true], $game->getAnnouncedGiftInfo());

        // Out-of-range numeric ID falls back safely to custom/empty
        $game->setGameStateValue('announced_card_type', 999);
        $game->bga->globals->set('announced_card_name', '');
        TestRunner::expectSame(['type' => 0, 'name' => '', 'isCustom' => false], $game->getAnnouncedGiftInfo());

        // clearAnnouncedGift resets both
        $game->setGameStateValue('announced_card_type', 6);
        $game->bga->globals->set('announced_card_name', 'Wallet');
        $game->clearAnnouncedGift();
        TestRunner::expectSame(0, $game->getGameStateValue('announced_card_type'));
        TestRunner::expectSame('', $game->bga->globals->get('announced_card_name'));
    });

    $suite->test('Hand card ordering, face-down flipping, gift, and penalty helpers update card state properly', function (): void {
        $game = new FakeGame();
        $game->setGameStateInitialValue('next_card_received_order', 0);

        $game->fakeDeck->addCard(10, 1, 'deck', 1, 0);
        $game->fakeDeck->addCard(11, 5, 'deck', 2, 2);
        $game->fakeDeck->addCard(12, 6, 'deck', 3, 3);

        $order1 = $game->moveCardToHand(10, 1, false);
        $order2 = $game->moveCardToHand(11, 1, false);
        TestRunner::expectSame(1, $order1);
        TestRunner::expectSame(2, $order2);

        $oldest = $game->getOldestCardInHand(1);
        TestRunner::expectNotNull($oldest);
        TestRunner::expectSame(10, (int) $oldest['id']);

        $oldestExceptFirst = $game->getOldestCardInHand(1, 10);
        TestRunner::expectNotNull($oldestExceptFirst);
        TestRunner::expectSame(11, (int) $oldestExceptFirst['id']);

        // Move oldest to gift and flip remaining face-up card down
        $game->moveCardToGift(10, 2);
        TestRunner::expectSame('gift', $game->fakeDeck->cards[10]['location']);
        TestRunner::expectSame(2, $game->fakeDeck->cards[10]['location_arg']);
        TestRunner::expectSame(1, $game->fakeDeck->cards[10]['card_is_face_down']);

        $flipped = $game->flipFaceUpHandCardsDown(1);
        TestRunner::expectSame([11], $flipped);
        TestRunner::expectSame(1, $game->fakeDeck->cards[11]['card_is_face_down']);
        TestRunner::expectSame([], $game->flipFaceUpHandCardsDown(1));

        // Penalty placement makes card face-up in penalty area
        $game->moveCardToPenalty(10, 1);
        TestRunner::expectSame('penalty', $game->fakeDeck->cards[10]['location']);
        TestRunner::expectSame(1, $game->fakeDeck->cards[10]['location_arg']);
        TestRunner::expectSame(0, $game->fakeDeck->cards[10]['card_is_face_down']);
    });

    $suite->test('getDeckTopCardBack decodes top deck card and falls back cleanly on empty deck', function (): void {
        $game = new FakeGame();
        TestRunner::expectSame(['arrow' => 1, 'arrow_color' => 'black'], $game->getDeckTopCardBack());

        $game->fakeDeck->addCard(1, 1, 'deck', 5, 1); // bottom-ish
        $game->fakeDeck->addCard(2, 2, 'deck', 10, 3); // top (highest location_arg)
        TestRunner::expectSame(['arrow' => -1, 'arrow_color' => 'white'], $game->getDeckTopCardBack());
    });

    $suite->test('getAllDatas masks face-down card types to null and excludes deck cards', function (): void {
        $game = new FakeGame();
        $game->fakeDeck->addCard(1, 1, 'deck', 1, 1, 0, 0);
        $game->fakeDeck->addCard(2, 5, 'hand', 1, 2, 0, 1);   // face-up
        $game->fakeDeck->addCard(3, 6, 'hand', 1, 3, 1, 2);   // face-down -> must hide type
        $game->fakeDeck->addCard(4, 7, 'gift', 2, 0, 1, 0);   // gift -> face-down
        $game->fakeDeck->addCard(5, 8, 'penalty', 3, 1, 0, 0); // penalty -> face-up

        $datas = $game->exposeGetAllDatas(1);

        TestRunner::expectSame(1, $datas['deck_count']);
        TestRunner::expectSame(1, $datas['deck_top_arrow']);
        TestRunner::expectSame('white', $datas['deck_top_arrow_color']);
        TestRunner::expectCount(4, $datas['cards']);

        $byId = [];
        foreach ($datas['cards'] as $card) {
            $byId[(int) $card['id']] = $card;
        }

        TestRunner::expectArrayNotHasKey(1, $byId);
        TestRunner::expectSame(5, $byId[2]['type']);
        TestRunner::expectSame(-1, $byId[2]['arrow']);
        TestRunner::expectSame('black', $byId[2]['arrow_color']);
        TestRunner::expectNull($byId[3]['type'], 'Face-down hand card type must be masked');
        TestRunner::expectNull($byId[4]['type'], 'Gift card type must be masked');
        TestRunner::expectSame(8, $byId[5]['type']);
    });

    $suite->test('setupNewGame deals 1 face-up card per player from 48-card deck and initializes state', function (): void {
        $game = new FakeGame();
        $nextState = $game->runSetupNewGame([
            1 => ['player_name' => 'Alice'],
            2 => ['player_name' => 'Bob'],
            3 => ['player_name' => 'Charlie'],
        ]);

        TestRunner::expectSame(MemorizePhase::class, $nextState);
        TestRunner::expectSame(45, $game->fakeDeck->countCardInLocation('deck'));
        TestRunner::expectSame(3, $game->fakeDeck->countCardInLocation('hand'));
        TestRunner::expectSame('', $game->bga->globals->get('announced_card_name'));
        TestRunner::expectSame(0, $game->getGameStateValue('announced_card_type'));
        TestRunner::expectSame(3, $game->getGameStateValue('next_card_received_order'));
    });

    $suite->test('Notification decorator injects player_name, card_name with precedence, i18n, and actplayer without overwriting custom card_name', function (): void {
        $game = new FakeGame();
        $game->fakeDeck->addCard(50, 4, 'hand', 1, 0); // Apple

        // 1) card_type takes precedence over announced_card_type and card_id
        $game->bga->notify->all('testEvent', '${player_name} reveals ${card_name} (${actplayer})', [
            'player_id' => 2,
            'card_type' => 1, // Hat
            'announced_card_type' => 5,
            'card_id' => 50,
        ]);
        $e1 = $game->fakeNotify->lastEvent();
        TestRunner::expectSame('Bob', $e1['args']['player_name']);
        TestRunner::expectSame('Hat', $e1['args']['card_name']);
        TestRunner::expectSame(['card_name'], $e1['args']['i18n']);
        TestRunner::expectSame('Alice', $e1['args']['actplayer']);

        // 2) announced_card_type fallback when card_type is absent
        $game->bga->notify->all('testBluff', '${player_name} says ${card_name}', [
            'player_id' => 1,
            'announced_card_type' => 5, // Duck
            'card_id' => 50,            // Apple (must not leak!)
        ]);
        $e2 = $game->fakeNotify->lastEvent();
        TestRunner::expectSame('Duck', $e2['args']['card_name']);

        // 3) Explicit custom card_name is preserved and NOT added to i18n
        $game->bga->notify->all('cardAnnounced', '${player_name} says ${card_name}', [
            'player_id' => 1,
            'announced_card_type' => 0,
            'card_name' => 'Magic Wallet',
        ]);
        $e3 = $game->fakeNotify->lastEvent();
        TestRunner::expectSame('Magic Wallet', $e3['args']['card_name']);
        TestRunner::expectArrayNotHasKey('i18n', $e3['args']);
    });

    $suite->test('Counter-clockwise turn order from first player ignores BGA sentinel key 0 and wraps to last player', function (): void {
        $game = new FakeGame();
        $game->setPlayers([
            101 => ['player_name' => 'First'],
            102 => ['player_name' => 'Second'],
            103 => ['player_name' => 'Third'],
        ]);

        // BGA getNextPlayerTable() contains [0 => 101, 101 => 102, 102 => 103, 103 => 101]
        $prev = $game->getNextPlayerInTurnOrder(101, -1);
        TestRunner::expectSame(103, $prev, 'Must wrap to last player 103, never return sentinel 0');
    });

    $suite->test('Counter-clockwise turn order works even when getNextPlayerTable values are MySQL strings', function (): void {
        $game = new class extends FakeGame {
            public function getNextPlayerTable(): array
            {
                return [0 => '101', '101' => '102', '102' => '103', '103' => '101'];
            }
        };

        TestRunner::expectSame(102, $game->getNextPlayerInTurnOrder(101, 1));
        TestRunner::expectSame(103, $game->getNextPlayerInTurnOrder(101, -1));
        TestRunner::expectSame(101, $game->getNextPlayerInTurnOrder(102, -1));
    });

    $suite->test('getAllDatas still masks face-down cards when DB returns MySQL string values', function (): void {
        $game = new FakeGame();
        $game->stringifyDbRows = true;
        $game->fakeDeck->addCard(10, 5, 'hand', 1, 2, 1, 1); // face-down string '1'
        $game->fakeDeck->addCard(11, 6, 'hand', 1, 1, 0, 2); // face-up string '0'

        $datas = $game->exposeGetAllDatas(1);
        $byId = [];
        foreach ($datas['cards'] as $card) {
            $byId[(int) $card['id']] = $card;
        }

        TestRunner::expectNull($byId[10]['type'], 'Stringified face-down card must still mask type');
        TestRunner::expectSame('6', (string) $byId[11]['type']);
    });

    $suite->test('getOldestCardInHand orders strictly by card_received_order rather than card_id', function (): void {
        $game = new FakeGame();
        // Higher card ID (99) received earlier (order 1) than lower card ID (5, order 10)
        $game->fakeDeck->addCard(5, 1, 'hand', 1, 0, 1, 10);
        $game->fakeDeck->addCard(99, 7, 'hand', 1, 0, 0, 1);

        $oldest = $game->getOldestCardInHand(1);
        TestRunner::expectNotNull($oldest);
        TestRunner::expectSame(99, (int) $oldest['id']);
    });
});

TestRunner::runIfEntryPoint(__FILE__);
