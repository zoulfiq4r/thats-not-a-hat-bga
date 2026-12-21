<?php

declare(strict_types=1);

namespace Bga\Games\ThatIsNotAHatGameProject\States;

use Bga\GameFramework\Actions\Types\StringParam;
use Bga\GameFramework\StateType;
use Bga\GameFramework\States\GameState;
use Bga\GameFramework\States\PossibleAction;
use Bga\GameFramework\UserException;
use Bga\Games\ThatIsNotAHatGameProject\Game;

if (!function_exists(__NAMESPACE__ . '\\mb_strlen')) {
    function mb_strlen(string $value): int
    {
        return preg_match_all('/./us', $value, $matches) ?: 0;
    }
}

class PassCard extends GameState
{
    /**
     * Disallowed words/phrases (checked case-insensitively after normalizing letters/numbers).
     * Add or edit entries here as needed for your test or moderation list.
     *
     * @var string[]
     */
    private const BAD_WORDS = [
        'badword',
        'idiot',
        'stupid',
        'dumb',
        'moron',
        'trash',
        'loser',
        'jerk',
        'fool',
        'scam',
    ];

    public function __construct(protected Game $game)
    {
        parent::__construct(
            $game,
            id: 20,
            type: StateType::ACTIVE_PLAYER,
            description: clienttranslate('${actplayer} must announce and pass the oldest card'),
            descriptionMyTurn: clienttranslate('${you} must announce and pass your oldest card'),
        );
    }

    public function getArgs(): array
    {
        $cardTypes = [];
        foreach (Game::$CARD_TYPES as $type => $cardInfo) {
            $cardTypes[] = [
                'type' => $type,
                'name' => $cardInfo['card_name'],
            ];
        }

        return [
            'cardTypes' => $cardTypes,
            'pendingCardId' => (int) $this->game->getGameStateValue('pending_card_id'),
        ];
    }

    #[PossibleAction]
    public function actAnnounceCard(
        int $activePlayerId,
        int $announcedCardType = 0,
        #[StringParam] string $announcedCustomName = '',
    ): string {
        $resolvedType = 0;
        $displayName = '';

        if ($announcedCardType < 0) {
            throw new UserException('Invalid announced card');
        }

        if ($announcedCardType > 0) {
            if (!isset(Game::$CARD_TYPES[$announcedCardType])) {
                throw new UserException('Invalid announced card');
            }
            $resolvedType = $announcedCardType;
            $displayName = (string) Game::$CARD_TYPES[$resolvedType]['card_name'];
        } else {
            $cleanName = $this->sanitizeCustomGiftName($announcedCustomName);
            if ($cleanName === '') {
                throw new UserException('Please select a card or type a gift name');
            }
            if (mb_strlen($cleanName) > 40) {
                throw new UserException('Gift name must be 40 characters or fewer');
            }

            $matchedType = $this->game->findCardTypeByName($cleanName);
            if ($matchedType > 0) {
                $resolvedType = $matchedType;
                $displayName = (string) Game::$CARD_TYPES[$matchedType]['card_name'];
            } else {
                $displayName = $cleanName;
            }
        }

        $cardId = (int) $this->game->getGameStateValue('pending_card_id');
        $card = $this->game->cards->getCard($cardId);
        if (
            $card === null
            || $card['location'] !== 'hand'
            || (int) $card['location_arg'] !== $activePlayerId
        ) {
            throw new UserException('This card cannot be passed');
        }

        $matchedBadWord = $this->findBadWord($announcedCustomName !== '' ? $announcedCustomName : $displayName);
        if ($matchedBadWord !== null) {
            $totalConductPenalty = $this->game->addConductPointPenalty($activePlayerId, 1);

            \Bga\Games\ThatIsNotAHatGameProject\ActionLogger::trace($this->game, 'bad_word_penalty', [
                'player_id' => $activePlayerId,
                'points_deducted' => 1,
                'total_conduct_penalty' => $totalConductPenalty,
                'matched_word' => $matchedBadWord,
                'announced_name' => $displayName,
            ]);

            $this->bga->notify->all(
                'badWordPenalty',
                clienttranslate('${player_name} loses 1 point for using a disallowed word.'),
                [
                    'player_id' => $activePlayerId,
                    'points_deducted' => 1,
                    'total_conduct_penalty' => $totalConductPenalty,
                ]
            );
        }

        $arrowVariant = (int) ($card['type_arg'] ?? 0);
        $arrow = $this->game->getCardArrowDirection($arrowVariant);
        $arrowColor = $this->game->getCardArrowColor($arrowVariant);
        $receiverId = $this->game->getNextPlayerInTurnOrder($activePlayerId, $arrow);

        $this->game->setGameStateValue('current_giver', $activePlayerId);
        $this->game->setGameStateValue('current_receiver', $receiverId);
        $this->game->setGameStateValue('announced_card_type', $resolvedType);
        $this->bga->globals->set('announced_card_name', $resolvedType === 0 ? $displayName : '');
        $this->game->setGameStateValue('pending_card_id', $cardId);

        $this->game->moveCardToGift((int) $cardId, (int) $receiverId);
        // Hide any newly drawn face-up card in the active player's hand once they make their move.
        $flippedCardIds = $this->game->flipFaceUpHandCardsDown($activePlayerId);

        $notifArgs = [
            'player_id' => $activePlayerId,
            'receiver_id' => $receiverId,
            'card_id' => $cardId,
            'announced_card_type' => $resolvedType,
            'announced_card_name' => $displayName,
            'card_name' => $displayName,
            'arrow' => $arrow,
            'arrow_color' => $arrowColor,
            'flipped_card_ids' => $flippedCardIds,
        ];
        if ($resolvedType > 0) {
            $notifArgs['i18n'] = ['card_name'];
        }

        $this->bga->notify->all(
            'cardAnnounced',
            '',
            $notifArgs
        );

        $this->bga->playerStats->inc('cards_passed', 1, $activePlayerId);

        \Bga\Games\ThatIsNotAHatGameProject\ActionLogger::trace($this->game, 'announce_pass', [
            'giver' => $activePlayerId,
            'receiver' => $receiverId,
            'card_id' => $cardId,
            'actual_type' => (int) $card['type'],
            'announced_type' => $resolvedType,
            'announced_name' => $displayName,
            'arrow' => $arrow,
            'arrow_color' => $arrowColor,
            'next' => 'SwitchToReceiver',
        ]);

        return SwitchToReceiver::class;
    }

    public function zombie(int $playerId): string
    {
        $this->game->recordTimeoutPenalty($playerId);
        $cardTypes = array_keys(Game::$CARD_TYPES);
        $announcedCardType = $cardTypes[array_rand($cardTypes)];

        return $this->actAnnounceCard($playerId, $announcedCardType);
    }

    private function findBadWord(string $text): ?string
    {
        $normalizedText = $this->game->normalizeGiftName($text);
        if ($normalizedText === '') {
            return null;
        }

        foreach (self::BAD_WORDS as $badWord) {
            $cleanBadWord = $this->game->normalizeGiftName($badWord);
            if ($cleanBadWord !== '' && str_contains($normalizedText, $cleanBadWord)) {
                return $badWord;
            }
        }

        return null;
    }

    private function sanitizeCustomGiftName(string $raw): string
    {
        $stripped = strip_tags($raw);
        $noZeroWidth = preg_replace('/[\x{200B}-\x{200D}\x{FEFF}]+/u', '', $stripped) ?? '';
        $noControls = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $noZeroWidth) ?? '';
        $collapsed = preg_replace('/\s+/u', ' ', $noControls) ?? '';
        return trim($collapsed);
    }
}