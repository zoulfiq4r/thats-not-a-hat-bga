<?php

declare(strict_types=1);

namespace Bga\GameFramework\Actions\Types {
    #[\Attribute]
    class StringParam
    {
        public function __construct(
            public ?string $name = null,
            public ?bool $alphanum = false,
            public ?bool $alphanum_dash = false,
            public ?bool $base64 = false,
            public ?array $enum = null,
        ) {}
    }
}

namespace Bga\GameFramework {
    class StateType
    {
        public const ACTIVE_PLAYER = 'active_player';
        public const MULTIPLE_ACTIVE_PLAYER = 'multiple_active_player';
        public const PRIVATE = 'private';
        public const GAME = 'game';
        public const MANAGER = 'manager';
    }

    #[\Attribute(\Attribute::TARGET_METHOD)]
    class PossibleAction {}

    class UserException extends \Exception {}

    class Table
    {
        public object $bga;
        public ?object $gamestate = null;

        /** @var array<string, int> */
        protected array $stateLabels = [];
        /** @var array<string, int> */
        protected array $stateValues = [];
        /** @var array<int, array<string, mixed>> */
        protected array $playersInfo = [
            1 => ['player_id' => 1, 'player_name' => 'Alice', 'player_score' => 0, 'player_color' => 'ff0000'],
            2 => ['player_id' => 2, 'player_name' => 'Bob', 'player_score' => 0, 'player_color' => '00ff00'],
            3 => ['player_id' => 3, 'player_name' => 'Charlie', 'player_score' => 0, 'player_color' => '0000ff'],
        ];
        protected int $currentPlayerId = 1;
        /** @var int[] */
        public array $extraTimeGranted = [];
        /** @var string[] */
        public array $dbQueries = [];
        public static ?self $activeInstance = null;

        public function __construct()
        {
            self::$activeInstance = $this;
        }

        public function initGameStateLabels(array $labels): void
        {
            $this->stateLabels = $labels;
        }

        public function setGameStateInitialValue(string $name, int $value): void
        {
            $this->stateValues[$name] = $value;
        }

        public function getGameStateValue(string $name): int
        {
            return $this->stateValues[$name] ?? 0;
        }

        public function setGameStateValue(string $name, int $value): void
        {
            $this->stateValues[$name] = $value;
        }

        public function setPlayers(array $players): void
        {
            $this->playersInfo = $players;
        }

        public function setCurrentPlayerId(int $playerId): void
        {
            $this->currentPlayerId = $playerId;
        }

        public function getCurrentPlayerId(): int
        {
            return $this->currentPlayerId;
        }

        public function getPlayerNameById(int $playerId): string
        {
            return (string) ($this->playersInfo[$playerId]['player_name'] ?? "Player $playerId");
        }

        public function loadPlayersBasicInfos(): array
        {
            return $this->playersInfo;
        }

        public function getNextPlayerTable(): array
        {
            $ids = array_keys($this->playersInfo);
            $count = count($ids);
            if ($count === 0) {
                return [];
            }
            // Real BGA Table::getNextPlayerTable() includes key 0 => firstPlayerId
            $table = [0 => $ids[0]];
            for ($i = 0; $i < $count; $i++) {
                $table[$ids[$i]] = $ids[($i + 1) % $count];
            }
            return $table;
        }

        public function activeNextPlayer(): int
        {
            $nextTable = $this->getNextPlayerTable();
            $this->currentPlayerId = (int) ($nextTable[$this->currentPlayerId] ?? $this->currentPlayerId);
            if ($this->gamestate !== null && property_exists($this->gamestate, 'activePlayerId')) {
                $this->gamestate->activePlayerId = $this->currentPlayerId;
            }
            return $this->currentPlayerId;
        }

        public function giveExtraTime(int $playerId): void
        {
            $this->extraTimeGranted[] = $playerId;
        }

        public function getGameinfos(): array
        {
            return ['player_colors' => ['ff0000', '008000', '0000ff', 'ffa500', '773300', '880088']];
        }

        public function reattributeColorsBasedOnPreferences(array $players, array $colors): void {}

        public function reloadPlayersBasicInfos(): void {}

        public function dump(string $label, mixed $data): void {}

        public static function DbQuery(string $sql): void
        {
            if (self::$activeInstance !== null) {
                self::$activeInstance->handleDbQuery($sql);
            }
        }

