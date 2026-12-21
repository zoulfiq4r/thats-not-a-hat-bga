<?php

declare(strict_types=1);

namespace Bga\Games\ThatIsNotAHatGameProject\States;

use Bga\GameFramework\StateType;
use Bga\GameFramework\States\GameState;
use Bga\Games\ThatIsNotAHatGameProject\Game;

class SwitchToReceiver extends GameState
{
    public function __construct(protected Game $game)
    {
        parent::__construct($game, id: 25, type: StateType::GAME);
    }

    public function onEnteringState(): string
    {
        $receiverId = (int) $this->game->getGameStateValue('current_receiver');
        $this->game->setGameStateValue('timeout_penalty_pending', 0);
        $this->game->gamestate->changeActivePlayer($receiverId);
        $this->game->giveExtraTime($receiverId);

        return AcceptReject::class;
    }


}
