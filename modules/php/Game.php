<?php
/**
 *------
 * BGA framework: Gregory Isabelli & Emmanuel Colin & BoardGameArena
 * ThatIsNotAHatGameProject implementation : © <Your name here> <Your email address here>
 *
 * This code has been produced on the BGA studio platform for use on http://boardgamearena.com.
 * See http://en.boardgamearena.com/#!doc/Studio for more information.
 * -----
 *
 * Game.php
 *
 * This is the main file for your game logic.
 *
 * In this PHP file, you are going to defines the rules of the game.
 */
declare(strict_types=1);

namespace Bga\Games\ThatIsNotAHatGameProject;

use Bga\Games\ThatIsNotAHatGameProject\States\MemorizePhase;
use Bga\GameFramework\Components\Counters\PlayerCounter;
use Bga\GameFramework\Components\Deck;

if (!function_exists(__NAMESPACE__ . '\\mb_strtolower')) {
    function mb_strtolower(string $value): string
    {
        $ascii = strtolower($value);
        $upper = ['À','Á','Â','Ã','Ä','Å','Æ','Ç','È','É','Ê','Ë','Ì','Í','Î','Ï','Ð','Ñ','Ò','Ó','Ô','Õ','Ö','Ø','Ù','Ú','Û','Ü','Ý','Þ','Ž'];
        $lower = ['à','á','â','ã','ä','å','æ','ç','è','é','ê','ë','ì','í','î','ï','ð','ñ','ò','ó','ô','õ','ö','ø','ù','ú','û','ü','ý','þ','ž'];
        return str_replace($upper, $lower, $ascii);
    }
}

class Game extends \Bga\GameFramework\Table
{
    public static array $CARD_TYPES;

    public Deck $cards;
    public PlayerCounter $playerPenalties;
    public PlayerCounter $playerTimeoutPenalties;

    /**
     * Your global variables labels:
     *
     * Here, you can assign labels to global variables you are using for this game. You can use any number of global
     * variables with IDs between 10 and 99. If you want to store any type instead of int, use $this->globals instead.
     *
     * NOTE: afterward, you can get/set the global variables with `getGameStateValue`, `setGameStateInitialValue` or
     * `setGameStateValue` functions.
     */
    public function __construct()
    {
        parent::__construct();

        $this->initGameStateLabels([
            'current_giver' => 10,
            'current_receiver' => 11,
            'pending_card_id' => 12,
            'announced_card_type' => 13,
            'next_card_received_order' => 14,
            'timeout_penalty_player' => 15,
            'timeout_penalty_pending' => 16,
        ]);

        $this->cards = $this->bga->deckFactory->createDeck('card');
        $this->cards->init('card');
        $this->playerPenalties = $this->bga->counterFactory->createPlayerCounter('penalties');
        $this->playerTimeoutPenalties = $this->bga->counterFactory->createPlayerCounter('timeout_penalties');

        self::$CARD_TYPES = CardSet::getCardTypes();

        $this->bga->notify->addDecorator(function (string $message, array $args): array {
            // Inject player_name from player_id
            if (isset($args['player_id']) && !isset($args['player_name']) && str_contains($message, '${player_name}')) {
                $args['player_name'] = $this->getPlayerNameById($args['player_id']);
            }

            // Inject card_name: prefer card_type (actual card for cardDrawn/challengeResolved),
            // then announced_card_type (public bluff), then card_id (fallback) to avoid leaking secret card
            if (!isset($args['card_name']) && str_contains($message, '${card_name}')) {
                $cardType = null;
                if (isset($args['card_type'])) {
                    $cardType = (int) $args['card_type'];
                } elseif (isset($args['announced_card_type'])) {
                    $cardType = (int) $args['announced_card_type'];
                } elseif (isset($args['card_id'])) {
                    $card = $this->cards->getCard($args['card_id']);
                    if ($card !== null && isset($card['type'])) {
                        $cardType = (int) $card['type'];
                    }
                }

                if ($cardType !== null && isset(self::$CARD_TYPES[$cardType])) {
                    $args['card_name'] = self::$CARD_TYPES[$cardType]['card_name'];
                    $args['i18n'][] = 'card_name';
                }
            }

            // Inject actplayer (current active player name) and you (current player name)
            if (str_contains($message, '${actplayer}') || str_contains($message, '${you}')) {
                $currentPlayerId = $this->getCurrentPlayerId();
                if ($currentPlayerId > 0) {
                    $args['actplayer'] = $this->getPlayerNameById($currentPlayerId);
                    // 'you' is automatically handled by BGA based on current player viewing
                }
            }

            return $args;
        });
    }

