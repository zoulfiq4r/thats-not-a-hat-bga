<?php

declare(strict_types=1);

namespace Bga\Games\ThatIsNotAHatGameProject\States;

use Bga\GameFramework\StateType;
use Bga\GameFramework\States\GameState;
use Bga\GameFramework\States\PossibleAction;
use Bga\GameFramework\UserException;
use Bga\Games\ThatIsNotAHatGameProject\Game;

class DrawCard extends GameState
{
    public function __construct(protected Game $game)
    {
        parent::__construct(
            $game,
            id: 10,
            type: StateType::ACTIVE_PLAYER,
            description: clienttranslate('${actplayer} must draw a card'),
            descriptionMyTurn: clienttranslate('${you} must draw a card'),
        );
    }

    public function getArgs(): array
    {
        $deckCount = (int) $this->game->cards->countCardInLocation('deck');

        return [
            'canDraw' => $deckCount > 0,
            'deckCount' => $deckCount,
        ];
    }

    #[PossibleAction]
    public function actDrawCard(int $activePlayerId, array $args): string
    {
        if ((int) $this->game->cards->countCardInLocation('deck') === 0) {
            return EndScore::class;
        }

        $card = $this->game->cards->pickCard('deck', $activePlayerId);
        if ($card === null) {
            throw new UserException('No cards remain in the deck');
        }

        $cardId = (int) $card['id'];
        $cardType = (int) $card['type'];
        $receivedOrder = $this->game->moveCardToHand($cardId, $activePlayerId, false);

        $oldestCard = $this->game->getOldestCardInHand($activePlayerId, $cardId);
        if ($oldestCard === null) {
            throw new UserException('There is no card available to pass');
        }

        $this->game->setGameStateValue('pending_card_id', (int) $oldestCard['id']);
        $this->game->clearAnnouncedGift();

        $arrowVariant = (int) ($card['type_arg'] ?? 0);
        $arrow = $this->game->getCardArrowDirection($arrowVariant);
        $arrowColor = $this->game->getCardArrowColor($arrowVariant);
        $deckTopBack = $this->game->getDeckTopCardBack();

        $this->bga->notify->all('cardDrawn', '', [
            'player_id' => $activePlayerId,
            'card_id' => $cardId,
            'card_type' => $cardType,
            'card_received_order' => $receivedOrder,
            'arrow' => $arrow,
            'arrow_color' => $arrowColor,
            'deck_top_arrow' => $deckTopBack['arrow'],
            'deck_top_arrow_color' => $deckTopBack['arrow_color'],
        ]);

        \Bga\Games\ThatIsNotAHatGameProject\ActionLogger::trace($this->game, 'draw', [
            'player' => $activePlayerId,
            'card_id' => $cardId,
            'card_type' => $cardType,
            'arrow' => $arrow,
            'arrow_color' => $arrowColor,
            'deck_left' => (int) $this->game->cards->countCardInLocation('deck'),
            'next' => 'PassCard',
        ]);return PassCard::class;
    }

    public function zombie(int $playerId): string
    {
        $this->game->recordTimeoutPenalty($playerId);
        return $this->actDrawCard($playerId, $this->getArgs());
    }
}
