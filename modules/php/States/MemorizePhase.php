<?php

declare(strict_types=1);

namespace Bga\Games\ThatIsNotAHatGameProject\States;

use Bga\GameFramework\StateType;
use Bga\GameFramework\States\GameState;
use Bga\Games\ThatIsNotAHatGameProject\Game;

class MemorizePhase extends GameState
{
    public function __construct(protected Game $game)
    {
        parent::__construct(
            $game,
            id: 2,
            type: StateType::GAME,
            description: clienttranslate('Memorize the objects'),
        );
    }

    public function onEnteringState(): string
    {
        $this->game->activeNextPlayer();

        return DrawCard::class;
    }
}