    /**
     * Compute and return the current game progression.
     *
     * The number returned must be an integer between 0 and 100.
     *
     * This method is called each time we are in a game state with the "updateGameProgression" property set to true.
     *
     * @return int
     */
    public function getGameProgression()
    {
        $totalCards = array_sum(array_column(self::$CARD_TYPES, 'nbr')) ?: 48;
        $cardsInDeck = (int) $this->cards->countCardInLocation('deck');

        return (int) round((($totalCards - $cardsInDeck) / $totalCards) * 100);
    }

    /**
     * Migrate database.
     *
     * You don't have to care about this until your game has been published on BGA. Once your game is on BGA, this
     * method is called everytime the system detects a game running with your old database scheme. In this case, if you
     * change your database scheme, you just have to apply the needed changes in order to update the game database and
     * allow the game to continue to run with your new version.
     *
     * @param int $from_version
     * @return void
     */
    public function upgradeTableDb($from_version)
    {
//       if ($from_version <= 1404301345)
//       {
//            // ! important ! Use `DBPREFIX_<table_name>` for all tables
//
//            $sql = "ALTER TABLE `DBPREFIX_xxxxxxx` ....";
//            $this->applyDbUpgradeToAllDB( $sql );
//       }
//
//       if ($from_version <= 1405061421)
//       {
//            // ! important ! Use `DBPREFIX_<table_name>` for all tables
//
//            $sql = "CREATE TABLE `DBPREFIX_xxxxxxx` ....";
//            $this->applyDbUpgradeToAllDB( $sql );
//       }
    }

    /*
     * Gather all information about current game situation (visible by the current player).
     *
     * The method is called each time the game interface is displayed to a player, i.e.:
     *
     * - when the game starts
     * - when a player refreshes the game page (F5)
     */
    protected function getAllDatas(int $currentPlayerId): array
    {
        $result = [];
        // WARNING: We must only return information visible by the current player (using $currentPlayerId).

        // Get information about players.
        // NOTE: you can retrieve some extra field you added for "player" table in `dbmodel.sql` if you need it.
        $result["players"] = $this->getCollectionFromDb(
            "SELECT `player_id` AS `id`, `player_score` AS `score` FROM `player`"
        );
        $this->playerPenalties->fillResult($result);

        $conductPenalties = $this->bga->globals->get('conduct_point_penalties', []);
        if (!is_array($conductPenalties)) {
            $conductPenalties = [];
        }
        $normalizedConductPenalties = [];
        foreach ($result["players"] as $pid => &$playerRow) {
            $deductedPoints = (int) ($conductPenalties[(int) $pid] ?? $conductPenalties[(string) $pid] ?? 0);
            $normalizedConductPenalties[(int) $pid] = $deductedPoints;
            $playerRow['conduct_point_penalties'] = $deductedPoints;
        }
        unset($playerRow);
        $result['conduct_point_penalties'] = $normalizedConductPenalties;

        $cards = $this->getCollectionFromDb(
            "SELECT `card_id` AS `id`, `card_type` AS `type`, `card_location` AS `location`,
                    `card_location_arg` AS `location_arg`, `card_is_face_down`, `card_received_order`,
                    `card_type_arg` AS `arrow_variant`
             FROM `card`
             WHERE `card_location` IN ('hand', 'penalty', 'gift')"
        );

        $result['cards'] = array_map(function (array $card): array {
            if ((int) $card['card_is_face_down'] === 1) {
                $card['type'] = null;
            }
            $arrowVariant = (int) ($card['arrow_variant'] ?? 0);
            $card['arrow'] = $this->getCardArrowDirection($arrowVariant);
            $card['arrow_color'] = $this->getCardArrowColor($arrowVariant);
            unset($card['arrow_variant']);
            return $card;
        }, array_values($cards));
        $result['deck_count'] = (int) $this->cards->countCardInLocation('deck');
        $deckTop = $this->getDeckTopCardBack();
        $result['deck_top_arrow'] = $deckTop['arrow'];
        $result['deck_top_arrow_color'] = $deckTop['arrow_color'];
        $result['current_giver'] = (int) $this->getGameStateValue('current_giver');
        $result['current_receiver'] = (int) $this->getGameStateValue('current_receiver');
        $result['pending_card_id'] = (int) $this->getGameStateValue('pending_card_id');
        $result['cardTypes'] = self::$CARD_TYPES;

        return $result;
    }

