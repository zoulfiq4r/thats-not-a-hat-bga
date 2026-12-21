import { Game } from '../../../modules/js/Game.js';

globalThis._ = (text) => String(text);

const query = new URLSearchParams(location.search);
const arrow = query.get('arrow') === 'counter-clockwise' ? -1 : 1;
const cardTypes = {
    1: { card_name: 'Hat', nbr: 1, sprite: 0 },
    2: { card_name: 'Bicycle', nbr: 1, sprite: 1 },
    3: { card_name: 'T-shirt', nbr: 1, sprite: 2 },
    5: { card_name: 'Duck', nbr: 1, sprite: 4 },
    25: { card_name: 'Ice Cream', nbr: 1, sprite: 24 },
    41: { card_name: 'Teddy Bear', nbr: 1, sprite: 40 },
};

const gamedatas = {
    players: {
        1: { id: 1, name: 'Alice', color: 'ff0000', score: 0, penalties: 0 },
        2: { id: 2, name: 'Bob', color: '00aa00', score: 0, penalties: 0 },
        3: { id: 3, name: 'Charlie', color: '0000ff', score: 0, penalties: 0 },
    },
    playerorder: [1, 2, 3],
    gamestate: { active_player: 1 },
    cards: [
        { id: 1, type: 1, location: 'hand', location_arg: 1, card_is_face_down: 0, card_received_order: 1, arrow, arrow_color: 'black' },
        { id: 2, type: 2, location: 'hand', location_arg: 2, card_is_face_down: 0, card_received_order: 2, arrow: 1, arrow_color: 'white' },
        { id: 3, type: 5, location: 'hand', location_arg: 3, card_is_face_down: 0, card_received_order: 3, arrow: 1, arrow_color: 'black' },
    ],
    deck_count: 45,
    deck_top_arrow: 1,
    deck_top_arrow_color: 'white',
    extraTimeGranted: [],
    current_giver: 0,
    current_receiver: 0,
    pending_card_id: 1,
    cardTypes,
};

const registeredStates = {};
const actions = [];
let pendingServerWork = Promise.resolve();

function enterState(name, args = {}, activePlayerId = 1, isActive = true) {
    gamedatas.gamestate.active_player = activePlayerId;
    game.setActivePlayer(activePlayerId);
    registeredStates[name]?.onEnteringState(args, isActive);
}

function nextPlayerForArrow(playerId, direction) {
    const playerIndex = gamedatas.playerorder.indexOf(Number(playerId));
    const nextIndex = (playerIndex + direction + gamedatas.playerorder.length) % gamedatas.playerorder.length;
    return gamedatas.playerorder[nextIndex];
}

async function dispatch(name, args) {
    const handler = game[`notif_${name}`];
    if (typeof handler === 'function') {
        await handler.call(game, args);
    }
}

async function handleAction(name, args = {}) {
    const actorId = Number(gamedatas.gamestate.active_player);
    if (name === 'actDrawCard') {
        const cardId = 48;
        await dispatch('cardDrawn', {
            player_id: actorId,
            card_id: cardId,
            card_type: 5,
            card_received_order: 4,
            arrow: 1,
            arrow_color: 'white',
            deck_top_arrow: -1,
            deck_top_arrow_color: 'black',
        });
        gamedatas.pending_card_id = 1;
        enterState('PassCard', {}, actorId, true);
        return;
    }

    if (name === 'actAnnounceCard') {
        const card = gamedatas.cards.find((item) => Number(item.id) === Number(gamedatas.pending_card_id));
        if (!card || Number(card.location_arg) !== actorId || card.location !== 'hand') {
            globalThis.__lastServerError = 'This card cannot be passed';
            return;
        }

        const receiverId = nextPlayerForArrow(actorId, Number(card.arrow) === -1 ? -1 : 1);
        const announcedType = Number(args.announcedCardType || 0);
        const announcedName = announcedType > 0
            ? cardTypes[announcedType]?.card_name || ''
            : String(args.announcedCustomName || '');
        if (announcedType === 0 && !announcedName.replace(/[\s\u200b-\u200d\ufeff]+/giu, '').trim()) {
            globalThis.__lastServerError = 'Please select a card or type a gift name';
            return;
        }

        globalThis.__lastServerError = null;
        const actualType = Number(card.type);
        gamedatas.current_giver = actorId;
        gamedatas.current_receiver = receiverId;
        gamedatas.announced_card_type = announcedType;
        gamedatas.pending_card_id = Number(card.id);
        await dispatch('cardAnnounced', {
            player_id: actorId,
            receiver_id: receiverId,
            card_id: card.id,
            announced_card_type: announcedType,
            announced_card_name: announcedName,
            arrow: card.arrow,
            arrow_color: card.arrow_color,
            flipped_card_ids: [],
        });
        card.actual_type = actualType;
        enterState('AcceptReject', {
            giverId: actorId,
            announcedCardType: announcedType,
            announcedCardName: announcedName,
            isCustomAnnouncement: announcedType === 0,
        }, receiverId, true);
        return;
    }

    if (name === 'actAccept') {
        const receiverId = actorId;
        const gift = gamedatas.cards.find((item) => item.location === 'gift');
        if (!gift) return;
        await dispatch('cardAccepted', {
            player_id: receiverId,
            card_id: gift.id,
            card_received_order: 4,
        });
        gamedatas.pending_card_id = 2;
        enterState('PassCard', {}, receiverId, true);
        return;
    }

    if (name === 'actReject') {
        enterState('ChallengeResolution', {}, actorId, false);
    }
}