        public function getObjectFromDb(string $sql): ?array
        {
            return $this->handleGetObjectFromDb($sql);
        }

        public function getCollectionFromDb(string $sql): array
        {
            return $this->handleGetCollectionFromDb($sql);
        }

        public static function getObjectListFromDB(string $sql, bool $bUniqueValue = false): array
        {
            if (self::$activeInstance !== null) {
                return self::$activeInstance->handleGetObjectListFromDb($sql, $bUniqueValue);
            }
            return [];
        }

        protected function handleDbQuery(string $sql): void
        {
            $this->dbQueries[] = $sql;
        }

        protected function handleGetObjectFromDb(string $sql): ?array
        {
            return null;
        }

        protected function handleGetCollectionFromDb(string $sql): array
        {
            return [];
        }

        protected function handleGetObjectListFromDb(string $sql, bool $bUniqueValue): array
        {
            return [];
        }
    }
}

namespace Bga\GameFramework\States {
    abstract class GameState
    {
        public object $bga;

        public function __construct(
            mixed $game,
            public int $id = 0,
            public mixed $type = null,
            public string $description = '',
            public string $descriptionMyTurn = '',
        ) {
            $this->bga = $game->bga;
        }
    }
}

namespace Bga\GameFramework\Components {
    class Deck {}
}

namespace Bga\GameFramework\Components\Counters {
    class PlayerCounter {}
}

namespace {
    if (!function_exists('clienttranslate')) {
        function clienttranslate(string $text): string
        {
            return $text;
        }
    }

    $phpRoot = dirname(__DIR__, 2) . '/modules/php';
    require_once $phpRoot . '/CardSet.php';
    require_once $phpRoot . '/ActionLogger.php';
    require_once $phpRoot . '/Game.php';
    require_once $phpRoot . '/States/MemorizePhase.php';
    require_once $phpRoot . '/States/DrawCard.php';
    require_once $phpRoot . '/States/PassCard.php';
    require_once $phpRoot . '/States/SwitchToReceiver.php';
    require_once $phpRoot . '/States/AcceptReject.php';
    require_once $phpRoot . '/States/ChallengeResolution.php';
    require_once $phpRoot . '/States/EndScore.php';
}

namespace Tests\Support {
    use Bga\Games\ThatIsNotAHatGameProject\CardSet;
    use Bga\Games\ThatIsNotAHatGameProject\Game;

    class FakeGlobals
    {
        /** @var array<string, mixed> */
        public array $data = [];

        public function get(string $name, mixed $defaultValue = null): mixed
        {
            return array_key_exists($name, $this->data) ? $this->data[$name] : $defaultValue;
        }

        public function set(string $name, mixed $value): void
        {
            $this->data[$name] = $value;
        }

        public function has(string $name): bool
        {
            return array_key_exists($name, $this->data);
        }

        public function delete(string ...$names): void
        {
            foreach ($names as $name) {
                unset($this->data[$name]);
            }
        }
    }

    class FakeNotify
    {
        /** @var array<int, array{event: string, message: string, args: array}> */
        public array $events = [];
        /** @var callable[] */
        private array $decorators = [];

        public function addDecorator(callable $decorator): void
        {
            $this->decorators[] = $decorator;
        }

        public function all(string $event, string $message, array $args): void
        {
            foreach ($this->decorators as $decorator) {
                $args = $decorator($message, $args);
            }
            $this->events[] = compact('event', 'message', 'args');
        }

        public function lastEvent(): ?array
        {
            return $this->events === [] ? null : $this->events[array_key_last($this->events)];
        }
    }

    class FakePlayerStats
    {
        /** @var array<int, array{name: string, amount: int|float, playerId: ?int}> */
        public array $updates = [];
        /** @var string[] */
        public array $initialized = [];

        public function init(array $stats, int|float $initialValue = 0): void
        {
            $this->initialized = $stats;
        }

        public function inc(string $name, int|float $amount, ?int $playerId = null): void
        {
            $this->updates[] = compact('name', 'amount', 'playerId');
        }

        public function totalFor(string $name, int $playerId): int|float
        {
            $sum = 0;
            foreach ($this->updates as $update) {
                if ($update['name'] === $name && $update['playerId'] === $playerId) {
                    $sum += $update['amount'];
                }
            }
            return $sum;
        }
    }