    /**
     * This method is called only once, when a new game is launched. In this method, you must setup the game
     * according to the game rules, so that the game is ready to be played.
     */
    protected function setupNewGame($players, $options = [])
    {
        $playerIds = array_keys($players);
        $this->playerPenalties->initDb($playerIds, initialValue: 0);
        $this->playerTimeoutPenalties->initDb($playerIds, initialValue: 0);

        // Set the colors of the players with HTML color code. The default below is red/green/blue/orange/brown. The
        // number of colors defined here must correspond to the maximum number of players allowed for the gams.
        $gameinfos = $this->getGameinfos();
        $default_colors = $gameinfos['player_colors'];

        $query_values = [];
        foreach ($players as $player_id => $player) {
            // Now you can access both $player_id and $player array
            $query_values[] = vsprintf("(%s, '%s', '%s')", [
                $player_id,
                array_shift($default_colors),
                addslashes($player["player_name"]),
            ]);
        }

        // Create players based on generic information.
        //
        // NOTE: You can add extra field on player table in the database (see dbmodel.sql) and initialize
        // additional fields directly here.
        static::DbQuery(
            sprintf(
                "INSERT INTO `player` (`player_id`, `player_color`, `player_name`) VALUES %s",
                implode(",", $query_values)
            )
        );

        $this->reattributeColorsBasedOnPreferences($players, $gameinfos["player_colors"]);
        $this->reloadPlayersBasicInfos();

        // Initialize player statistics after players exist in the database
        $this->bga->playerStats->init([
            'games_played',
            'games_won',
            'penalties_received',
            'challenges_won',
            'challenges_lost',
            'cards_passed',
            'perfect_games',
        ], 0);

        // Create physical cards separately so each one gets a random black/white arrow.
        $cardsToCreate = [];
        foreach (self::$CARD_TYPES as $type => $info) {
            $direction = (int) ($info['type_arg'] ?? 1); // 1 = left, 2 = right
            $copies = (int) ($info['nbr'] ?? 1);
            $directionBits = $direction === 2 ? 2 : 0;
            for ($copy = 0; $copy < $copies; ++$copy) {
                // card_type_arg is unsigned: 0=LB, 1=LW, 2=RB, 3=RW.
                $cardsToCreate[] = [
                    'type' => (int) $type,
                    'type_arg' => $directionBits + random_int(0, 1),
                    'nbr' => 1,
                ];
            }
        }
        $this->cards->createCards($cardsToCreate, 'deck');
        $this->cards->shuffle('deck');

        // Each player starts with one visible card. The received-order value is
        // persisted so a later state can determine the oldest card reliably.
        $receivedOrder = 0;
        foreach ($playerIds as $playerId) {
            $card = $this->cards->pickCard('deck', $playerId);
            if ($card !== null) {
                ++$receivedOrder;
                $this->cards->moveCard($card['id'], 'hand', $playerId);
                static::DbQuery(
                    "UPDATE `card` SET `card_is_face_down` = 0, `card_received_order` = $receivedOrder
                     WHERE `card_id` = " . (int) $card['id']
                );
            }
        }

        $this->setGameStateInitialValue('current_giver', 0);
        $this->setGameStateInitialValue('current_receiver', 0);
        $this->setGameStateInitialValue('pending_card_id', 0);
        $this->setGameStateInitialValue('announced_card_type', 0);
        $this->setGameStateInitialValue('next_card_received_order', $receivedOrder);
        $this->setGameStateInitialValue('timeout_penalty_player', 0);
        $this->setGameStateInitialValue('timeout_penalty_pending', 0);
        $this->bga->globals->set('announced_card_name', '');
        $this->bga->globals->set('conduct_point_penalties', []);

        return MemorizePhase::class;
    }

