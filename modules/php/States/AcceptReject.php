<?php

declare(strict_types=1);

namespace Bga\Games\ThatIsNotAHatGameProject\States;

use Bga\GameFramework\StateType;
use Bga\GameFramework\States\GameState;
use Bga\GameFramework\States\PossibleAction;
use Bga\GameFramework\UserException;
use Bga\Games\ThatIsNotAHatGameProject\Game;

class AcceptReject extends GameState
{
    public function __construct(protected Game $game)
    {
        parent::__construct(
            $game,
            id: 30,
            type: StateType::ACTIVE_PLAYER,
            description: clienttranslate('${actplayer} must accept or challenge the gift'),
            descriptionMyTurn: clienttranslate('${you} must accept or challenge the gift'),
        );
    }

    public function getArgs(): array
    {
        $giverId = (int) $this->game->getGameStateValue('current_giver');
        $gift = $this->game->getAnnouncedGiftInfo();

        return [
            'giverId' => $giverId,
            'giverName' => $this->game->getPlayerNameById($giverId),
            'announcedCardType' => $gift['type'],
            'announcedCardName' => $gift['name'],
            'isCustomAnnouncement' => $gift['isCustom'],
        ];
    }

    #[PossibleAction]
    public function actAccept(int $activePlayerId): string
    {
        $passedCardId = (int) $this->game->getGameStateValue('pending_card_id');
        $this->assertReceiverHasPassedCard($activePlayerId, $passedCardId);

        // The accepted gift is the newest card, so pass the oldest card already in hand.
        // Check before moving the gift to avoid ending a game on a broken hand invariant.
        $cardToPass = $this->game->getOldestCardInHand($activePlayerId);
        if ($cardToPass === null) {
            throw new UserException('You have no card in hand to pass after accepting the gift');
        }

        $receivedOrder = $this->game->moveCardToHand($passedCardId, $activePlayerId, true);
        $this->bga->notify->all('cardAccepted', '', [
            'player_id' => $activePlayerId,
            'card_id' => $passedCardId,
            'card_received_order' => $receivedOrder,
        ]);

        $cardToPassId = (int) $cardToPass['id'];
        $arrowVariant = (int) ($cardToPass['type_arg'] ?? 0);
        $arrow = $this->game->getCardArrowDirection($arrowVariant);
        $arrowColor = $this->game->getCardArrowColor($arrowVariant);
        $this->game->setCardFaceDown($cardToPassId, true);
        $this->bga->notify->all('cardPreparedToPass', '', [
            'player_id' => $activePlayerId,
            'card_id' => $cardToPassId,
            'arrow' => $arrow,
            'arrow_color' => $arrowColor,
        ]);

        $this->game->setGameStateValue('current_giver', $activePlayerId);
        $this->game->setGameStateValue('pending_card_id', $cardToPassId);
        $this->game->clearAnnouncedGift();

        \Bga\Games\ThatIsNotAHatGameProject\ActionLogger::trace($this->game, 'accept', [
            'receiver' => $activePlayerId,
            'accepted_card_id' => $passedCardId,
            'next_pass_card_id' => $cardToPassId,
            'next' => 'PassCard',
        ]);

        return PassCard::class;
    }

    #[PossibleAction]
    public function actReject(int $activePlayerId): string
    {
        $passedCardId = (int) $this->game->getGameStateValue('pending_card_id');
        $this->assertReceiverHasPassedCard($activePlayerId, $passedCardId);

        \Bga\Games\ThatIsNotAHatGameProject\ActionLogger::trace($this->game, 'reject_challenge', [
            'challenger' => $activePlayerId,
            'card_id' => $passedCardId,
            'next' => 'ChallengeResolution',
        ]);

        return ChallengeResolution::class;
    }

    public function zombie(int $playerId): string
    {
        $this->game->recordTimeoutPenalty($playerId);
        return random_int(1, 100) <= 80
            ? $this->actAccept($playerId)
            : $this->actReject($playerId);
    }

    private function assertReceiverHasPassedCard(int $playerId, int $cardId): void
    {
        $expectedReceiverId = (int) $this->game->getGameStateValue('current_receiver');
        if ($expectedReceiverId !== $playerId) {
            throw new UserException('You are not the receiver');
        }

        $card = $this->game->cards->getCard($cardId);
        if (
            $card === null
            || $card['location'] !== 'gift'
            || (int) $card['location_arg'] !== $playerId
        ) {
            throw new UserException('The received card is not available');
        }
    }
}
