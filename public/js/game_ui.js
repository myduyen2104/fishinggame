const GameUI = {
    selectedCard: null,
    latestState: null,
    lastEventSeen: null,
    lastActionCardsSeen: null,
    lastActionSeen: null,
    eatPreviewTimer: null,
    isActionPending: false,
    ready: false,
    roundEndTransition: null,
    completedRoundEndTransitions: new Set(),
    turnTimerInterval: null,

    async init() {
        window.GameUI = this;
        window.addEventListener('resize', () => this.layoutMyHand());
        document.addEventListener('pointerdown', event => this.handleOutsideCardTap(event), { passive: true });
        this.turnTimerInterval = setInterval(() => this.renderTurnTimer(this.latestState), 1000);
        await GameCore.ensureSession();
        this.updateProfile();
        this.updateProfileVisibility();
        if (GameCore.state.gameId) {
            this.showTable();
            this.setRoomId(GameCore.state.gameId);
            await GameCore.syncState();
            this.showToast('Đã kết nối lại vào bàn đang chơi.', 'success');
        }
        this.loadDashboard();
    },

    updateProfile() {
        const input = document.getElementById('username-input');
        if (input) input.value = GameCore.state.username;
    },

    async saveUsername() {
        const input = document.getElementById('username-input');
        const name = input.value.trim();
        if (name.length > 15) {
            this.showToast('Tên người chơi tối đa 15 ký tự', 'error');
            input.value = name.slice(0, 15);
            return;
        }
        if (!this.isValidUsername(name)) {
            this.showToast('Tên chỉ được gồm chữ cái, số và khoảng trắng', 'error');
            return;
        }
        const res = await GameCore.updateUsername(name);
        if (res?.status === 'success') {
            this.showToast('Đã cập nhật tên người chơi', 'success');
            this.updateProfile();
            if (GameCore.state.gameId) await GameCore.syncState();
        } else {
            this.showToast(res?.message || 'Không đổi được tên', 'error');
        }
    },

    async createGame() {
        const gameId = await GameCore.createGame();
        if (!gameId) {
            this.showToast('Không thể tạo bàn mới!', 'error');
            return;
        }

        const joined = await GameCore.joinGame(gameId);
        if (!joined.ok) {
            this.showToast(joined.response?.message || 'Không thể vào bàn vừa tạo', 'error');
            return;
        }

        this.showTable();
        this.setRoomId(gameId);
        await GameCore.syncState();
        this.showToast('Đã tạo bàn. Chia sẻ ID để mọi người tham gia.', 'success');
    },

    async joinGame() {
        const inputId = document.getElementById('join-room-id').value.trim();
        if (!inputId) {
            this.showToast('Vui lòng nhập ID bàn!', 'error');
            return;
        }
        if (!/^\d+$/.test(inputId)) {
            this.showToast('ID bàn chỉ được nhập số!', 'error');
            return;
        }

        const joined = await GameCore.joinGame(inputId);
        if (joined.ok) {
            this.showTable();
            this.setRoomId(inputId);
            await GameCore.syncState();
            this.showToast('Đã vào bàn!', 'success');
        } else {
            this.showToast(joined.response?.message || 'Không thể vào bàn này!', 'error');
        }
    },

    async toggleReady() {
        this.ready = !this.ready;
        const res = await GameCore.setReady(this.ready);
        if (res?.status === 'success') {
            this.showToast(res.message, 'success');
            await GameCore.syncState();
        } else {
            this.ready = !this.ready;
            this.showToast(res?.message || 'Không cập nhật được sẵn sàng', 'error');
        }
    },

    async startGame() {
        const res = await GameCore.startGame();
        if (res?.status === 'success') {
            this.selectedCard = null;
            this.showToast(res.message || 'Ván mới bắt đầu!', 'success');
            await GameCore.syncState();
        } else {
            this.showToast(res?.message || 'Chưa thể bắt đầu ván bài', 'error');
        }
    },

    async loadDashboard() {
        const statsRes = await GameCore.getUserStats();
        const stats = statsRes?.stats || { total_games: 0, games_won: 0, avg_score: 0 };
        this.setText('stat-games', stats.total_games);
        this.setText('stat-wins', stats.games_won);
        this.setText('stat-avg', stats.avg_score);

        const historyRes = await GameCore.getUserHistory(5);
        this.renderWelcomeHistory(historyRes?.history || []);
    },

    render(gameState) {
        if (!gameState) return;
        this.latestState = gameState;

        const players = gameState.players || [];
        const me = players.find(p => p.user_id == GameCore.state.playerId);
        if (GameCore.state.gameId && !me) {
            this.handleRemovedFromGame('Bạn không còn trong bàn này.');
            return;
        }
        const currentPlayer = players.find(p => p.position == gameState.current_turn);
        const starter = players.find(p => p.position == gameState.starter_position);
        const pondData = gameState.pond_data ? JSON.parse(gameState.pond_data) : [];
        const deckData = gameState.deck_data ? JSON.parse(gameState.deck_data) : [];
        const roundEndCountdown = this.updateRoundEndTransition(gameState);

        this.ready = !!(me && parseInt(me.ready) === 1);
        this.setText('round-number', gameState.round_number || 0);
        this.setText('starter-name', starter ? starter.username : '-');
        this.setText('deck-count', deckData.length);
        this.setText('my-score', me ? this.roundDelta(me.score || 0, players.length) : 0);
        this.setText('my-total-score', me?.total_score || 0);
        this.setText('mobile-my-score', me ? this.roundDelta(me.score || 0, players.length) : 0);
        this.setText('current-turn-name', currentPlayer ? (currentPlayer.user_id == GameCore.state.playerId ? 'Lượt của bạn' : currentPlayer.username) : 'Đang chờ...');
        this.renderDeckState(gameState);
        this.renderTurnTimer(gameState);

        const dot = document.getElementById('turn-dot');
        if (dot) {
            dot.classList.toggle('bg-yellow-500', currentPlayer?.user_id == GameCore.state.playerId);
            dot.classList.toggle('bg-slate-600', currentPlayer?.user_id != GameCore.state.playerId);
        }

        this.renderPlayers(players, gameState);
        this.renderPond(pondData);
        this.renderMyHand(me?.hand_cards ? JSON.parse(me.hand_cards) : []);
        this.renderEatenBoard(players);
        this.renderTableHistory(gameState.round_history || []);
        this.renderKinhCard(gameState, me);
        this.renderControls(gameState, me, starter, players, roundEndCountdown);
        this.renderEvent(gameState.last_event, gameState.last_action, gameState, roundEndCountdown);
        this.renderEatPreview(gameState.last_action_cards, gameState.last_event, gameState.last_action);
        this.renderActionAnimation(gameState.last_action, players);
    },

    renderControls(gameState, me, starter, players, roundEndCountdown = 0) {
        const controls = document.getElementById('round-controls');
        const readyBtn = document.getElementById('ready-btn');
        const startBtn = document.getElementById('start-game-btn');
        const status = document.getElementById('round-control-status');
        const addBotBtn = document.getElementById('add-bot-btn');
        const leaveBtn = document.getElementById('leave-game-btn');
        if (!readyBtn || !startBtn) return;

        const isWaiting = gameState.status === 'WAITING';
        const isStarter = starter && me && starter.user_id == me.user_id;
        const starterIsBot = starter && parseInt(starter.is_bot || 0) === 1;
        const isOwner = parseInt(gameState.owner_user_id || 0) === GameCore.state.playerId;
        const requiredPlayers = players.filter(player => {
            if (player.position == gameState.starter_position) return false;
            return parseInt(player.is_bot || 0) !== 1;
        });
        const allRequiredReady = players.length >= 2 && requiredPlayers.every(player => parseInt(player.ready) === 1);
        const canStart = isWaiting && allRequiredReady && isStarter;
        const shouldShowReady = isWaiting && me && !isStarter && parseInt(me.is_bot || 0) !== 1;
        const shouldShowStart = isWaiting && isStarter;

        this.setElementVisible(controls, isWaiting);
        this.setElementVisible(readyBtn, shouldShowReady && !roundEndCountdown);
        this.setElementVisible(startBtn, shouldShowStart && !roundEndCountdown);
        readyBtn.disabled = !shouldShowReady || !!roundEndCountdown;
        readyBtn.innerText = this.ready ? 'Hủy sẵn sàng' : 'Sẵn sàng';
        readyBtn.classList.toggle('is-ready', this.ready);
        startBtn.disabled = !canStart || !!roundEndCountdown;

        if (status) {
            status.classList.toggle('hidden', !isWaiting);
            if (roundEndCountdown) {
                status.innerText = `Về màn hình sẵn sàng sau ${roundEndCountdown} giây...`;
            } else if (players.length < 2) {
                status.innerText = 'Cần ít nhất 2 người chơi để bắt đầu.';
            } else if (starterIsBot) {
                status.innerText = allRequiredReady
                    ? 'Bot bắt đầu ván này. Ván sẽ tự bắt đầu.'
                    : 'Chờ người chơi thật bấm sẵn sàng.';
            } else if (isStarter) {
                status.innerText = allRequiredReady
                    ? 'Bạn là người bắt đầu. Có thể bấm Bắt đầu.'
                    : 'Chờ người chơi còn lại sẵn sàng.';
            } else {
                status.innerText = this.ready
                    ? 'Bạn đã sẵn sàng. Chờ người bắt đầu ván.'
                    : 'Bạn cần bấm sẵn sàng cho ván mới.';
            }
        }

        if (addBotBtn) {
            addBotBtn.classList.toggle('hidden', !(isOwner && isWaiting && players.length < 4));
        }
        if (leaveBtn) {
            this.setElementVisible(leaveBtn, isWaiting);
        }
    },

    setElementVisible(element, visible) {
        if (!element) return;
        element.hidden = !visible;
        element.classList.toggle('hidden', !visible);
    },

    renderTurnTimer(gameState) {
        const timer = document.getElementById('turn-timer');
        if (!timer) return;

        const isCounting = gameState
            && gameState.status === 'PLAYING'
            && !gameState.pending_draw_user_id
            && gameState.turn_started_at;

        if (!isCounting) {
            this.setElementVisible(timer, false);
            timer.innerText = '--';
            timer.classList.remove('is-warning');
            return;
        }

        const startedAt = this.parseServerTime(gameState.turn_started_at);
        if (!startedAt) {
            this.setElementVisible(timer, false);
            return;
        }

        const timeoutMs = Math.max(0, parseInt(GameCore.uiConfig.turn_timeout_ms || 60000, 10));
        const remainingMs = timeoutMs - (Date.now() - startedAt.getTime());
        const remainingSeconds = Math.max(0, Math.ceil(remainingMs / 1000));

        this.setElementVisible(timer, true);
        timer.innerText = `${remainingSeconds}s`;
        timer.classList.toggle('is-warning', remainingSeconds <= 10);
    },

    parseServerTime(value) {
        if (!value) return null;
        const normalized = String(value).includes('T')
            ? String(value)
            : `${String(value).replace(' ', 'T')}Z`;
        const date = new Date(normalized);
        return Number.isNaN(date.getTime()) ? null : date;
    },

    renderPlayers(players, gameState) {
        const container = document.getElementById('players-list');
        if (!container) return;
        const isOwner = parseInt(gameState.owner_user_id || 0) === GameCore.state.playerId;

        container.innerHTML = players.map(player => {
            const isMe = player.user_id == GameCore.state.playerId;
            const isStarter = player.position == gameState.starter_position;
            const isTurn = player.position == gameState.current_turn && gameState.status === 'PLAYING';
            const isBot = parseInt(player.is_bot || 0) === 1;
            const canKick = isOwner && !isMe && gameState.status === 'WAITING';
            return `
                <div class="player-chip ${isMe ? 'is-me' : ''} ${isTurn ? 'is-turn' : ''}" data-player-id="${player.id}" data-position="${player.position}">
                    <div>
                        <div class="font-semibold">
                            ${player.username}${isMe ? ' (bạn)' : ''}
                            ${parseInt(gameState.owner_user_id || 0) === parseInt(player.user_id) ? ' <span class="owner-badge">Chủ phòng</span>' : ''}
                            ${isBot ? ' <span class="bot-badge">Bot</span>' : ''}
                        </div>
                        <div class="text-xs text-slate-400">Vị trí ${parseInt(player.position) + 1}${isStarter ? ' - bắt đầu' : ''}</div>
                    </div>
                    <div class="player-actions">
                        <div class="text-right">
                            <strong>${player.total_score || 0}</strong>
                            <div class="ready-dot ${parseInt(player.ready) === 1 ? 'on' : ''}"></div>
                        </div>
                        ${canKick ? `<button class="kick-btn" onclick="GameUI.kickPlayer(${player.user_id})">Kích</button>` : ''}
                    </div>
                </div>
            `;
        }).join('');
    },

    renderPond(cards) {
        const container = document.getElementById('pond-area');
        const codes = cards.map(c => `${c.rank}${c.suit}${c.just_drawn ? 'n' : ''}`).join('');
        if (container.getAttribute('data-codes') === codes) {
            this.highlightPondTargets();
            return;
        }
        container.setAttribute('data-codes', codes);

        container.innerHTML = '';
        if (!cards.length) {
            container.innerHTML = '<div class="text-slate-500 text-sm font-medium">Ao cá đang trống...</div>';
            return;
        }

        cards.forEach(card => {
            const cardEl = this.createCardElement(card, { compact: true });
            cardEl.dataset.code = this.cardCode(card);
            if (card.just_drawn) cardEl.classList.add('just-drawn');
            cardEl.onclick = () => this.handlePondCardClick(this.cardCode(card));
            container.appendChild(cardEl);
            gsap.from(cardEl, { y: -10, opacity: 0, duration: 0.2 });
        });
        this.highlightPondTargets();
    },

    renderMyHand(cards) {
        const container = document.getElementById('my-hand');
        const codes = cards.map(c => this.cardCode(c)).join('');
        if (container.getAttribute('data-codes') === codes) return;
        container.setAttribute('data-codes', codes);
        container.setAttribute('data-last-hand', JSON.stringify(cards));

        container.innerHTML = '';
        const center = (cards.length - 1) / 2;

        cards.forEach((card, index) => {
            const code = this.cardCode(card);
            const cardEl = this.createCardElement(card);
            cardEl.classList.add('hand-card');
            cardEl.dataset.code = code;
            if (this.selectedCard === code) cardEl.classList.add('selected');

            const rotate = this.isMobile() ? 0 : (index - center) * 4;
            const translateY = this.isMobile() ? 0 : Math.abs(index - center) * 4;
            cardEl.style.setProperty('--hand-rotate', `${rotate}deg`);
            cardEl.style.setProperty('--hand-y', `${translateY}px`);
            cardEl.style.zIndex = index + 1;
            cardEl.onclick = () => this.handleHandCardClick(code);
            container.appendChild(cardEl);
            gsap.from(cardEl, { y: 20, opacity: 0, duration: 0.25, delay: index * 0.015 });
        });
        this.layoutMyHand();
    },

    layoutMyHand() {
        const container = document.getElementById('my-hand');
        if (!container) return;

        const cards = Array.from(container.querySelectorAll('.hand-card'));
        if (!cards.length) return;

        cards.forEach(card => {
            card.style.marginLeft = '0px';
            card.style.setProperty('--hand-overlap', '0px');
        });

        if (cards.length === 1) return;

        const cardWidth = cards[0].getBoundingClientRect().width;
        const availableWidth = container.clientWidth;
        const totalWidth = cardWidth * cards.length;
        const requiredOverlap = Math.max(0, (totalWidth - availableWidth) / (cards.length - 1));
        const maxOverlap = cardWidth * (this.isMobile() ? 0.72 : 0.62);
        const overlap = Math.min(requiredOverlap, maxOverlap);

        cards.forEach((card, index) => {
            if (index > 0) {
                card.style.marginLeft = `${-overlap}px`;
            }
            card.style.setProperty('--hand-overlap', `${overlap}px`);
        });
    },

    renderEatenBoard(players) {
        const board = document.getElementById('eaten-board');
        if (!board) return;

        board.innerHTML = players.map(player => {
            const eaten = player.eaten_cards ? JSON.parse(player.eaten_cards) : [];
            const cards = eaten.slice(-4).map(card => this.createCardHtml(card, true)).join('');
            return `
                <div class="eaten-row">
                    <div class="flex justify-between text-sm mb-2">
                        <span class="font-semibold">${player.username}</span>
                        <span class="text-yellow-400">${this.roundDelta(player.score || 0, players.length)} điểm</span>
                    </div>
                    <div class="mini-cards">${cards || '<span class="text-xs text-slate-500">Chưa ăn bài</span>'}</div>
                    <button class="view-eaten-btn" onclick="GameUI.openEatenModal(${player.id})">Xem tất cả (${eaten.length})</button>
                </div>
            `;
        }).join('');
    },

    renderTableHistory(history) {
        const list = document.getElementById('table-history');
        if (!list) return;

        if (!history.length) {
            list.innerHTML = '<div class="text-slate-500 text-sm">Chưa có ván nào.</div>';
            return;
        }

        const players = JSON.parse(history[0].players_data || '[]').sort((a, b) => a.position - b.position);
        const header = `<tr><th>Ván</th>${players.map(p => `<th>${p.username}</th>`).join('')}</tr>`;
        const rows = history.slice().reverse().map(item => {
            const roundPlayers = JSON.parse(item.players_data || '[]');
            return `<tr><td>${item.round_no}</td>${players.map(p => {
                const found = roundPlayers.find(rp => rp.id == p.id || rp.user_id == p.user_id);
                return `<td>${found ? (found.final_score ?? 0) : '-'}</td>`;
            }).join('')}</tr>`;
        }).join('');
        list.innerHTML = `<table class="round-history-table">${header}${rows}</table>`;
    },

    renderWelcomeHistory(history) {
        const list = document.getElementById('history-list');
        if (!list) return;
        if (!history.length) {
            list.innerHTML = '<div class="text-slate-500 text-sm">Chưa có ván nào hoàn thành.</div>';
            return;
        }

        list.innerHTML = history.map(item => {
            const players = JSON.parse(item.players_data || '[]');
            const me = players.find(p => p.user_id == GameCore.state.playerId);
            return `
                <div class="history-item">
                    <div>
                        <div class="font-semibold">Bàn #${item.game_id} - Ván ${item.round_no || 1}</div>
                        <div class="text-xs text-slate-400">${item.game_date || ''}</div>
                    </div>
                    <div class="text-yellow-400 font-bold">${me ? (me.final_score ?? me.score ?? 0) : '-'} điểm</div>
                </div>
            `;
        }).join('');
    },

    renderKinhCard(gameState, me) {
        const panel = document.getElementById('kinh-card-panel');
        const slot = document.getElementById('kinh-card');
        if (!panel || !slot) return;

        const isKinhPlayer = me && gameState.kinh_bai_user_id && me.user_id == gameState.kinh_bai_user_id;
        const card = gameState.kinh_bai_last_card ? JSON.parse(gameState.kinh_bai_last_card) : null;
        panel.classList.toggle('hidden', !(isKinhPlayer && card));
        slot.innerHTML = isKinhPlayer && card ? this.createCardHtml(card) : '';
    },

    renderEvent(event, actionJson = null, gameState = null, roundEndCountdown = 0) {
        const bar = document.getElementById('game-event');
        if (!bar) return;
        if (roundEndCountdown) {
            bar.innerText = `Ván đã kết thúc. Về màn hình sẵn sàng sau ${roundEndCountdown} giây...`;
            return;
        }
        if (this.shouldResetWaitingEvent(gameState)) {
            bar.innerText = 'Đang chờ ván mới...';
            this.lastEventSeen = null;
            return;
        }
        if (!event) {
            bar.innerText = gameState?.status === 'WAITING' ? 'Đang chờ...' : '';
            return;
        }
        const eventHtml = this.createEventHtml(event, actionJson, gameState);
        if (eventHtml) {
            bar.innerHTML = eventHtml;
        } else {
            bar.innerText = event;
        }
        if (event !== this.lastEventSeen) {
            this.lastEventSeen = event;
            this.showToast(eventHtml || event, 'success', { html: !!eventHtml });
            gsap.fromTo(bar, { y: -8, opacity: 0.4 }, { y: 0, opacity: 1, duration: 0.25 });
        }
    },

    createEventHtml(event, actionJson = null, gameState = null) {
        if (!actionJson) return null;

        let action = null;
        try {
            action = typeof actionJson === 'string' ? JSON.parse(actionJson) : actionJson;
        } catch (error) {
            return null;
        }
        if (!action?.type || !action.card) return null;

        const playerName = this.escapeHtml(action.player_name || 'Người chơi');
        const player = `<strong class="player-name">${playerName}</strong>`;
        const card = this.cardNameHtml(action.card);
        const target = action.target ? this.cardNameHtml(action.target) : '';
        const targets = Array.isArray(action.targets) ? action.targets : [];
        const targetList = targets.map(targetCard => this.cardNameHtml(targetCard)).join(', ');
        const hint = gameState?.pending_draw_user_id
            ? ' <span class="event-hint">Hãy bấm bộ bài để bốc bài.</span>'
            : '';

        if (action.type === 'play_card' && action.combo === 'poker' && targets.length) {
            return `${player} <span class="action-word action-play">đánh</span> ${card} và <span class="action-word action-eat">ăn Cú Poker</span> ${targetList}.${hint}`;
        }

        if (action.type === 'play_card' && action.ate && target) {
            return `${player} <span class="action-word action-play">đánh</span> ${card} và <span class="action-word action-eat">ăn</span> ${target}.${hint}`;
        }

        if (action.type === 'play_card') {
            return `${player} <span class="action-word action-play">thả</span> ${card} xuống ao.${hint}`;
        }

        if (action.type === 'draw_card' && action.ate && target) {
            return `${player} <span class="action-word action-draw">bốc</span> ${card} và <span class="action-word action-eat">ăn</span> ${target}.`;
        }

        if (action.type === 'draw_card') {
            return `${player} <span class="action-word action-draw">bốc</span> ${card}, không ăn được nên đặt lên ao.`;
        }

        return this.escapeHtml(event);
    },

    renderEatPreview(actionCardsJson, eventKey = '', actionJson = null) {
        const previewKey = `${eventKey || ''}:${actionCardsJson || ''}`;
        if (!actionCardsJson || previewKey === this.lastActionCardsSeen) return;
        this.lastActionCardsSeen = previewKey;

        let cards = [];
        try {
            cards = JSON.parse(actionCardsJson || '[]');
        } catch (error) {
            return;
        }
        if (!cards.length) return;

        const overlay = document.getElementById('eat-preview');
        const cardSlot = document.getElementById('eat-preview-cards');
        const title = document.getElementById('eat-preview-title');
        if (!overlay || !cardSlot) return;

        const playerName = this.actionPlayerName(actionJson);
        if (title) {
            title.innerHTML = playerName
                ? `<span class="text-white">${this.escapeHtml(playerName)}</span> vừa ăn bài`
                : 'Vừa ăn bài';
        }
        cardSlot.innerHTML = cards.map(card => this.createCardHtml(card)).join('');
        overlay.classList.remove('hidden');
        overlay.classList.add('flex');

        gsap.fromTo('#eat-preview .card', { y: 24, scale: 0.9, opacity: 0 }, {
            y: 0,
            scale: 1,
            opacity: 1,
            duration: 0.35,
            stagger: 0.08,
            ease: 'back.out'
        });

        clearTimeout(this.eatPreviewTimer);
        this.eatPreviewTimer = setTimeout(() => {
            gsap.to('#eat-preview .card', {
                y: -20,
                opacity: 0,
                duration: 0.25,
                onComplete: () => {
                    overlay.classList.add('hidden');
                    overlay.classList.remove('flex');
                }
            });
        }, GameCore.uiConfig.eat_preview_ms || 2000);
    },

    actionPlayerName(actionJson) {
        if (!actionJson) return '';
        try {
            const action = typeof actionJson === 'string' ? JSON.parse(actionJson) : actionJson;
            return action?.player_name || '';
        } catch (error) {
            return '';
        }
    },

    renderActionAnimation(actionJson, players) {
        if (!actionJson) return;

        let action = null;
        try {
            action = typeof actionJson === 'string' ? JSON.parse(actionJson) : actionJson;
        } catch (error) {
            return;
        }
        if (!action?.id || this.lastActionSeen === action.id || !action.card) return;
        this.lastActionSeen = action.id;

        const stage = document.querySelector('.table-stage');
        if (!stage) return;

        const sourceRect = this.actionSourceRect(action);
        const destRect = this.actionDestinationRect(action);
        if (!sourceRect || !destRect) return;

        const flyer = this.createCardElement(action.card, { compact: true });
        flyer.classList.add('flying-card');
        flyer.style.left = `${sourceRect.left}px`;
        flyer.style.top = `${sourceRect.top}px`;
        flyer.style.width = `${sourceRect.width}px`;
        flyer.style.height = `${sourceRect.height}px`;
        document.body.appendChild(flyer);

        gsap.fromTo(flyer, {
            x: 0,
            y: 0,
            scale: action.type === 'draw_card' ? 0.82 : 0.9,
            rotation: action.type === 'draw_card' ? -8 : 0,
            opacity: 0.95
        }, {
            x: destRect.left + destRect.width / 2 - (sourceRect.left + sourceRect.width / 2),
            y: destRect.top + destRect.height / 2 - (sourceRect.top + sourceRect.height / 2),
            scale: destRect.width / sourceRect.width,
            rotation: 0,
            opacity: 1,
            duration: action.type === 'draw_card' ? 0.52 : 0.46,
            ease: 'power2.out',
            onComplete: () => {
                gsap.to(flyer, {
                    opacity: 0,
                    scale: (destRect.width / sourceRect.width) * 0.96,
                    duration: 0.16,
                    onComplete: () => flyer.remove()
                });
            }
        });
    },

    actionSourceRect(action) {
        if (action.type === 'draw_card') {
            const deck = document.querySelector('.deck-stack .deck-card.d3') || document.querySelector('.deck-stack');
            return deck?.getBoundingClientRect();
        }

        const playerChip = document.querySelector(`.player-chip[data-player-id="${action.player_id}"]`);
        if (playerChip) {
            const rect = playerChip.getBoundingClientRect();
            return {
                left: rect.left + rect.width / 2 - 34,
                top: rect.top + rect.height / 2 - 48,
                width: 68,
                height: 95
            };
        }

        return this.virtualPlayerRect(parseInt(action.position || 0, 10));
    },

    actionDestinationRect(action) {
        const cardCode = this.cardCode(action.card);
        const pondCard = document.querySelector(`#pond-area .card[data-code="${cardCode}"]`);
        if (pondCard) return pondCard.getBoundingClientRect();

        const pond = document.getElementById('pond-area');
        if (!pond) return null;
        const rect = pond.getBoundingClientRect();
        return {
            left: rect.left + rect.width / 2 - 36,
            top: rect.top + rect.height / 2 - 51,
            width: 72,
            height: 101
        };
    },

    virtualPlayerRect(position) {
        const stage = document.querySelector('.table-stage') || document.body;
        const rect = stage.getBoundingClientRect();
        const width = 68;
        const height = 95;
        const spots = [
            { left: rect.left + rect.width / 2 - width / 2, top: rect.bottom - height - 22 },
            { left: rect.left + 18, top: rect.top + rect.height / 2 - height / 2 },
            { left: rect.left + rect.width / 2 - width / 2, top: rect.top + 18 },
            { left: rect.right - width - 18, top: rect.top + rect.height / 2 - height / 2 },
        ];
        return { ...spots[position] || spots[0], width, height };
    },

    handleHandCardClick(code) {
        if (this.isActionPending) return;
        if (this.selectedCard === code) {
            this.playTurn(code, null);
            this.clearSelectedCard();
        } else {
            this.selectedCard = code;
            document.querySelectorAll('#my-hand .card').forEach(card => {
                card.classList.toggle('selected', card.dataset.code === code);
            });
            this.highlightPondTargets();
        }
    },

    handlePondCardClick(pondCode) {
        if (this.isActionPending) return;
        if (this.selectedCard) {
            if (!this.canSelectedCardEat(pondCode)) {
                this.showToast('Lá này không ăn được. Hãy chọn lá đang được đánh dấu.', 'error');
                return;
            }
            this.playTurn(this.selectedCard, pondCode);
            this.clearSelectedCard();
        } else {
            this.showToast('Chọn 1 lá bài trên tay trước!', 'error');
        }
    },

    handleOutsideCardTap(event) {
        if (!this.selectedCard) return;

        const target = event.target;
        if (target.closest('#my-hand .card') || target.closest('#pond-area .card')) {
            return;
        }

        this.clearSelectedCard();
    },

    clearSelectedCard() {
        this.selectedCard = null;
        document.querySelectorAll('#my-hand .card').forEach(card => card.classList.remove('selected'));
        document.querySelectorAll('#pond-area .card').forEach(card => card.classList.remove('can-eat', 'best-eat'));
        document.getElementById('pond-area')?.classList.remove('has-selection');
    },

    async playTurn(handCode, pondCode) {
        if (!this.beginActionLoading()) return;
        try {
            const res = await GameCore.playTurn(handCode, pondCode);
            if (res?.status === 'success') {
                this.clearSelectedCard();
                await GameCore.syncState();
            } else {
                this.showToast(res?.message || 'Thao tác không hợp lệ', 'error');
            }
        } finally {
            this.endActionLoading();
        }
    },

    async drawCard() {
        if (!this.canDrawNow()) {
            this.showToast('Chỉ bốc bài khi đến lượt bốc bộ bài của bạn.', 'error');
            return;
        }
        if (!this.beginActionLoading()) return;
        try {
            const res = await GameCore.drawCard();
            if (res?.status === 'success') {
                await GameCore.syncState();
            } else {
                this.showToast(res?.message || 'Chưa thể bốc bài', 'error');
            }
        } finally {
            this.endActionLoading();
        }
    },

    beginActionLoading() {
        if (this.isActionPending) return false;
        this.isActionPending = true;
        document.getElementById('action-loading-overlay')?.classList.remove('hidden');
        return true;
    },

    endActionLoading() {
        this.isActionPending = false;
        document.getElementById('action-loading-overlay')?.classList.add('hidden');
    },

    renderDeckState(gameState) {
        const deck = document.querySelector('.deck-stack');
        if (!deck) return;
        const canDraw = gameState.status === 'PLAYING'
            && gameState.pending_draw_user_id == GameCore.state.playerId
            && !this.isActionPending;
        deck.classList.toggle('need-draw', canDraw);
        deck.classList.toggle('is-disabled', !canDraw);
        deck.disabled = !canDraw;
        deck.setAttribute('aria-disabled', canDraw ? 'false' : 'true');
        deck.title = canDraw ? 'Bốc bài' : 'Chỉ bốc bài khi đến lượt bốc bộ bài của bạn';
    },

    canDrawNow() {
        const gameState = this.latestState;
        return !!gameState
            && gameState.status === 'PLAYING'
            && gameState.pending_draw_user_id == GameCore.state.playerId
            && !this.isActionPending;
    },

    shouldResetWaitingEvent(gameState) {
        if (!gameState || gameState.status !== 'WAITING') return false;
        const hasDeck = !!(gameState.deck_data && JSON.parse(gameState.deck_data || '[]').length);
        const hasPond = !!(gameState.pond_data && JSON.parse(gameState.pond_data || '[]').length);
        const event = gameState.last_event || '';
        return !hasDeck && !hasPond && event.includes('Ván đã kết thúc');
    },

    updateRoundEndTransition(gameState) {
        if (!this.shouldResetWaitingEvent(gameState)) {
            this.clearRoundEndTransition();
            return 0;
        }

        const key = `${GameCore.state.gameId || gameState.id || 'game'}:${gameState.round_number || 0}:${gameState.last_event || ''}`;
        if (this.completedRoundEndTransitions.has(key)) return 0;

        const duration = Math.max(0, parseInt(GameCore.uiConfig.end_round_countdown_ms || 3000, 10));
        if (!this.roundEndTransition || this.roundEndTransition.key !== key) {
            this.clearRoundEndTransition();
            this.roundEndTransition = {
                key,
                endsAt: Date.now() + duration,
                timer: setInterval(() => this.refreshRoundEndCountdown(), 250)
            };
        }

        const remainingMs = this.roundEndTransition.endsAt - Date.now();
        if (remainingMs <= 0) {
            this.completeRoundEndTransition();
            return 0;
        }

        return Math.max(1, Math.ceil(remainingMs / 1000));
    },

    refreshRoundEndCountdown() {
        if (!this.roundEndTransition || !this.latestState) return;
        const remainingMs = this.roundEndTransition.endsAt - Date.now();
        if (remainingMs <= 0) {
            this.completeRoundEndTransition();
            GameCore.syncState();
            return;
        }

        const remainingSeconds = Math.max(1, Math.ceil(remainingMs / 1000));
        const bar = document.getElementById('game-event');
        const status = document.getElementById('round-control-status');
        if (bar) bar.innerText = `Ván đã kết thúc. Về màn hình sẵn sàng sau ${remainingSeconds} giây...`;
        if (status) status.innerText = `Về màn hình sẵn sàng sau ${remainingSeconds} giây...`;
    },

    completeRoundEndTransition() {
        if (!this.roundEndTransition) return;
        this.completedRoundEndTransitions.add(this.roundEndTransition.key);
        this.clearRoundEndTransition();
    },

    clearRoundEndTransition() {
        if (this.roundEndTransition?.timer) {
            clearInterval(this.roundEndTransition.timer);
        }
        this.roundEndTransition = null;
    },

    async kickPlayer(targetUserId) {
        const res = await GameCore.kickPlayer(targetUserId);
        if (res?.status === 'success') {
            this.showToast(res.message || 'Đã kích người chơi khỏi bàn', 'success');
            await GameCore.syncState();
        } else {
            this.showToast(res?.message || 'Không thể kích người chơi', 'error');
        }
    },

    async addBot() {
        const res = await GameCore.addBot();
        if (res?.status === 'success') {
            this.showToast(res.message || 'Đã thêm bot', 'success');
            await GameCore.syncState();
        } else {
            this.showToast(res?.message || 'Không thể thêm bot', 'error');
        }
    },

    async leaveGame() {
        const res = await GameCore.leaveGame();
        if (res?.status === 'success') {
            this.returnToWelcome(res.message || 'Bạn đã rời bàn.');
        } else {
            this.showToast(res?.message || 'Không thể rời bàn', 'error');
        }
    },

    openEatenModal(playerId) {
        const player = (this.latestState?.players || []).find(p => p.id == playerId);
        if (!player) return;
        const eaten = player.eaten_cards ? JSON.parse(player.eaten_cards) : [];
        document.getElementById('eaten-modal-title').innerText = `Bài đã ăn - ${player.username}`;
        document.getElementById('eaten-modal-cards').innerHTML = eaten.map(card => this.createCardHtml(card)).join('') || '<div class="text-slate-400">Chưa ăn bài</div>';
        document.getElementById('eaten-modal').classList.remove('hidden');
        document.getElementById('eaten-modal').classList.add('flex');
    },

    closeEatenModal() {
        document.getElementById('eaten-modal').classList.add('hidden');
        document.getElementById('eaten-modal').classList.remove('flex');
    },

    openMobileSheet(type) {
        const target = type === 'players' ? 'players-panel' : 'info-panel';
        document.querySelectorAll('.side-panel').forEach(panel => {
            panel.classList.toggle('is-open', panel.id === target);
        });
        document.getElementById('mobile-sheet-backdrop')?.classList.remove('hidden');
        document.body.classList.add('mobile-sheet-open');
    },

    closeMobileSheets() {
        document.querySelectorAll('.side-panel').forEach(panel => panel.classList.remove('is-open'));
        document.getElementById('mobile-sheet-backdrop')?.classList.add('hidden');
        document.body.classList.remove('mobile-sheet-open');
    },

    handleRemovedFromGame(message) {
        GameCore.state.gameId = null;
        GameCore.state.position = null;
        GameCore.state.players = [];
        localStorage.removeItem('cauCaGameId');
        GameCore.stopHeartbeat();
        this.returnToWelcome(message || 'Bạn không còn trong bàn này.');
    },

    highlightPondTargets() {
        document.querySelectorAll('#pond-area .card').forEach(card => card.classList.remove('can-eat', 'best-eat'));
        const pondArea = document.getElementById('pond-area');
        pondArea?.classList.toggle('has-selection', !!this.selectedCard);
        if (!this.selectedCard || !this.latestState) return;

        const myCard = this.findMyCard(this.selectedCard);
        const pond = this.latestState.pond_data ? JSON.parse(this.latestState.pond_data) : [];
        if (!myCard) return;

        let bestCode = null;
        let bestScore = -1;
        pond.forEach(card => {
            if (this.canEat(myCard, card)) {
                const score = this.cardScore(card);
                if (score > bestScore) {
                    bestScore = score;
                    bestCode = this.cardCode(card);
                }
            }
        });

        document.querySelectorAll('#pond-area .card').forEach(card => {
            const canEat = pond.some(p => this.cardCode(p) === card.dataset.code && this.canEat(myCard, p));
            card.classList.toggle('can-eat', canEat);
            card.classList.toggle('best-eat', card.dataset.code === bestCode);
        });
    },

    canSelectedCardEat(pondCode) {
        if (!this.selectedCard || !this.latestState) return false;
        const myCard = this.findMyCard(this.selectedCard);
        const pond = this.latestState.pond_data ? JSON.parse(this.latestState.pond_data) : [];
        const target = pond.find(card => this.cardCode(card) === pondCode);
        return !!(myCard && target && this.canEat(myCard, target));
    },

    findMyCard(code) {
        const me = (this.latestState?.players || []).find(p => p.user_id == GameCore.state.playerId);
        const hand = me?.hand_cards ? JSON.parse(me.hand_cards) : [];
        return hand.find(card => this.cardCode(card) === code);
    },

    canEat(card, target) {
        const v1 = this.rankValue(card.rank);
        const v2 = this.rankValue(target.rank);
        if (v1 < 10 && v2 < 10) return v1 + v2 === 10;
        if (v1 >= 10 && v2 >= 10) return v1 === v2;
        return false;
    },

    rankValue(rank) {
        if (rank === 'A') return 1;
        if (rank === 'J') return 11;
        if (rank === 'Q') return 12;
        if (rank === 'K') return 13;
        return parseInt(rank, 10);
    },

    cardScore(card) {
        const red = card.suit === 'H' || card.suit === 'D';
        if (red) {
            if (card.rank === 'A') return 20;
            if (['9', '10', 'J', 'Q', 'K'].includes(card.rank)) return 10;
            if (!Number.isNaN(parseInt(card.rank, 10))) return parseInt(card.rank, 10);
        }
        if (!red && card.rank === 'A') return 5;
        return 0;
    },

    roundDelta(score, playerCount) {
        const thresholds = { 2: 110, 3: 70, 4: 55 };
        return parseInt(score || 0) - (thresholds[playerCount] || 0);
    },

    cardNameHtml(card) {
        const red = card.color === 'Red' || card.suit === 'H' || card.suit === 'D';
        const label = this.escapeHtml(this.cardLabel(card));
        return `<strong class="card-name ${red ? 'card-name-red' : 'card-name-black'}">${label}</strong>`;
    },

    cardLabel(card) {
        const suitNames = { H: 'Cơ', D: 'Rô', C: 'Chuồn', S: 'Bích' };
        const rankNames = { A: 'Át', J: 'J', Q: 'Q', K: 'K' };
        return `${rankNames[card.rank] || card.rank} ${suitNames[card.suit] || card.suit}`;
    },

    escapeHtml(value) {
        const div = document.createElement('div');
        div.innerText = value ?? '';
        return div.innerHTML;
    },

    createCardElement(card, opts = {}) {
        const wrapper = document.createElement('div');
        wrapper.innerHTML = this.createCardHtml(card, opts.compact);
        return wrapper.firstElementChild;
    },

    createCardHtml(card, mini = false) {
        const red = card.color === 'Red' || card.suit === 'H' || card.suit === 'D';
        const suitNames = { H: 'Cơ', D: 'Rô', C: 'Chuồn', S: 'Bích' };
        const suitSymbols = { H: '♥', D: '♦', C: '♣', S: '♠' };
        const imagePath = this.cardImagePath(card);
        const fallbackPath = this.cardPngPath(card);
        return `
            <div class="card ${mini ? 'mini-card' : ''} ${red ? 'card-red' : 'card-black'}" title="${suitNames[card.suit] || card.suit}">
                <img class="card-image" src="${imagePath}" data-fallback-src="${fallbackPath}" alt="${card.rank} ${suitNames[card.suit] || card.suit}" onerror="GameUI.handleCardImageError(this)">
                <div class="card-content image-fallback-hidden">
                    <div class="text-sm font-bold leading-none">${card.rank}</div>
                    <div class="text-2xl self-center">${suitSymbols[card.suit] || card.suit}</div>
                    <div class="text-[10px] self-center">${suitNames[card.suit] || card.suit}</div>
                    <div class="text-sm font-bold leading-none self-end rotate-180">${card.rank}</div>
                </div>
            </div>
        `;
    },

    cardCode(card) {
        return `${card.rank}${card.suit}`;
    },

    cardImagePath(card) {
        const suitNames = { H: 'hearts', D: 'diamonds', C: 'clubs', S: 'spades' };
        const rankNames = { A: 'ace', J: 'jack', Q: 'queen', K: 'king' };
        return `images/cards-svg/${rankNames[card.rank] || card.rank}_of_${suitNames[card.suit] || card.suit}.svg?v=${this.assetVersion()}`;
    },

    cardPngPath(card) {
        const suitNames = { H: 'hearts', D: 'diamonds', C: 'clubs', S: 'spades' };
        const rankNames = { A: 'ace', J: 'jack', Q: 'queen', K: 'king' };
        if (card.rank === '2') return `images/cards/2${card.suit}.png?v=${this.assetVersion()}`;
        return `images/cards/${rankNames[card.rank] || card.rank}_of_${suitNames[card.suit] || card.suit}.png?v=${this.assetVersion()}`;
    },

    assetVersion() {
        return encodeURIComponent(window.APP_VERSION || GameCore.uiConfig.app_version || '1.0');
    },

    handleCardImageError(img) {
        const fallbackSrc = img.dataset.fallbackSrc;
        if (fallbackSrc && img.src.indexOf(fallbackSrc) === -1) {
            img.src = fallbackSrc;
            img.dataset.fallbackSrc = '';
            return;
        }

        img.classList.add('hidden');
        img.nextElementSibling?.classList.remove('image-fallback-hidden');
    },

    showTable() {
        document.getElementById('welcome-screen').classList.add('opacity-0', 'pointer-events-none');
        document.getElementById('game-table').classList.remove('hidden');
        this.updateProfileVisibility();
        gsap.from('#game-table', { opacity: 0, duration: 0.45 });
    },

    returnToWelcome(message) {
        this.closeMobileSheets();
        this.selectedCard = null;
        this.latestState = null;
        document.getElementById('game-table').classList.add('hidden');
        document.getElementById('welcome-screen').classList.remove('opacity-0', 'pointer-events-none');
        this.updateProfileVisibility();
        const room = document.getElementById('room-id-display');
        room?.classList.add('hidden');
        if (message) this.showToast(message, 'success');
    },

    setRoomId(gameId) {
        const room = document.getElementById('room-id-display');
        room.classList.remove('hidden');
        room.querySelector('span').innerText = `#${gameId}`;
        this.updateProfileVisibility();
    },

    updateProfileVisibility() {
        const profile = document.getElementById('player-profile');
        if (!profile) return;
        profile.classList.toggle('hidden', !!GameCore.state.gameId);
    },

    isValidUsername(name) {
        return /^[\p{L}\p{M}\p{N} ]+$/u.test(name);
    },

    showToast(msg, type = 'info', opts = {}) {
        if (this.isMobile()) return;

        const toast = document.getElementById('game-toast');
        if (opts.html) {
            toast.innerHTML = msg;
        } else {
            toast.innerText = msg;
        }
        toast.classList.remove('error', 'success');
        if (type === 'error') toast.classList.add('error');
        if (type === 'success') toast.classList.add('success');

        const toastTop = toast.getBoundingClientRect().top;
        const maxY = Math.max(40, window.innerHeight * 0.3 - toastTop);
        gsap.to(toast, { xPercent: -50, y: maxY, opacity: 1, duration: 0.35, ease: 'back.out' });
        setTimeout(() => gsap.to(toast, { xPercent: -50, y: -20, opacity: 0, duration: 0.35 }), 3600);
    },

    setText(id, value) {
        const el = document.getElementById(id);
        if (el) el.innerText = value;
    },

    isMobile() {
        return window.matchMedia('(max-width: 767px)').matches;
    }
};

window.onload = () => GameUI.init();