    /** Apply at most one timeout point during a player's current turn sequence. */
    public function recordTimeoutPenalty(int $playerId): void
    {
        $sameSequenceAlreadyPenalized = (int) $this->getGameStateValue('timeout_penalty_pending') === 1
            && (int) $this->getGameStateValue('timeout_penalty_player') === $playerId;
        if ($sameSequenceAlreadyPenalized) {
            return;
        }

        $this->playerTimeoutPenalties->inc($playerId, 1);
        $totalPenalties = $this->playerPenalties->get($playerId)
            + $this->playerTimeoutPenalties->get($playerId);
        $this->bga->playerScore->set($playerId, -$totalPenalties);
        $this->setGameStateValue('timeout_penalty_player', $playerId);
        $this->setGameStateValue('timeout_penalty_pending', 1);
    }

    /**
     * Record a conduct point deduction for a player, update their BGA score, and log it via ActionLogger.
     *
     * @return int Total conduct points deducted from this player so far.
     */
    public function addConductPointPenalty(int $playerId, int $points = 1): int
    {
        $penalties = $this->bga->globals->get('conduct_point_penalties', []);
        if (!is_array($penalties)) {
            $penalties = [];
        }

        $penalties[$playerId] = (int) ($penalties[$playerId] ?? 0) + $points;
        $this->bga->globals->set('conduct_point_penalties', $penalties);

        $this->bga->playerScore->inc($playerId, -$points);

        ActionLogger::trace($this, 'conduct_point_penalty', [
            'player_id' => $playerId,
            'points_deducted' => $points,
            'total_conduct_penalty' => $penalties[$playerId],
        ]);

        return (int) $penalties[$playerId];
    }

    /**
     * Convert the unsigned card_type_arg variant into its left/right direction.
     * Variants 0/1 point left; variants 2/3 point right.
     */
    public function getCardArrowDirection(int $arrowVariant): int
    {
        return $arrowVariant >= 2 ? -1 : 1;
    }

    /** Variants 0/2 are black; variants 1/3 are white. */
    public function getCardArrowColor(int $arrowVariant): string
    {
        return ($arrowVariant % 2) === 1 ? 'white' : 'black';
    }

    /** Return the public back design of the next card to be drawn. */
    public function getDeckTopCardBack(): array
    {
        $card = $this->getObjectFromDb(
            "SELECT `card_type_arg` AS `arrow_variant`
             FROM `card`
             WHERE `card_location` = 'deck'
             ORDER BY `card_location_arg` DESC
             LIMIT 1"
        );
        $variant = is_array($card) ? (int) ($card['arrow_variant'] ?? 0) : 0;

        return [
            'arrow' => $this->getCardArrowDirection($variant),
            'arrow_color' => $this->getCardArrowColor($variant),
        ];
    }

    /**
     * Return the next player in turn order based on the decoded card arrow.
     * $arrow = 1  (left/clockwise arrow)  => next player clockwise
     * $arrow = -1 (right/counter-clockwise) => next player counter-clockwise
     */
    public function getNextPlayerInTurnOrder(int $playerId, int $arrow = 1): int
    {
        $nextPlayers = $this->getNextPlayerTable();
        if ($arrow === -1) {
            foreach ($nextPlayers as $pid => $nextPid) {
                if ((int) $pid !== 0 && (int) $nextPid === $playerId) {
                    return (int) $pid;
                }
            }
        }
        return (int) $nextPlayers[$playerId];
    }

    /**
     * Move a card into a player's hand and save the information needed to decide
     * which card is oldest in that hand.
     */
    public function moveCardToHand(int $cardId, int $playerId, bool $isFaceDown): int
    {
        $this->cards->moveCard($cardId, 'hand', $playerId);

        $receivedOrder = (int) $this->getGameStateValue('next_card_received_order') + 1;
        $this->setGameStateValue('next_card_received_order', $receivedOrder);
        $faceDown = $isFaceDown ? 1 : 0;

        static::DbQuery(
            "UPDATE `card`
             SET `card_is_face_down` = $faceDown, `card_received_order` = $receivedOrder
             WHERE `card_id` = $cardId"
        );

        return $receivedOrder;
    }

    /** Keep a passed card out of the receiver's hand until they accept it. */
    public function moveCardToGift(int $cardId, int $receiverId): void
    {
        $this->cards->moveCard($cardId, 'gift', $receiverId);
        static::DbQuery(
            "UPDATE `card`
             SET `card_is_face_down` = 1, `card_received_order` = 0
             WHERE `card_id` = $cardId"
        );
    }

    /**
     * A card can remain in the same hand while becoming hidden before it is passed.
     */
    public function setCardFaceDown(int $cardId, bool $isFaceDown): void
    {
        $faceDown = $isFaceDown ? 1 : 0;
        static::DbQuery("UPDATE `card` SET `card_is_face_down` = $faceDown WHERE `card_id` = $cardId");
    }

