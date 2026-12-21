#!/usr/bin/env node
/**
 * Build-time generator: data/card_set.json -> modules/php/CardSet.php
 * This script reads the single source of truth (card_set.json) and generates
 * the PHP CardSet class used by the game logic.
 *
 * Run with: npm run sync:cards
 */

import fs from 'fs';
import path from 'path';

const __dirname = path.dirname(new URL(import.meta.url).pathname.replace(/^\/([A-Za-z]):/, '$1:'));
const PROJECT_ROOT = path.resolve(__dirname, '..');
const CARD_SET_PATH = path.join(PROJECT_ROOT, 'data', 'card_set.json');
const OUTPUT_PATH = path.join(PROJECT_ROOT, 'modules', 'php', 'CardSet.php');

function generateCardSetPhp(cardSetData) {
    const { schema_version, total_cards, card_types } = cardSetData;

    let php = `<?php
/**
 * Auto-generated from data/card_set.json
 * DO NOT EDIT MANUALLY - run \`npm run sync:cards\` to regenerate
 *
 * Schema version: ${schema_version}
 * Total physical cards: ${total_cards}
 * Unique card types: ${card_types.length}
 */

declare(strict_types=1);

namespace Bga\\Games\\ThatIsNotAHatGameProject;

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
     * @return array<int, array{card_name: string, nbr: int, sprite: int}>
     */
    public static function getCardTypes(): array
    {
        return [
`;

    for (const card of card_types) {
        const { type, name, nbr, sprite, type_arg } = card;
        php += `            ${type} => ['card_name' => clienttranslate('${name.replace(/'/g, "\\'")}'), 'nbr' => ${nbr}, 'sprite' => ${sprite}, 'type_arg' => ${type_arg ?? 1}],\n`;
    }

    php += `        ];
    }
}
`;

    return php;
}

function main() {
    try {
        // Read the source JSON
        const raw = fs.readFileSync(CARD_SET_PATH, 'utf8');
        const cardSetData = JSON.parse(raw);

        // Validate required fields
        if (!cardSetData.schema_version || !cardSetData.total_cards || !Array.isArray(cardSetData.card_types)) {
            throw new Error('Invalid card_set.json: missing required fields');
        }

        // Validate we have 44 unique types and 48 total cards
        const uniqueTypes = cardSetData.card_types.length;
        const totalCards = cardSetData.card_types.reduce((sum, c) => sum + (c.nbr || 1), 0);

        if (uniqueTypes !== 44) {
            console.warn(`Warning: Expected 44 unique card types, found ${uniqueTypes}`);
        }
        if (totalCards !== 48) {
            console.warn(`Warning: Expected 48 total physical cards, found ${totalCards}`);
        }

        // Generate PHP
        const phpCode = generateCardSetPhp(cardSetData);

        // Write output
        fs.writeFileSync(OUTPUT_PATH, phpCode, 'utf8');

        console.log(`✅ Generated ${OUTPUT_PATH}`);
        console.log(`   Schema v${cardSetData.schema_version} | ${uniqueTypes} types | ${totalCards} physical cards`);
    } catch (err) {
        console.error('❌ Failed to generate CardSet.php:', err.message);
        process.exit(1);
    }
}

main();