<?php

declare(strict_types=1);

namespace Bga\Games\ThatIsNotAHatGameProject\States;

use Bga\GameFramework\StateType;
use Bga\GameFramework\States\GameState;
use Bga\GameFramework\UserException;
use Bga\Games\ThatIsNotAHatGameProject\Game;

class ChallengeResolution extends GameState
{
    public function __construct(protected Game $game)
    {
        parent::__construct($game, id: 40, type: StateType::GAME);
    }

    public function onEnteringState(): string
    {
        $giverId = (int) $this->game->getGameStateValue('current_giver');
        $receiverId = (int) $this->game->getGameStateValue('current_receiver');
        $cardId = (int) $this->game->getGameStateValue('pending_card_id');
        $gift = $this->game->getAnnouncedGiftInfo();
        $announcedType = $gift['type'];
        $announcedName = $gift['name'];
        $card = $this->game->cards->getCard($cardId);

        if ($card === null || ($announcedType === 0 && $announcedName === '')) {
            throw new UserException('The challenge cannot be resolved');
        }

        $actualType = (int) $card['type'];
        $wasTruthful = $announcedType > 0 && $actualType === $announcedType;
        $penaltyPlayerId = $wasTruthful ? $receiverId : $giverId;
        $this->game->playerPenalties->inc($penaltyPlayerId, 1);
        $this->game->moveCardToPenalty($cardId, $penaltyPlayerId);
        $scorePenalty = $this->game->playerPenalties->get($penaltyPlayerId)
            + $this->game->playerTimeoutPenalties->get($penaltyPlayerId);
        $this->bga->playerScore->set($penaltyPlayerId, -$scorePenalty);

        $this->bga->playerStats->inc('penalties_received', 1, $penaltyPlayerId);

        if ($wasTruthful) {
            $this->bga->playerStats->inc('challenges_won', 1, $giverId);
            $this->bga->playerStats->inc('challenges_lost', 1, $receiverId);
        } else {
            $this->bga->playerStats->inc('challenges_won', 1, $receiverId);
            $this->bga->playerStats->inc('challenges_lost', 1, $giverId);
        }

        $this->bga->notify->all('challengeResolved', '', [
            'player_id' => $penaltyPlayerId,
            'card_id' => $cardId,
            'card_type' => $actualType,
            'announced_card_type' => $announcedType,
            'announced_card_name' => $announcedName,
            'was_truthful' => $wasTruthful,
        ]);

        $this->game->setGameStateValue('current_giver', 0);
        $this->game->setGameStateValue('current_receiver', 0);
        $this->game->setGameStateValue('pending_card_id', 0);
        $this->game->clearAnnouncedGift();

        if ($this->game->playerPenalties->get($penaltyPlayerId) >= 3) {
            return EndScore::class;
        }

        if ((int) $this->game->cards->countCardInLocation('deck') === 0) {
            return EndScore::class;
        }

        $this->game->gamestate->changeActivePlayer($penaltyPlayerId);
        $this->game->setGameStateValue('timeout_penalty_pending', 0);
        $this->game->giveExtraTime($penaltyPlayerId);

        return DrawCard::class;
    }
}