    /**
     * Flip all currently face-up cards in a player's hand face-down and return their IDs.
     *
     * @return int[]
     */
    public function flipFaceUpHandCardsDown(int $playerId): array
    {
        $cardIds = static::getObjectListFromDB(
            "SELECT `card_id`
             FROM `card`
             WHERE `card_location` = 'hand'
               AND `card_location_arg` = $playerId
               AND `card_is_face_down` = 0",
            true
        );

        if ($cardIds === []) {
            return [];
        }

        static::DbQuery(
            "UPDATE `card`
             SET `card_is_face_down` = 1
             WHERE `card_location` = 'hand'
               AND `card_location_arg` = $playerId
               AND `card_is_face_down` = 0"
        );

        return array_map('intval', $cardIds);
    }

    /**
     * A challenged card is public and belongs to the penalized player's penalty area.
     */
    public function moveCardToPenalty(int $cardId, int $playerId): void
    {
        $this->cards->moveCard($cardId, 'penalty', $playerId);
        static::DbQuery(
            "UPDATE `card`
             SET `card_is_face_down` = 0, `card_received_order` = 0
             WHERE `card_id` = $cardId"
        );
    }

    /**
     * Normalize a gift name for case- and punctuation-insensitive matching against CardSet.
     */
    public function normalizeGiftName(string $name): string
    {
        $clean = preg_replace('/[^\p{L}\p{N}]+/u', '', mb_strtolower(trim($name)));
        return $clean ?? '';
    }

    /**
     * Find a predefined CardSet type matching the given name (ignoring case, spaces, and punctuation).
     */
    public function findCardTypeByName(string $name): int
    {
        $normalized = $this->normalizeGiftName($name);
        if ($normalized === '') {
            return 0;
        }

        foreach (self::$CARD_TYPES as $type => $info) {
            if ($this->normalizeGiftName((string) $info['card_name']) === $normalized) {
                return (int) $type;
            }
        }

        return 0;
    }

    /**
     * Clear both the numeric and custom-text announced gift state values.
     */
    public function clearAnnouncedGift(): void
    {
        $this->setGameStateValue('announced_card_type', 0);
        $this->bga->globals->set('announced_card_name', '');
    }

    /**
     * Return the currently announced gift (either a CardSet entry or a custom text string).
     *
     * @return array{type: int, name: string, isCustom: bool}
     */
    public function getAnnouncedGiftInfo(): array
    {
        $announcedType = (int) $this->getGameStateValue('announced_card_type');
        if ($announcedType > 0 && isset(self::$CARD_TYPES[$announcedType])) {
            return [
                'type' => $announcedType,
                'name' => (string) self::$CARD_TYPES[$announcedType]['card_name'],
                'isCustom' => false,
            ];
        }

        $customName = trim((string) $this->bga->globals->get('announced_card_name', ''));
        return [
            'type' => 0,
            'name' => $customName,
            'isCustom' => $customName !== '',
        ];
    }

    /**
     * The lowest received-order value is the card that has been held longest.
     */
    public function getOldestCardInHand(int $playerId, ?int $exceptCardId = null): ?array
    {
        $exceptClause = $exceptCardId === null ? '' : " AND `card_id` <> $exceptCardId";

        return $this->getObjectFromDb(
            "SELECT `card_id` AS `id`, `card_type` AS `type`, `card_type_arg` AS `type_arg`
             FROM `card`
             WHERE `card_location` = 'hand' AND `card_location_arg` = $playerId$exceptClause
             ORDER BY `card_received_order` ASC
             LIMIT 1"
        ) ?: null;
    }

    /**
     * Example of debug function.
     * Here, jump to a state you want to test (by default, jump to next player state)
     * You can trigger it on Studio using the Debug button on the right of the top bar.
     */
    public function debug_goToState(int $state = 10) {
        $this->gamestate->jumpToState($state);
    }

    /*
     * Another example of debug function, to easily create situations you want to test.
     * Here, put a card you want to test in your hand (assuming you use the Deck component).

    public function debug_setCardInHand(int $cardType, int $playerId) {
        $card = array_values($this->cards->getCardsOfType($cardType))[0];
        $this->cards->moveCard($card['id'], 'hand', $playerId);
    }
     */
}