    class FakePlayerScore
    {
        /** @var array<int, int> */
        public array $scores = [];

        public function set(int $playerId, int $score): void
        {
            $this->scores[$playerId] = $score;
        }
    }

    class FakePlayerCounter extends \Bga\GameFramework\Components\Counters\PlayerCounter
    {
        /** @var array<int, int> */
        public array $values = [];

        public function initDb(array $playerIds, int $initialValue = 0): void
        {
            foreach ($playerIds as $pid) {
                $this->values[(int) $pid] = $initialValue;
            }
        }

        public function get(int $playerId): int
        {
            return $this->values[$playerId] ?? 0;
        }

        public function set(int $playerId, int $value): void
        {
            $this->values[$playerId] = $value;
        }

        public function inc(int $playerId, int $delta): int
        {
            $this->values[$playerId] = ($this->values[$playerId] ?? 0) + $delta;
            return $this->values[$playerId];
        }

        public function fillResult(array &$result): void
        {
            foreach ($result['players'] as $pid => &$player) {
                $player['penalties'] = $this->get((int) $pid);
            }
        }
    }

    class FakeLogger
    {
        /** @var string[] */
        public array $lines = [];

        public function log(string $line): void
        {
            $this->lines[] = $line;
        }
    }

    class FakeGamestate
    {
        public int $activePlayerId = 1;
        /** @var int[] */
        public array $activePlayerHistory = [];

        public function changeActivePlayer(int $playerId): void
        {
            $this->activePlayerId = $playerId;
            $this->activePlayerHistory[] = $playerId;
            if (\Bga\GameFramework\Table::$activeInstance !== null) {
                \Bga\GameFramework\Table::$activeInstance->setCurrentPlayerId($playerId);
            }
        }
    }

    class FakeDeck extends \Bga\GameFramework\Components\Deck
    {
        /** @var array<int, array<string, mixed>> */
        public array $cards = [];
        private int $nextCardId = 1;
        private int $nextDeckOrder = 1;
        public bool $forcePickNull = false;

        public function init(string $table): void {}

        public function createCards(array $specs, string $location = 'deck', ?int $locationArg = null): void
        {
            foreach ($specs as $spec) {
                $nbr = (int) ($spec['nbr'] ?? 1);
                for ($i = 0; $i < $nbr; $i++) {
                    $id = $this->nextCardId++;
                    $this->cards[$id] = [
                        'id' => $id,
                        'type' => (int) $spec['type'],
                        'type_arg' => (int) ($spec['type_arg'] ?? 0),
                        'location' => $location,
                        'location_arg' => $locationArg ?? $this->nextDeckOrder++,
                        'card_is_face_down' => 0,
                        'card_received_order' => 0,
                    ];
                }
            }
        }

        public function shuffle(string $location): void
        {
            $matching = array_values(array_filter($this->cards, fn ($c) => $c['location'] === $location));
            shuffle($matching);
            $order = 1;
            foreach ($matching as $card) {
                $this->cards[(int) $card['id']]['location_arg'] = $order++;
            }
        }

        public function addCard(
            int $id,
            int $type,
            string $location = 'deck',
            int $locationArg = 0,
            int $typeArg = 0,
            int $isFaceDown = 0,
            int $receivedOrder = 0
        ): void {
            if ($location === 'deck' && $locationArg === 0) {
                $locationArg = $this->nextDeckOrder++;
            }
            $this->cards[$id] = [
                'id' => $id,
                'type' => $type,
                'type_arg' => $typeArg,
                'location' => $location,
                'location_arg' => $locationArg,
                'card_is_face_down' => $isFaceDown,
                'card_received_order' => $receivedOrder,
            ];
            $this->nextCardId = max($this->nextCardId, $id + 1);
        }

        public function getCard(int $cardId): ?array
        {
            return $this->cards[$cardId] ?? null;
        }

        public function countCardInLocation(string $location): int
        {
            return count(array_filter($this->cards, fn ($c) => $c['location'] === $location));
        }

