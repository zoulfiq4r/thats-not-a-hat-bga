/**
 *------
 * BGA framework: Gregory Isabelli & Emmanuel Colin & BoardGameArena
 * ThatIsNotAHatGameProject implementation : © Zoulficar Kanso
 *
 * This code has been produced on the BGA studio platform for use on http://boardgamearena.com.
 * See http://en.boardgamearena.com/#!doc/Studio for more information.
 * -----
 */

export class Game {
    constructor(bga) {
        this.bga = bga;

        this.bga.states.register('MemorizePhase', {
            onEnteringState: () => this.showWaitingState(_('Memorize the objects')),
        });
        this.bga.states.register('DrawCard', {
            onEnteringState: (args, isActive) => this.enterDrawCard(args, isActive),
        });
        this.bga.states.register('PassCard', {
            onEnteringState: (args, isActive) => this.enterPassCard(args, isActive),
        });
        this.bga.states.register('AcceptReject', {
            onEnteringState: (args, isActive) => this.enterAcceptReject(args, isActive),
        });
        this.bga.states.register('ChallengeResolution', {
            onEnteringState: () => this.showWaitingState(_('Resolving the challenge')),
        });
        this.bga.states.register('EndScore', {
            onEnteringState: () => this.showWaitingState(_('Game over')),
        });
    }

    setup(gamedatas) {
        this.gamedatas = gamedatas;
        this.conductPenalties = {};

        const globalPenalties = gamedatas.conduct_point_penalties || {};
        Object.keys(gamedatas.players || {}).forEach((playerId) => {
            const pid = Number(playerId);
            const player = gamedatas.players[playerId] || {};
            const count = Number(
                player.conduct_point_penalties
                ?? globalPenalties[pid]
                ?? globalPenalties[String(pid)]
                ?? 0
            );
            this.conductPenalties[pid] = count;
        });

        this.bga.gameArea.getElement().insertAdjacentHTML('beforeend', `
            <div id="tnh-table">
                <div class="tnh-felt"></div>
                <div class="tnh-deck" id="tnh-deck"></div>
                <div id="tnh-seats"></div>
                <div id="tnh-gift" class="tnh-hidden">
                    <div class="tnh-inner">
                        <div class="tnh-face tnh-back tnh-sp" id="tnh-gift-back" style="--c:12;--r:0"></div>
                        <div class="tnh-face tnh-front tnh-sp" id="tnh-gift-front"></div>
                    </div>
                    <div class="tnh-tag" id="tnh-gift-tag"></div>
                </div>
            </div>
        `);
        this.tableEl = document.getElementById('tnh-table');
        this.renderRecordingNotice();

        this.updateScale();
        new ResizeObserver(() => this.updateScale()).observe(this.tableEl);

        const order = gamedatas.playerorder.map(Number);
        const meIndex = Math.max(0, order.indexOf(this.bga.players.getCurrentPlayerId()));
        this.seatOrder = order.slice(meIndex).concat(order.slice(0, meIndex));
        this.buildSeats();

        this.syncTableFromGamedatas();
        this.buildDeclarationPicker();

        const pendingGift = this.gamedatas.cards?.find((card) => card.location === 'gift');
        if (pendingGift) {
            this.setGiftBack(pendingGift, this.gamedatas.current_giver);
            this.showGiftBetween(Number(this.gamedatas.current_giver), Number(pendingGift.location_arg), 0.65);
        }

        const active = gamedatas.gamestate && gamedatas.gamestate.active_player;
        if (active) this.setActivePlayer(Number(active));

        this.setupNotifications();
    }

    renderRecordingNotice() {
        if (!this.tableEl || document.getElementById('tnh-recording-notice')) return;

        const notice = document.createElement('div');
        notice.id = 'tnh-recording-notice';
        notice.className = 'tnh-recording-notice';
        notice.setAttribute('role', 'status');
        notice.style.cssText = [
            'position:absolute',
            'top:calc(10 * var(--u, 1px))',
            'left:50%',
            'transform:translateX(-50%)',
            'z-index:25',
            'padding:calc(4 * var(--u, 1px)) calc(12 * var(--u, 1px))',
            'border-radius:calc(999 * var(--u, 1px))',
            'background:rgba(15, 23, 42, 0.78)',
            'color:#f8fafc',
            'font-size:calc(12 * var(--u, 1px))',
            'line-height:1.3',
            'white-space:nowrap',
            'pointer-events:none',
        ].join(';');
        notice.textContent = _('Notice: Everything in this game is recorded.');
        this.tableEl.appendChild(notice);
    }

    enterDrawCard(args, isActive) {
        this.resetActions();
        const activeId = Number(this.gamedatas.gamestate?.active_player);
        if (activeId) this.setActivePlayer(activeId);

        this.bga.statusBar.setTitle(
            isActive ? _('${you} must draw a card') : _('${actplayer} must draw a card')
        );
        if (isActive && args?.canDraw) {
            this.bga.statusBar.addActionButton(_('Draw a card'), () => {
                this.bga.actions.performAction('actDrawCard');
            });
        }
    }

