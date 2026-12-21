<?php

declare(strict_types=1);

namespace Bga\Games\ThatIsNotAHatGameProject\States;

use Bga\GameFramework\StateType;
use Bga\Games\ThatIsNotAHatGameProject\Game;

const ST_END_GAME = 99;

class EndScore extends \Bga\GameFramework\States\GameState
{
    function __construct(protected Game $game)
    {
        parent::__construct($game, id: 98, type: StateType::GAME);
    }

    public function onEnteringState()
    {
        $players = $this->game->loadPlayersBasicInfos();
        $playerIds = array_keys($players);

        $minPenalties = PHP_INT_MAX;
        foreach ($playerIds as $playerId) {
            $penalties = $this->game->playerPenalties->get((int) $playerId)
                + $this->game->playerTimeoutPenalties->get((int) $playerId);
            if ($penalties < $minPenalties) {
                $minPenalties = $penalties;
            }
        }

        $winners = [];
        foreach ($playerIds as $playerId) {
            $penalties = $this->game->playerPenalties->get((int) $playerId)
                + $this->game->playerTimeoutPenalties->get((int) $playerId);
            $this->bga->playerScore->set((int) $playerId, -$penalties);

            $this->bga->playerStats->inc('games_played', 1, $playerId);

            if ($penalties === 0) {
                $this->bga->playerStats->inc('perfect_games', 1, $playerId);
            }

            if ($penalties === $minPenalties) {
                $winners[] = $playerId;
            }
        }

        foreach ($winners as $winnerId) {
            $this->bga->playerStats->inc('games_won', 1, $winnerId);
        }

        return ST_END_GAME;
    }

}