        public function pickCard(string $location, int $playerId): ?array
        {
            if ($this->forcePickNull) {
                return null;
            }
            $candidates = array_filter($this->cards, fn ($c) => $c['location'] === $location);
            if ($candidates === []) {
                return null;
            }
            usort($candidates, fn ($a, $b) => (int) $b['location_arg'] <=> (int) $a['location_arg']);
            $top = $candidates[0];
            $id = (int) $top['id'];
            $this->cards[$id]['location'] = 'hand';
            $this->cards[$id]['location_arg'] = $playerId;
            return $this->cards[$id];
        }

        public function moveCard(int $cardId, string $location, int $locationArg = 0): void
        {
            if (!isset($this->cards[$cardId])) {
                return;
            }
            $this->cards[$cardId]['location'] = $location;
            $this->cards[$cardId]['location_arg'] = $locationArg;
        }
    }

    class FakeGame extends Game
    {
        public FakeGlobals $fakeGlobals;
        public FakeNotify $fakeNotify;
        public FakePlayerStats $fakeStats;
        public FakePlayerScore $fakeScore;
        public FakePlayerCounter $fakePenalties;
        public FakeLogger $fakeLogger;
        public FakeGamestate $fakeGamestate;
        public FakeDeck $fakeDeck;
        public bool $stringifyDbRows = false;

        public function __construct()
        {
            $this->fakeGlobals = new FakeGlobals();
            $this->fakeNotify = new FakeNotify();
            $this->fakeStats = new FakePlayerStats();
            $this->fakeScore = new FakePlayerScore();
            $this->fakePenalties = new FakePlayerCounter();
            $this->fakeLogger = new FakeLogger();
            $this->fakeGamestate = new FakeGamestate();
            $this->fakeDeck = new FakeDeck();

            $deckFactory = new class($this->fakeDeck) {
                public function __construct(private FakeDeck $deck) {}
                public function createDeck(string $name): FakeDeck { return $this->deck; }
            };
            $counterFactory = new class($this->fakePenalties) {
                public function __construct(private FakePlayerCounter $counter) {}
                public function createPlayerCounter(string $name): FakePlayerCounter { return $this->counter; }
            };

            $this->bga = (object) [
                'globals' => $this->fakeGlobals,
                'notify' => $this->fakeNotify,
                'playerStats' => $this->fakeStats,
                'playerScore' => $this->fakeScore,
                'logger' => $this->fakeLogger,
                'deckFactory' => $deckFactory,
                'counterFactory' => $counterFactory,
            ];
            $this->gamestate = $this->fakeGamestate;

            parent::__construct();
            self::$CARD_TYPES = CardSet::getCardTypes();
        }

        public function runSetupNewGame(array $players = []): string
        {
            if ($players === []) {
                $players = [
                    1 => ['player_name' => 'Alice'],
                    2 => ['player_name' => 'Bob'],
                    3 => ['player_name' => 'Charlie'],
                ];
            }
            $normalizedPlayers = [];
            foreach ($players as $pid => $info) {
                $normalizedPlayers[(int) $pid] = [
                    'player_id' => (int) $pid,
                    'player_name' => $info['player_name'],
                    'player_score' => 0,
                ];
            }
            $this->setPlayers($normalizedPlayers);
            return $this->setupNewGame($players);
        }

        public function exposeGetAllDatas(int $currentPlayerId): array
        {
            return $this->getAllDatas($currentPlayerId);
        }

        protected function handleDbQuery(string $sql): void
        {
            parent::handleDbQuery($sql);

            // Handle setupNewGame hand initialization and Game::moveCardToHand / moveCardToGift / setCardFaceDown / moveCardToPenalty
            if (preg_match('/UPDATE\s+`card`\s+SET\s+(.*?)\s+WHERE\s+`card_id`\s*=\s*(\d+)/is', $sql, $m)) {
                $cardId = (int) $m[2];
                if (isset($this->fakeDeck->cards[$cardId])) {
                    if (preg_match('/`card_is_face_down`\s*=\s*(\d+)/i', $m[1], $fd)) {
                        $this->fakeDeck->cards[$cardId]['card_is_face_down'] = (int) $fd[1];
                    }
                    if (preg_match('/`card_received_order`\s*=\s*(\d+)/i', $m[1], $ro)) {
                        $this->fakeDeck->cards[$cardId]['card_received_order'] = (int) $ro[1];
                    }
                }
                return;
            }

            if (preg_match(
                "/UPDATE\s+`card`\s+SET\s+`card_is_face_down`\s*=\s*1\s+WHERE\s+`card_location`\s*=\s*'hand'\s+AND\s+`card_location_arg`\s*=\s*(\d+)\s+AND\s+`card_is_face_down`\s*=\s*0/is",
                $sql,
                $m
            )) {
                $playerId = (int) $m[1];
                foreach ($this->fakeDeck->cards as &$card) {
                    if ($card['location'] === 'hand' && (int) $card['location_arg'] === $playerId && (int) $card['card_is_face_down'] === 0) {
                        $card['card_is_face_down'] = 1;
                    }
                }
                unset($card);
            }
        }