    enterPassCard(args, isActive) {
        this.resetActions();
        const activeId = Number(this.gamedatas.gamestate?.active_player);
        if (activeId) this.setActivePlayer(activeId);

        this.bga.statusBar.setTitle(
            isActive
                ? _('${you} must announce and pass the oldest card')
                : _('${actplayer} must announce and pass the oldest card')
        );

        if (!isActive) {
            this.closeDeclarationPicker();
            return;
        }

        const promptDeclaration = () => {
            this.openDeclarationPicker().then((choice) => {
                this.bga.actions.performAction('actAnnounceCard', {
                    announcedCardType: Number(choice?.cardType || 0),
                    announcedCustomName: String(choice?.customName || ''),
                });
            });
        };

        this.bga.statusBar.addActionButton(_('Pass Gift'), promptDeclaration);
        // Give player 5 seconds to view their drawn card before auto-opening picker
        this._pickerTimer = setTimeout(() => promptDeclaration(), 5000);
    }

    enterAcceptReject(args, isActive) {
        this.resetActions();
        this.closeDeclarationPicker();

        const activeId = Number(this.gamedatas.gamestate?.active_player);
        if (activeId) this.setActivePlayer(activeId);

        const giverId = Number(args?.giverId ?? args?.giver_id);
        const isCustom = Boolean(args?.isCustomAnnouncement) || Number(args?.announcedCardType) === 0;
        const rawAnnouncedName = String(args?.announcedCardName ?? '?');
        const announcedName = isCustom ? rawAnnouncedName : _(rawAnnouncedName);
        if (giverId && this.seatOf[giverId] !== undefined) {
            this.showBubble(giverId, `${_('Here is a')} <b>${this.escapeHtml(announcedName)}</b>!`);
        }

        this.bga.statusBar.setTitle(
            isActive
                ? _('${you} must accept or challenge the gift')
                : _('${actplayer} must accept or challenge the gift')
        );

        if (isActive) {
            this.bga.statusBar.addActionButton(_('Accept'), () => {
                this.bga.actions.performAction('actAccept');
            });
            this.bga.statusBar.addActionButton(
                _("That's not a Hat!"),
                () => {
                    this.bga.actions.performAction('actReject');
                },
                { color: 'secondary' }
            );
        }
    }

    showWaitingState(message) {
        this.resetActions();
        this.closeDeclarationPicker();
        this.bga.statusBar.setTitle(message);
    }

    resetActions() {
        this.bga.statusBar.removeActionButtons();
        if (this._pickerTimer) {
            clearTimeout(this._pickerTimer);
            this._pickerTimer = null;
        }
    }

    syncTableFromGamedatas() {
        const deckCount = this.gamedatas.deck_count ?? this.gamedatas.deckCount;
        this.setDeckCount(deckCount, this.gamedatas.deck_top_arrow, this.gamedatas.deck_top_arrow_color);

        const cards = Array.isArray(this.gamedatas.cards) ? this.gamedatas.cards : [];

        this.seatOrder.forEach((playerId) => {
            const player = this.gamedatas.players[playerId];
            // Pass penalty cards array for proper rendering
            const penaltyCards = cards.filter((c) => c.location === 'penalty' && Number(c.location_arg) === playerId);
            this.setPenalties(playerId, penaltyCards.length ? penaltyCards : Number(player?.penalties || 0));

            const handCards = cards
                .filter((c) => c.location === 'hand' && Number(c.location_arg) === playerId)
                .sort((a, b) => Number(a.card_received_order) - Number(b.card_received_order));
            const faceDownCards = handCards.filter((card) =>
                Number(card.card_is_face_down) === 1 || card.type === null
            );
            const faceUpCards = handCards.filter((card) =>
                Number(card.card_is_face_down) !== 1 && card.type !== null
            );
            this.setPlayerHand(playerId, faceDownCards, faceUpCards);
        });
    }

    updateScale() {
        this.tableEl.style.setProperty('--u', (this.tableEl.clientWidth / 1000) + 'px');
    }

    seatPos(i) {
        const n = this.seatOrder.length;
        const layouts = {
            3: [{ x: 50, y: 88 }, { x: 20, y: 20 }, { x: 80, y: 20 }],
            4: [{ x: 50, y: 88 }, { x: 12, y: 50 }, { x: 50, y: 12 }, { x: 88, y: 50 }],
            5: [{ x: 50, y: 88 }, { x: 12, y: 64 }, { x: 28, y: 12 }, { x: 72, y: 12 }, { x: 88, y: 64 }],
            6: [{ x: 35, y: 88 }, { x: 12, y: 62 }, { x: 24, y: 12 }, { x: 76, y: 12 }, { x: 88, y: 62 }, { x: 65, y: 88 }],
            7: [{ x: 50, y: 88 }, { x: 18, y: 82 }, { x: 12, y: 48 }, { x: 24, y: 12 }, { x: 76, y: 12 }, { x: 88, y: 48 }, { x: 82, y: 82 }],
            8: [{ x: 50, y: 88 }, { x: 22, y: 84 }, { x: 12, y: 60 }, { x: 22, y: 18 }, { x: 50, y: 12 }, { x: 78, y: 18 }, { x: 88, y: 60 }, { x: 78, y: 84 }],
        };
        if (layouts[n]) return layouts[n][i % n];

        const a = Math.PI / 2 + (i * 2 * Math.PI) / n;
        return { x: 50 + 38 * Math.cos(a), y: 52 + 33.5 * Math.sin(a) };
    }