const statusBar = {
    setTitle(title) {
        document.querySelector('#status-title').textContent = title;
    },
    addActionButton(label, callback) {
        const button = document.createElement('button');
        button.type = 'button';
        button.textContent = label;
        button.addEventListener('click', callback);
        document.querySelector('#status-actions').append(button);
    },
    removeActionButtons() {
        document.querySelector('#status-actions').replaceChildren();
    },
};

const bga = {
    gameArea: { getElement: () => document.querySelector('.game-area') },
    states: { register: (name, state) => { registeredStates[name] = state; } },
    statusBar,
    actions: {
        performAction(name, args) {
            const action = { name, args: args || {} };
            actions.push(action);
            globalThis.__lastAction = action;
            pendingServerWork = handleAction(name, args || {});
        },
    },
    players: { getCurrentPlayerId: () => 1 },
    notifications: {
        setupPromiseNotifications() {},
        isFastMode: () => true,
    },
};

const game = new Game(bga);
game.setup(gamedatas);
enterState('DrawCard', { canDraw: true, deckCount: gamedatas.deck_count }, 1, true);

globalThis.__game = game;
globalThis.__actions = actions;
globalThis.__waitForServer = () => pendingServerWork;
globalThis.__enterState = (name, args, activePlayerId, isActive) => enterState(name, args, activePlayerId, isActive);
globalThis.__seedPenalties = (playerId, count) => {
    gamedatas.cards = gamedatas.cards.filter((card) =>
        !(card.location === 'penalty' && Number(card.location_arg) === Number(playerId))
    );
    for (let index = 0; index < count; index += 1) {
        gamedatas.cards.push({
            id: 100 + (Number(playerId) * 10) + index,
            type: 1,
            location: 'penalty',
            location_arg: Number(playerId),
            card_is_face_down: 0,
            card_received_order: 0,
            arrow: 1,
            arrow_color: 'black',
        });
    }
    gamedatas.players[playerId].penalties = count;
    gamedatas.players[playerId].score = -count;
    game.syncTableFromGamedatas();
};
globalThis.__resolveChallenge = async ({ truthful = true } = {}) => {
    const gift = gamedatas.cards.find((card) => card.location === 'gift');
    if (!gift) throw new Error('No gift is available to reveal');
    const giverId = Number(gamedatas.current_giver);
    const receiverId = Number(gamedatas.current_receiver);
    const penalizedId = truthful ? receiverId : giverId;
    const previousPenalties = gamedatas.cards.filter((card) =>
        card.location === 'penalty' && Number(card.location_arg) === penalizedId
    ).length;
    const cardType = Number(gift.actual_type ?? gift.type);
    gift.location = 'penalty';
    gift.location_arg = penalizedId;
    gift.type = cardType;
    gift.card_is_face_down = 0;
    gift.card_received_order = 0;
    gamedatas.players[penalizedId].score = -(previousPenalties + 1);
    await dispatch('challengeResolved', {
        player_id: penalizedId,
        card_id: gift.id,
        card_type: cardType,
        announced_card_type: Number(gamedatas.announced_card_type),
        announced_card_name: cardType === Number(gamedatas.announced_card_type)
            ? cardTypes[cardType]?.card_name || ''
            : 'Wallet',
        was_truthful: truthful,
    });
    if (previousPenalties + 1 >= 3) {
        enterState('EndScore', {}, penalizedId, false);
    } else {
        if (gamedatas.deck_count > 0) {
            gamedatas.extraTimeGranted.push(penalizedId);
        }
        enterState('DrawCard', { canDraw: gamedatas.deck_count > 0, deckCount: gamedatas.deck_count }, penalizedId, true);
    }
};
globalThis.__simulateZombieDraw = async (playerId) => {
    if (Number(playerId) !== Number(gamedatas.gamestate.active_player)) {
        globalThis.__lastServerError = 'You are not the active player';
        return;
    }
    globalThis.__lastServerError = null;
    await handleAction('actDrawCard');
};
globalThis.__tryOutOfTurnAction = (playerId) => {
    if (Number(playerId) !== Number(gamedatas.gamestate.active_player)) {
        globalThis.__lastServerError = 'You are not the active player';
        return false;
    }
    return true;
};