        protected function handleGetObjectFromDb(string $sql): ?array
        {
            if (str_contains($sql, "WHERE `card_location` = 'deck'")) {
                $deck = array_filter($this->fakeDeck->cards, fn ($c) => $c['location'] === 'deck');
                if ($deck === []) {
                    return null;
                }
                usort($deck, fn ($a, $b) => (int) $b['location_arg'] <=> (int) $a['location_arg']);
                return ['arrow_variant' => $deck[0]['type_arg']];
            }

            if (preg_match("/`card_location`\s*=\s*'hand'\s+AND\s+`card_location_arg`\s*=\s*(\d+)(?:\s+AND\s+`card_id`\s*<>\s*(\d+))?/is", $sql, $m)) {
                $playerId = (int) $m[1];
                $exceptId = isset($m[2]) ? (int) $m[2] : null;
                $hand = array_filter(
                    $this->fakeDeck->cards,
                    fn ($c) => $c['location'] === 'hand'
                        && (int) $c['location_arg'] === $playerId
                        && ($exceptId === null || (int) $c['id'] !== $exceptId)
                );
                if ($hand === []) {
                    return null;
                }
                usort($hand, fn ($a, $b) => (int) $a['card_received_order'] <=> (int) $b['card_received_order']);
                return [
                    'id' => $hand[0]['id'],
                    'type' => $hand[0]['type'],
                    'type_arg' => $hand[0]['type_arg'],
                ];
            }

            return null;
        }

        protected function handleGetCollectionFromDb(string $sql): array
        {
            if (str_contains($sql, 'FROM `player`')) {
                $result = [];
                foreach ($this->playersInfo as $pid => $info) {
                    $score = $this->fakeScore->scores[$pid] ?? ($info['player_score'] ?? 0);
                    $result[$pid] = [
                        'id' => $this->stringifyDbRows ? (string) $pid : $pid,
                        'score' => $this->stringifyDbRows ? (string) $score : $score,
                    ];
                }
                return $result;
            }

            if (str_contains($sql, "WHERE `card_location` IN ('hand', 'penalty', 'gift')")) {
                $result = [];
                foreach ($this->fakeDeck->cards as $card) {
                    if (in_array($card['location'], ['hand', 'penalty', 'gift'], true)) {
                        $row = [
                            'id' => $card['id'],
                            'type' => $card['type'],
                            'location' => $card['location'],
                            'location_arg' => $card['location_arg'],
                            'card_is_face_down' => $card['card_is_face_down'],
                            'card_received_order' => $card['card_received_order'],
                            'arrow_variant' => $card['type_arg'],
                        ];
                        if ($this->stringifyDbRows) {
                            $row = array_map(static fn ($v) => $v === null ? null : (string) $v, $row);
                        }
                        $result[$card['id']] = $row;
                    }
                }
                return $result;
            }

            return [];
        }

        protected function handleGetObjectListFromDb(string $sql, bool $bUniqueValue): array
        {
            if (preg_match("/`card_location`\s*=\s*'hand'\s+AND\s+`card_location_arg`\s*=\s*(\d+)\s+AND\s+`card_is_face_down`\s*=\s*0/is", $sql, $m)) {
                $playerId = (int) $m[1];
                $ids = [];
                foreach ($this->fakeDeck->cards as $card) {
                    if ($card['location'] === 'hand' && (int) $card['location_arg'] === $playerId && (int) $card['card_is_face_down'] === 0) {
                        $ids[] = $bUniqueValue ? $card['id'] : ['card_id' => $card['id']];
                    }
                }
                return $ids;
            }

            return [];
        }
    }
}