    seatGeometry(i) {
        const position = this.seatPos(i);
        const width = this.tableEl.clientWidth || 1000;
        const height = this.tableEl.clientHeight || (width * 10) / 16;
        // The deck is centered at 50% x / 44% y; use its actual center as the target.
        const dx = ((50 - position.x) * width) / 100;
        const dy = ((44 - position.y) * height) / 100;
        const length = Math.hypot(dx, dy) || 1;

        return {
            position,
            dx: dx / length,
            dy: dy / length,
            // In the sprite, the cone tip points right. CSS rotation uses screen coordinates.
            backAngle: (Math.atan2(dy, dx) * 180) / Math.PI,
        };
    }

    placeAt(el, p) {
        el.style.left = p.x + '%';
        el.style.top = p.y + '%';
    }

    lerp(p, q, t) {
        return { x: p.x + (q.x - p.x) * t, y: p.y + (q.y - p.y) * t };
    }

   escapeHtml(s) {
        return String(s).replace(/[&<>"']/g, (c) => ({
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#39;',
        }[c]));
    }

    spriteVars(cardType) {
        const info = this.gamedatas.cardTypes?.[Number(cardType)];
        const idx = info?.sprite !== undefined ? Number(info.sprite) : Math.max(0, Number(cardType) - 1);
        return `--c:${idx % 12};--r:${Math.floor(idx / 12)}`;
    }

    cardName(cardType) {
        if (cardType === null || cardType === undefined) return '?';
        const raw = this.gamedatas.cardTypes?.[Number(cardType)]?.card_name;
        return raw ? _(raw) : '?';
    }

    buildSeats() {
        const seatsEl = document.getElementById('tnh-seats');
        seatsEl.innerHTML = '';
        this.seatOf = {};
        const n = this.seatOrder.length;

        this.seatOrder.forEach((playerId, i) => {
            const player = this.gamedatas.players[playerId];
            this.seatOf[playerId] = i;
            const geometry = this.seatGeometry(i);
            const dx = geometry.dx.toFixed(4);
            const dy = geometry.dy.toFixed(4);
            const seatDeg = geometry.backAngle.toFixed(1);
            // Side seats need their hand farther inward to keep cards clear of the nameplate.
            // Top and bottom seats already have vertical clearance and stay near their current spot.
            const inwardExtra = Math.max(0, Math.min(42, ((Math.abs(geometry.dx) - 0.25) / 0.6) * 42));

            seatsEl.insertAdjacentHTML('beforeend', `
                <div class="tnh-seat" id="tnh-seat-${playerId}" style="--seat-deg:${seatDeg}deg">
                    <div class="tnh-bubble" id="tnh-bubble-${playerId}"></div>
                    <div class="tnh-plate">
                        <div class="tnh-avatar" style="background:#${this.escapeHtml(player.color)}">${this.escapeHtml(player.name.charAt(0).toUpperCase())}</div>
                        <div class="tnh-pname">${this.escapeHtml(player.name)}</div>
                        <div class="tnh-pens" id="tnh-pens-${playerId}"></div>
                    </div>
                    <div class="tnh-hand-slot tnh-hidden" id="tnh-hand-${playerId}" style="--dx:${dx};--dy:${dy};--inward-extra:${inwardExtra.toFixed(1)}">
                    </div>
                </div>
            `);
            this.placeAt(document.getElementById(`tnh-seat-${playerId}`), geometry.position);
            // Pass penalty cards array for proper rendering
            const penaltyCards = Array.isArray(this.gamedatas.cards)
                ? this.gamedatas.cards.filter((c) => c.location === 'penalty' && Number(c.location_arg) === playerId)
                : [];
            this.setPenalties(playerId, penaltyCards.length ? penaltyCards : Number(player.penalties || 0));
        });
    }

   cardBackVars(card) {
        const isRight = Number(card.arrow) === -1;
        const isBlack = String(card.arrow_color || 'white').toLowerCase() === 'black';
        // After orienting the card toward the deck, row 0 is left and row 1 is right.
        const column = isBlack ? 13 : 12;
        const row = isRight ? 1 : 0;
        return `--c:${column};--r:${row}`;
    }

    setPlayerHand(playerId, faceDownCards, faceUpCards) {
        const slot = document.getElementById(`tnh-hand-${playerId}`);
        if (!slot) return;

        const totalCards = faceDownCards.length + faceUpCards.length;
        if (totalCards === 0) {
            slot.classList.add('tnh-hidden');
            slot.replaceChildren();
            return;
        }

        const stackWidth = 68 + Math.max(0, faceDownCards.length - 1) * 6;
        const downCardsHtml = faceDownCards.map((card, index) => `
            <div class="tnh-hand-back tnh-sp"
                 style="${this.cardBackVars(card)};--layer:${index}"
                 aria-label="${_('Face-down card')}"></div>
        `).join('');
        const faceUpHtml = faceUpCards.map((card) => {
            const cardType = Number(card.type);
            return `
                <div class="tnh-hand-faceup">
                    <div class="tnh-hand-flip-inner tnh-hand-flipped" id="tnh-hand-flip-${card.id}">
                        <div class="tnh-face tnh-back tnh-sp" style="${this.cardBackVars(card)}"></div>
                        <div class="tnh-face tnh-front tnh-sp" style="${this.spriteVars(cardType)}"></div>
                    </div>
                    <div class="tnh-hand-tag">${this.escapeHtml(this.cardName(cardType))}</div>
                </div>
            `;
        }).join('');

        slot.innerHTML = `
            ${faceDownCards.length ? `
                <div class="tnh-hand-stack" style="--count:${faceDownCards.length};--stack-width:${stackWidth}">
                    ${downCardsHtml}
                    <span class="tnh-hand-count" aria-label="${faceDownCards.length} face-down cards">${faceDownCards.length}</span>
                </div>
            ` : ''}
            <div class="tnh-hand-faceups">${faceUpHtml}</div>
        `;

        slot.classList.remove('tnh-hidden');
    }

    setDeckCount(count, arrow = 1, arrowColor = 'white') {
        const label = (count === undefined || count === null)
            ? ''
            : `<div class="tnh-deck-count">${_('Deck')} · ${Number(count)}</div>`;
        document.getElementById('tnh-deck').innerHTML = `
            <div class="tnh-card tnh-sp" style="--c:12;--r:0"></div>
            <div class="tnh-card tnh-sp" style="--c:12;--r:0"></div>
            <div class="tnh-card tnh-sp" id="tnh-deck-top" style="${this.cardBackVars({ arrow, arrow_color: arrowColor })}"></div>
            ${label}`;
    }

    setGiftBack(card, giverId = null) {
        const back = document.getElementById('tnh-gift-back');
        if (!back) return;
        let style = this.cardBackVars(card);
        if (giverId !== null) {
            const seatIdx = this.seatOf[Number(giverId)];
            if (seatIdx !== undefined) {
                const seatDeg = this.seatGeometry(seatIdx).backAngle.toFixed(1);
                style += `;--seat-deg:${seatDeg}deg`;
            }
        }
        back.setAttribute('style', style);
    }

    setActivePlayer(playerId) {
        document.querySelectorAll('.tnh-seat').forEach((el) =>
            el.classList.toggle('tnh-active', el.id === `tnh-seat-${playerId}`)
        );
    }

    renderConductBadge(playerId) {
        const conductPoints = Number(this.conductPenalties?.[Number(playerId)] || 0);
        if (conductPoints <= 0) return '';
        const label = _('-${n} pts').replace('${n}', String(conductPoints));
        return `<span class="tnh-conduct-badge" style="display:inline-block;margin-left:4px;padding:1px 6px;border-radius:999px;background:#991b1b;color:#fef2f2;font-size:11px;font-weight:700;line-height:1.2;">${this.escapeHtml(label)}</span>`;
    }

    setPenalties(playerId, penaltyCardsOrCount) {
        const el = document.getElementById(`tnh-pens-${playerId}`);
        if (!el) return;
        const conductBadge = this.renderConductBadge(playerId);

        // Handle array of penalty card objects
        if (Array.isArray(penaltyCardsOrCount)) {
            const cards = penaltyCardsOrCount.filter(
                (c) => c.location === 'penalty' && Number(c.location_arg) === playerId
            );
            if (cards.length === 0) {
                el.innerHTML = `<span class="tnh-pen-empty">${_('no penalty')}</span>${conductBadge}`;
                return;
            }
            const count = cards.length;
            el.innerHTML = cards
                .map((card) => `<span class="tnh-pen tnh-sp" style="${this.cardBackVars({ arrow: card.arrow, arrow_color: 'black' })}"></span>`)
                .join('') + `<span class="tnh-pen-badge">${count}/3</span>${conductBadge}`;
            return;
        }

        // Fallback: numeric count (used during buildSeats)
        const n = Number(penaltyCardsOrCount || 0);
        if (!n) {
            el.innerHTML = `<span class="tnh-pen-empty">${_('no penalty')}</span>${conductBadge}`;
            return;
        }
        el.innerHTML =
            '<span class="tnh-pen tnh-sp" style="--c:13;--r:1"></span>'.repeat(Math.min(n, 3)) +
            `<span class="tnh-pen-badge">${n}/3</span>${conductBadge}`;
    }

    showBubble(playerId, html, ms) {
        const seat = document.getElementById(`tnh-seat-${playerId}`);
        if (!seat) return;
        document.getElementById(`tnh-bubble-${playerId}`).innerHTML = html;
        seat.classList.add('tnh-talking');
        if (ms) setTimeout(() => seat.classList.remove('tnh-talking'), ms);
    }

    hideBubbles() {
        document.querySelectorAll('.tnh-seat').forEach((el) => el.classList.remove('tnh-talking'));
    }

    showGiftBetween(fromId, toId, t = 0.5) {
        const gift = document.getElementById('tnh-gift');
        const from = this.seatPos(this.seatOf[fromId]);
        const to = this.seatPos(this.seatOf[toId]);
        if (gift.classList.contains('tnh-hidden')) {
            this.placeAt(gift, this.lerp(from, { x: 50, y: 50 }, 0.25));
            gift.getBoundingClientRect();
            gift.classList.remove('tnh-hidden');
        }
        this.placeAt(gift, this.lerp(from, to, t));
    }

    moveGiftNextTo(playerId, towardCenter = 0.42) {
        const gift = document.getElementById('tnh-gift');
        const seat = this.seatPos(this.seatOf[playerId]);
        this.placeAt(gift, this.lerp(seat, { x: 50, y: 50 }, towardCenter));
    }

    flipGift(cardType, label = '') {
        const gift = document.getElementById('tnh-gift');
        if (cardType === null) {
            gift.classList.remove('tnh-flipped');
            return;
        }
        document.getElementById('tnh-gift-front').setAttribute('style', this.spriteVars(cardType));
        document.getElementById('tnh-gift-tag').textContent = label;
        gift.classList.add('tnh-flipped');
    }

    hideGift() {
        const gift = document.getElementById('tnh-gift');
        gift.classList.remove('tnh-flipped');
        gift.classList.add('tnh-hidden');
        gift.style.transition = '';
        gift.style.transform = '';
        gift.style.opacity = '';
        gift.style.left = '';
        gift.style.top = '';
    }

    normalizeGiftName(value) {
        return String(value || '')
            .toLowerCase()
            .trim()
            .replace(/[^\p{L}\p{N}]+/gu, '');
    }

    damerauLevenshtein(a, b) {
        const m = a.length;
        const n = b.length;
        if (m === 0) return n;
        if (n === 0) return m;

        const dp = Array.from({ length: m + 1 }, () => new Array(n + 1).fill(0));
        for (let i = 0; i <= m; i += 1) dp[i][0] = i;
        for (let j = 0; j <= n; j += 1) dp[0][j] = j;

        for (let i = 1; i <= m; i += 1) {
            for (let j = 1; j <= n; j += 1) {
                const cost = a[i - 1] === b[j - 1] ? 0 : 1;
                dp[i][j] = Math.min(
                    dp[i - 1][j] + 1,
                    dp[i][j - 1] + 1,
                    dp[i - 1][j - 1] + cost
                );
                if (i > 1 && j > 1 && a[i - 1] === b[j - 2] && a[i - 2] === b[j - 1]) {
                    dp[i][j] = Math.min(dp[i][j], dp[i - 2][j - 2] + cost);
                }
            }
        }
        return dp[m][n];
    }

    fuzzyThreshold(length) {
        if (length <= 2) return 0;
        if (length <= 5) return 1;
        return 2;
    }

    resolveDeclarationChoice(choice) {
        if (!this._resolvePicker) return;
        const resolve = this._resolvePicker;
        this._resolvePicker = null;
        this.closeDeclarationPicker();
        resolve(choice);
    }

    buildDeclarationPicker() {
        if (document.getElementById('tnh-picker')) return;

        const entries = Object.entries(this.gamedatas.cardTypes || {})
            .map(([type, info]) => ({
                cardType: Number(type),
                label: String(_(info.card_name)),
            }))
            .sort((a, b) => a.cardType - b.cardType);

        const itemsHtml = entries.map(({ cardType, label }) => `
            <button type="button"
                    class="tnh-picker-item"
                    data-card-type="${cardType}"
                    data-card-display="${this.escapeHtml(label)}"
                    data-card-label="${this.escapeHtml(label.toLowerCase())}"
                    data-card-norm="${this.escapeHtml(this.normalizeGiftName(label))}">
                <span class="tnh-picker-suggest-badge">${this.escapeHtml(_('Did you mean?'))}</span>
                <div class="tnh-picker-thumb tnh-sp" style="${this.spriteVars(cardType)}"></div>
                <span class="tnh-picker-label">${this.escapeHtml(label)}</span>
            </button>
        `).join('');

        this.bga.gameArea.getElement().insertAdjacentHTML('beforeend', `
            <div id="tnh-picker" role="dialog" aria-label="${this.escapeHtml(_('Declare a gift'))}">
                <div class="tnh-picker-header">
                    <span class="tnh-picker-title">${this.escapeHtml(_('What gift are you passing?'))}</span>
                    <input type="text"
                           id="tnh-picker-search"
                           maxlength="40"
                           placeholder="${this.escapeHtml(_('Search cards or type any gift...'))}"
                           autocomplete="off" />
                </div>
                <div id="tnh-picker-custom" class="tnh-picker-custom">
                    <span id="tnh-picker-hint" class="tnh-picker-hint"></span>
                    <button type="button" id="tnh-picker-custom-btn" class="tnh-picker-custom-btn"></button>
                </div>
                <div id="tnh-picker-grid">${itemsHtml}</div>
            </div>
        `);

        const searchInput = /** @type {HTMLInputElement} */ (document.getElementById('tnh-picker-search'));
        const customBox = document.getElementById('tnh-picker-custom');
        const customBtn = document.getElementById('tnh-picker-custom-btn');

        searchInput.addEventListener('input', () => {
            this.filterDeclarationPicker(searchInput.value);
        });

        searchInput.addEventListener('keydown', (e) => {
            if (e.key !== 'Enter') return;
            e.preventDefault();
            const state = this._pickerState;
            if (!state || !state.raw) return;

            if (state.exactMatchType > 0) {
                this.resolveDeclarationChoice({ cardType: state.exactMatchType, customName: '' });
                return;
            }
            if (state.fuzzyMatches.length > 0 && state.substringCount === 0) {
                customBox.classList.remove('tnh-picker-custom--warn');
                void customBox.offsetWidth;
                customBox.classList.add('tnh-picker-custom--warn');
                customBtn.focus();
                return;
            }
            this.resolveDeclarationChoice({ cardType: 0, customName: state.raw });
        });

        customBtn.addEventListener('click', () => {
            const state = this._pickerState;
            if (!state || !state.raw) return;
            if (state.exactMatchType > 0) {
                this.resolveDeclarationChoice({ cardType: state.exactMatchType, customName: '' });
            } else {
                this.resolveDeclarationChoice({ cardType: 0, customName: state.raw });
            }
        });

        document.getElementById('tnh-picker-grid').addEventListener('click', (e) => {
            const target = /** @type {HTMLElement} */ (e.target);
            const btn = /** @type {HTMLElement | null} */ (target.closest('.tnh-picker-item'));
            if (!btn || !this._resolvePicker) return;

            const chosenType = Number(btn.dataset.cardType);
            this.resolveDeclarationChoice({ cardType: chosenType, customName: '' });
        });
    }

    filterDeclarationPicker(query) {
        const raw = String(query || '').replace(/\s+/g, ' ').trim();
        const q = raw.toLowerCase();
        const normQ = this.normalizeGiftName(raw);
        const maxDist = this.fuzzyThreshold(normQ.length);

        let exactMatchType = 0;
        let exactMatchLabel = '';
        let substringCount = 0;
        const fuzzyMatches = [];

        /** @type {NodeListOf<HTMLElement>} */ (
            document.querySelectorAll('#tnh-picker-grid .tnh-picker-item')
        ).forEach((btn) => {
            const label = btn.dataset.cardLabel || '';
            const displayLabel = btn.dataset.cardDisplay || label;
            const normLabel = btn.dataset.cardNorm || '';

            if (normQ && normLabel === normQ) {
                exactMatchType = Number(btn.dataset.cardType);
                exactMatchLabel = displayLabel;
            }

            const isSubstring = !q || label.includes(q) || (Boolean(normQ) && normLabel.includes(normQ));
            if (isSubstring) {
                btn.style.display = '';
                btn.style.order = '0';
                btn.classList.remove('tnh-picker-item--suggested');
                substringCount += 1;
                return;
            }

            let bestDist = Infinity;
            if (maxDist > 0) {
                bestDist = Math.min(bestDist, this.damerauLevenshtein(normQ, normLabel));
                const words = label.split(/[\s-]+/).map((w) => this.normalizeGiftName(w)).filter(Boolean);
                for (const word of words) {
                    bestDist = Math.min(bestDist, this.damerauLevenshtein(normQ, word));
                }
            }

            if (bestDist <= maxDist) {
                btn.style.display = '';
                btn.style.order = String(bestDist);
                btn.classList.add('tnh-picker-item--suggested');
                fuzzyMatches.push({
                    cardType: Number(btn.dataset.cardType),
                    label: displayLabel,
                    dist: bestDist,
                });
            } else {
                btn.style.display = 'none';
                btn.style.order = '99';
                btn.classList.remove('tnh-picker-item--suggested');
            }
        });

        fuzzyMatches.sort((a, b) => a.dist - b.dist || a.cardType - b.cardType);
        this._pickerState = { raw, exactMatchType, fuzzyMatches, substringCount };

        const customBox = document.getElementById('tnh-picker-custom');
        const hintEl = document.getElementById('tnh-picker-hint');
        const customBtn = document.getElementById('tnh-picker-custom-btn');
        if (!customBox || !hintEl || !customBtn) return;

        customBox.classList.remove('tnh-picker-custom--warn', 'tnh-picker-custom--suggest');
        if (!raw) {
            customBox.classList.remove('tnh-picker-custom--open');
            hintEl.textContent = '';
            customBtn.textContent = '';
            return;
        }

        customBox.classList.add('tnh-picker-custom--open');
        if (exactMatchType > 0) {
            hintEl.textContent = _('Matches a card in the deck');
            customBtn.textContent = _('Select "${name}"').replace('${name}', exactMatchLabel);
        } else if (fuzzyMatches.length > 0 && substringCount === 0) {
            customBox.classList.add('tnh-picker-custom--suggest');
            hintEl.textContent = _('Did you mean ${card}? Click a card below or keep your custom text.')
                .replace('${card}', fuzzyMatches[0].label);
            customBtn.textContent = _('Say custom: "${name}"').replace('${name}', raw);
        } else if (substringCount === 0) {
            hintEl.textContent = _('Not in the deck — announce it anyway!');
            customBtn.textContent = _('Say: "${name}"').replace('${name}', raw);
        } else {
            hintEl.textContent = _('Click a matching card below, or say your custom gift:');
            customBtn.textContent = _('Say: "${name}"').replace('${name}', raw);
        }
    }

    openDeclarationPicker() {
        this.buildDeclarationPicker();

        if (this._pickerTimer) {
            clearTimeout(this._pickerTimer);
            this._pickerTimer = null;
        }

        const picker = document.getElementById('tnh-picker');
        const searchInput = /** @type {HTMLInputElement} */ (document.getElementById('tnh-picker-search'));

        if (!picker.classList.contains('tnh-picker--open')) {
            searchInput.value = '';
            this.filterDeclarationPicker('');
            picker.classList.add('tnh-picker--open');
        }
        searchInput.focus();

        if (this._resolvePicker) {
            return new Promise(() => {});
        }

        return new Promise((resolve) => {
            this._resolvePicker = resolve;
        });
    }

    closeDeclarationPicker() {
        if (this._pickerTimer) {
            clearTimeout(this._pickerTimer);
            this._pickerTimer = null;
        }
        const picker = document.getElementById('tnh-picker');
        if (picker) picker.classList.remove('tnh-picker--open');
        this._resolvePicker = null;
    }

    setupNotifications() {
        this.bga.notifications.setupPromiseNotifications();
    }

    async notif_badWordPenalty(args) {
        const playerId = Number(args.player_id);
        const pointsDeducted = Number(args.points_deducted ?? 1);
        const totalConductPenalty = args.total_conduct_penalty !== undefined
            ? Number(args.total_conduct_penalty)
            : Number(this.conductPenalties?.[playerId] || 0) + pointsDeducted;

        this.conductPenalties[playerId] = totalConductPenalty;

        if (this.gamedatas.players?.[playerId]) {
            const currentScore = Number(this.gamedatas.players[playerId].score || 0);
            const nextScore = currentScore - pointsDeducted;
            this.gamedatas.players[playerId].score = nextScore;
            this.gamedatas.players[playerId].conduct_point_penalties = totalConductPenalty;
            if (this.bga.players?.setPoints) {
                this.bga.players.setPoints(playerId, nextScore);
            }
        }

        this.syncTableFromGamedatas();
        const badge = document.querySelector(`#tnh-pens-${playerId} .tnh-conduct-badge`);
        if (badge instanceof HTMLElement) {
            badge.style.animation = 'none';
            void badge.offsetHeight;
            badge.style.animation = 'tnh-pop 0.4s cubic-bezier(.3,1.6,.4,1)';
        }
    }

    findCard(cardId) {
        if (!Array.isArray(this.gamedatas.cards)) return undefined;
        return this.gamedatas.cards.find((card) => Number(card.id) === Number(cardId));
    }

    delay(ms) {
        if (this.bga.notifications?.isFastMode?.()) return Promise.resolve();
        return new Promise((resolve) => setTimeout(resolve, ms));
    }

    async notif_cardDrawn(args) {
        if (typeof this.gamedatas.deck_count === 'number') {
            this.gamedatas.deck_count = Math.max(0, this.gamedatas.deck_count - 1);
        }
        this.gamedatas.deck_top_arrow = args.deck_top_arrow ?? 1;
        this.gamedatas.deck_top_arrow_color = args.deck_top_arrow_color ?? 'white';
        if (Array.isArray(this.gamedatas.cards)) {
            this.gamedatas.cards.push({
                id: args.card_id,
                type: args.card_type,
                arrow: args.arrow ?? 1,
                arrow_color: args.arrow_color ?? 'white',
                location: 'hand',
                location_arg: args.player_id,
                card_is_face_down: 0,
                card_received_order: args.card_received_order ?? Number.MAX_SAFE_INTEGER,
            });
        }
        this.syncTableFromGamedatas();
    }

    async notif_cardPreparedToPass(args) {
        const card = this.findCard(args.card_id);
        if (card !== undefined) {
            const flipEl = document.getElementById(`tnh-hand-flip-${args.card_id}`);
            if (flipEl && flipEl.classList.contains('tnh-hand-flipped')) {
                flipEl.classList.remove('tnh-hand-flipped');
                await this.delay(750);
            }
            card.type = null;
            card.card_is_face_down = 1;
            card.arrow = args.arrow ?? 1;
            card.arrow_color = args.arrow_color ?? 'white';
        }
        this.syncTableFromGamedatas();
    }

    async notif_cardAnnounced(args) {
        const card = this.findCard(args.card_id);
        if (card !== undefined) {
            card.location = 'gift';
            card.location_arg = args.receiver_id;
            card.type = null;
            card.card_is_face_down = 1;
            card.arrow = args.arrow ?? 1;
            card.arrow_color = args.arrow_color ?? 'white';
            card.card_received_order = Number.MAX_SAFE_INTEGER;
            this.setGiftBack(card, args.player_id);
        }
        const giverId = Number(args.player_id);
        const receiverId = Number(args.receiver_id);
        const announcedType = Number(args.announced_card_type || 0);
        const announcedLabel = announcedType > 0
            ? this.cardName(announcedType)
            : String(args.announced_card_name || '?');

        this.syncTableFromGamedatas();
        this.showBubble(giverId, `${_('Here is a')} <b>${this.escapeHtml(announcedLabel)}</b>!`, 3500);
        if (this.seatOf[giverId] !== undefined && this.seatOf[receiverId] !== undefined) {
            this.showGiftBetween(giverId, receiverId, 0.65);
        }

        const flippedIds = Array.isArray(args.flipped_card_ids) ? args.flipped_card_ids.map(Number) : [];
        if (flippedIds.length > 0) {
            let flippedAny = false;
            for (const flippedId of flippedIds) {
                const flipEl = document.getElementById(`tnh-hand-flip-${flippedId}`);
                if (flipEl) {
                    void flipEl.offsetWidth;
                    flipEl.classList.remove('tnh-hand-flipped');
                    flippedAny = true;
                }
            }
            if (flippedAny) {
                await this.delay(850);
            }
            for (const flippedId of flippedIds) {
                const flippedCard = this.findCard(flippedId);
                if (flippedCard !== undefined) {
                    flippedCard.type = null;
                    flippedCard.card_is_face_down = 1;
                }
            }
            this.syncTableFromGamedatas();
        }
    }

    async notif_cardAccepted(args) {
        const receiverId = Number(args.player_id);
        const oldestCard = this.gamedatas.cards
            .filter((card) => card.location === 'hand'
                && Number(card.location_arg) === receiverId
                && Number(card.id) !== Number(args.card_id))
            .sort((a, b) => Number(a.card_received_order) - Number(b.card_received_order))[0];
        if (oldestCard && Number(oldestCard.card_is_face_down) !== 1 && oldestCard.type !== null) {
            const oldCardFlip = document.getElementById(`tnh-hand-flip-${oldestCard.id}`);
            if (oldCardFlip) {
                oldCardFlip.classList.remove('tnh-hand-flipped');
                await this.delay(850);
            }
        }

        this.hideGift();
        this.hideBubbles();
        const acceptedCard = this.findCard(args.card_id);
        if (acceptedCard) {
            acceptedCard.location = 'hand';
            acceptedCard.location_arg = receiverId;
            acceptedCard.type = null;
            acceptedCard.card_is_face_down = 1;
            acceptedCard.card_received_order = args.card_received_order ?? Number.MAX_SAFE_INTEGER;
        }
        this.syncTableFromGamedatas();
    }

    async notif_challengeResolved(args) {
        const card = this.findCard(args.card_id);
        if (card !== undefined) {
            card.location = 'penalty';
            card.location_arg = args.player_id;
            card.type = args.card_type;
            card.card_is_face_down = 0;
            card.card_received_order = 0;
        }

        const penalizedId = Number(args.player_id);
        const actualType = Number(args.card_type);
        const actualLabel = this.cardName(actualType);

        if (this.seatOf[penalizedId] !== undefined) {
            const gift = document.getElementById('tnh-gift');
            if (gift) {
                gift.classList.remove('tnh-hidden', 'tnh-flipped');
                gift.style.left = '50%';
                gift.style.top = '50%';
            }
            await this.delay(150);
            this.flipGift(actualType, actualLabel);
            await this.delay(900);

            await this.animatePenaltyCardFlight(penalizedId, actualType, actualLabel);
        }

        if (this.gamedatas.players[penalizedId]) {
            this.gamedatas.players[penalizedId].penalties =
                Number(this.gamedatas.players[penalizedId].penalties || 0) + 1;
        }
        this.syncTableFromGamedatas();
        this.animatePenaltyBadgePop(penalizedId);

        this.hideGift();
        this.hideBubbles();
    }

    async animatePenaltyCardFlight(penalizedId, cardType, label) {
        const gift = document.getElementById('tnh-gift');
        const seat = this.seatPos(this.seatOf[penalizedId]);
        const penaltyEl = document.getElementById(`tnh-pens-${penalizedId}`);

        if (!gift || !penaltyEl) return;

        const penaltyRect = penaltyEl.getBoundingClientRect();
        const tableRect = this.tableEl.getBoundingClientRect();
        const targetX = penaltyRect.left - tableRect.left + penaltyRect.width / 2;
        const targetY = penaltyRect.top - tableRect.top + penaltyRect.height / 2;

        gift.style.transition = 'left 0.8s cubic-bezier(.3,.7,.2,1), top 0.8s cubic-bezier(.3,.7,.2,1), transform 0.8s cubic-bezier(.3,.7,.2,1), opacity 0.3s';
        gift.style.left = `${targetX}px`;
        gift.style.top = `${targetY}px`;
        gift.style.transform = 'translate(-50%, -50%) scale(0.6)';

        await this.delay(800);

        gift.style.opacity = '0';
        await this.delay(300);
    }

    animatePenaltyBadgePop(penalizedId) {
        const badge = document.querySelector(`#tnh-pens-${penalizedId} .tnh-pen-badge`);
        if (!(badge instanceof HTMLElement)) return;

        badge.style.animation = 'none';
        void badge.offsetHeight;
        badge.style.animation = 'tnh-pop 0.4s cubic-bezier(.3,1.6,.4,1)';
    }
}