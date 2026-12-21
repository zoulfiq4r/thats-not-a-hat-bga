<?php
/**
 * Auto-generated from data/card_set.json
 * DO NOT EDIT MANUALLY - run `npm run sync:cards` to regenerate
 *
 * Schema version: 1
 * Total physical cards: 48
 * Unique card types: 44
 */

declare(strict_types=1);

namespace Bga\Games\ThatIsNotAHatGameProject;

/**
 * Central registry of all card types for "That's Not a Hat".
 * Contains name (wrapped in clienttranslate), nbr (count in physical deck),
 * and sprite index (0-based into img/cards.png 12x4 sprite sheet).
 */
final class CardSet
{
    /**
     * Return all card type definitions.
     *
     * @return array<int, array{card_name: string, nbr: int, sprite: int, type_arg: int}>
     */
    public static function getCardTypes(): array
    {
        return [
            1 => ['card_name' => clienttranslate('Hat'), 'nbr' => 1, 'sprite' => 0, 'type_arg' => 1],
            2 => ['card_name' => clienttranslate('Bicycle'), 'nbr' => 1, 'sprite' => 1, 'type_arg' => 2],
            3 => ['card_name' => clienttranslate('T-shirt'), 'nbr' => 1, 'sprite' => 2, 'type_arg' => 1],
            4 => ['card_name' => clienttranslate('Apple'), 'nbr' => 1, 'sprite' => 3, 'type_arg' => 2],
            5 => ['card_name' => clienttranslate('Duck'), 'nbr' => 1, 'sprite' => 4, 'type_arg' => 1],
            6 => ['card_name' => clienttranslate('Key'), 'nbr' => 1, 'sprite' => 5, 'type_arg' => 2],
            7 => ['card_name' => clienttranslate('Mug'), 'nbr' => 1, 'sprite' => 6, 'type_arg' => 1],
            8 => ['card_name' => clienttranslate('Shoe'), 'nbr' => 2, 'sprite' => 7, 'type_arg' => 2],
            9 => ['card_name' => clienttranslate('Plant'), 'nbr' => 1, 'sprite' => 8, 'type_arg' => 1],
            10 => ['card_name' => clienttranslate('Tree'), 'nbr' => 1, 'sprite' => 9, 'type_arg' => 2],
            11 => ['card_name' => clienttranslate('Pizza'), 'nbr' => 2, 'sprite' => 10, 'type_arg' => 1],
            12 => ['card_name' => clienttranslate('Pencil'), 'nbr' => 2, 'sprite' => 11, 'type_arg' => 2],
            13 => ['card_name' => clienttranslate('Clock'), 'nbr' => 2, 'sprite' => 12, 'type_arg' => 1],
            14 => ['card_name' => clienttranslate('Donut'), 'nbr' => 1, 'sprite' => 13, 'type_arg' => 2],
            15 => ['card_name' => clienttranslate('Teacup'), 'nbr' => 1, 'sprite' => 14, 'type_arg' => 1],
            16 => ['card_name' => clienttranslate('Light'), 'nbr' => 1, 'sprite' => 15, 'type_arg' => 2],
            17 => ['card_name' => clienttranslate('Books'), 'nbr' => 1, 'sprite' => 16, 'type_arg' => 1],
            18 => ['card_name' => clienttranslate('Sunglasses'), 'nbr' => 1, 'sprite' => 17, 'type_arg' => 2],
            19 => ['card_name' => clienttranslate('Mushroom'), 'nbr' => 1, 'sprite' => 18, 'type_arg' => 1],
            20 => ['card_name' => clienttranslate('Candle'), 'nbr' => 1, 'sprite' => 19, 'type_arg' => 2],
            21 => ['card_name' => clienttranslate('Soap'), 'nbr' => 1, 'sprite' => 20, 'type_arg' => 1],
            22 => ['card_name' => clienttranslate('Battery'), 'nbr' => 1, 'sprite' => 21, 'type_arg' => 2],
            23 => ['card_name' => clienttranslate('Tape'), 'nbr' => 1, 'sprite' => 22, 'type_arg' => 1],
            24 => ['card_name' => clienttranslate('Button'), 'nbr' => 1, 'sprite' => 23, 'type_arg' => 2],
            25 => ['card_name' => clienttranslate('Ice Cream'), 'nbr' => 1, 'sprite' => 24, 'type_arg' => 1],
            26 => ['card_name' => clienttranslate('Robot'), 'nbr' => 1, 'sprite' => 25, 'type_arg' => 2],
            27 => ['card_name' => clienttranslate('Rocket'), 'nbr' => 1, 'sprite' => 26, 'type_arg' => 1],
            28 => ['card_name' => clienttranslate('Crown'), 'nbr' => 1, 'sprite' => 27, 'type_arg' => 2],
            29 => ['card_name' => clienttranslate('Umbrella'), 'nbr' => 1, 'sprite' => 28, 'type_arg' => 1],
            30 => ['card_name' => clienttranslate('Guitar'), 'nbr' => 1, 'sprite' => 29, 'type_arg' => 2],
            31 => ['card_name' => clienttranslate('Camera'), 'nbr' => 1, 'sprite' => 31, 'type_arg' => 1],
            32 => ['card_name' => clienttranslate('Cactus'), 'nbr' => 1, 'sprite' => 33, 'type_arg' => 2],
            33 => ['card_name' => clienttranslate('Balloon'), 'nbr' => 1, 'sprite' => 34, 'type_arg' => 1],
            34 => ['card_name' => clienttranslate('Spoon'), 'nbr' => 1, 'sprite' => 35, 'type_arg' => 2],
            35 => ['card_name' => clienttranslate('Leaf'), 'nbr' => 1, 'sprite' => 36, 'type_arg' => 1],
            36 => ['card_name' => clienttranslate('Star'), 'nbr' => 1, 'sprite' => 37, 'type_arg' => 2],
            37 => ['card_name' => clienttranslate('Fish'), 'nbr' => 1, 'sprite' => 38, 'type_arg' => 1],
            38 => ['card_name' => clienttranslate('Lemon'), 'nbr' => 1, 'sprite' => 39, 'type_arg' => 2],
            39 => ['card_name' => clienttranslate('Cheese'), 'nbr' => 1, 'sprite' => 41, 'type_arg' => 1],
            40 => ['card_name' => clienttranslate('Bottle'), 'nbr' => 1, 'sprite' => 42, 'type_arg' => 2],
            41 => ['card_name' => clienttranslate('Teddy Bear'), 'nbr' => 1, 'sprite' => 43, 'type_arg' => 1],
            42 => ['card_name' => clienttranslate('Cake'), 'nbr' => 1, 'sprite' => 44, 'type_arg' => 2],
            43 => ['card_name' => clienttranslate('Hammer'), 'nbr' => 1, 'sprite' => 45, 'type_arg' => 1],
            44 => ['card_name' => clienttranslate('Flower'), 'nbr' => 1, 'sprite' => 46, 'type_arg' => 2],
        ];
    }
}