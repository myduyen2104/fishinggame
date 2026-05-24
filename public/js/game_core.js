const GameCore = {
    state: {
        gameId: null,
        playerId: null,
        username: 'Player',
        position: null,
        players: [],
        gameStatus: 'WAITING',
        lastEvent: null
    },

    apiBase: 'api.php',
    poller: null,
    heartbeatTimer: null,
    uiConfig: {
        app_version: window.APP_VERSION || '1.0',
        eat_preview_ms: 2000,
        end_round_countdown_ms: 3000,
        bot_play_delay_ms: 5000,
        bot_draw_delay_ms: 5000,
        turn_timeout_ms: 60000,
        auto_draw_delay_ms: 3000,
        heartbeat_interval_ms: 5000,
        afk_timeout_ms: 15000
    },

    async request(action, data = {}, method = 'GET') {
        let url = `${this.apiBase}?action=${encodeURIComponent(action)}&_=${Date.now()}`;
        const options = {
            method,
            cache: 'no-store',
            headers: {
                'Content-Type': 'application/json',
                'Cache-Control': 'no-cache',
                'Pragma': 'no-cache'
            }
        };

        if (method === 'POST') {
            options.body = JSON.stringify(data);
        } else {
            const params = new URLSearchParams(data).toString();
            if (params) url += `&${params}`;
        }

        try {
            const response = await fetch(url, options);
            return await response.json();
        } catch (error) {
            console.error('API Error:', error);
            return { status: 'error', message: 'Không kết nối được server' };
        }
    },

    async ensureSession() {
        await this.loadUiConfig();
        const current = await this.request('check_session');
        if (current?.status === 'success') {
            this.applyUser(current.user);
            await this.restoreActiveGame();
            return current.user;
        }

        const storedName = localStorage.getItem('cauCaUsername');
        const username = this.isValidUsername(storedName || '')
            ? storedName.trim().replace(/\s+/g, ' ')
            : `Player ${Math.floor(Math.random() * 900 + 100)}`;
        const login = await this.request('login', { username }, 'POST');
        if (login?.status === 'success') {
            localStorage.setItem('cauCaUsername', login.user.username);
            this.applyUser(login.user);
            await this.restoreActiveGame();
            return login.user;
        }

        return null;
    },

    async loadUiConfig() {
        if (this.uiConfigLoaded) return this.uiConfig;
        const res = await this.request('get_ui_config');
        if (res?.status === 'success') {
            this.uiConfig = { ...this.uiConfig, ...(res.config || {}) };
        }
        this.uiConfigLoaded = true;
        return this.uiConfig;
    },

    applyUser(user) {
        this.state.playerId = parseInt(user.user_id);
        this.state.username = user.username || 'Player';
    },

    async updateUsername(username) {
        const res = await this.request('update_username', { username }, 'POST');
        if (res?.status === 'success') {
            localStorage.setItem('cauCaUsername', res.user.username);
            this.applyUser(res.user);
        }
        return res;
    },

    startPolling() {
        if (this.poller) return;
        this.poller = setInterval(() => {
            if (this.state.gameId) {
                this.syncState();
            }
        }, 1200);
    },

    startHeartbeat() {
        if (this.heartbeatTimer) return;
        this.sendHeartbeat();
        this.heartbeatTimer = setInterval(() => this.sendHeartbeat(), this.uiConfig.heartbeat_interval_ms || 5000);
    },

    stopHeartbeat() {
        if (this.heartbeatTimer) {
            clearInterval(this.heartbeatTimer);
            this.heartbeatTimer = null;
        }
    },

    async sendHeartbeat() {
        if (!this.state.gameId || !this.state.playerId) return null;
        return await this.request('heartbeat', {
            game_id: this.state.gameId,
            user_id: this.state.playerId
        }, 'POST');
    },

    async createGame() {
        await this.ensureSession();
        const res = await this.request('create_game');
        if (res?.status === 'success') {
            this.state.gameId = res.game_id;
            localStorage.setItem('cauCaGameId', String(res.game_id));
            return res.game_id;
        }
        return null;
    },

    async joinGame(gameId) {
        await this.ensureSession();
        const res = await this.request('join_game', {
            game_id: gameId,
            user_id: this.state.playerId,
            username: this.state.username,
            position: null
        }, 'POST');

        if (res?.status === 'success') {
            this.state.gameId = gameId;
            this.state.position = res.assigned_position;
            localStorage.setItem('cauCaGameId', String(gameId));
            this.startPolling();
            this.startHeartbeat();
            return { ok: true, response: res };
        }

        return { ok: false, response: res };
    },

    async setReady(ready) {
        if (!this.state.gameId) return null;
        return await this.request('set_ready', {
            game_id: this.state.gameId,
            user_id: this.state.playerId,
            ready
        }, 'POST');
    },

    async kickPlayer(targetUserId) {
        if (!this.state.gameId) return null;
        return await this.request('kick_player', {
            game_id: this.state.gameId,
            user_id: this.state.playerId,
            target_user_id: targetUserId
        }, 'POST');
    },

    async addBot() {
        if (!this.state.gameId) return null;
        return await this.request('add_bot', {
            game_id: this.state.gameId,
            user_id: this.state.playerId
        }, 'POST');
    },

    async leaveGame() {
        if (!this.state.gameId) return null;
        const res = await this.request('leave_game', {
            game_id: this.state.gameId,
            user_id: this.state.playerId
        }, 'POST');
        if (res?.status === 'success') {
            this.state.gameId = null;
            this.state.position = null;
            this.state.players = [];
            this.state.gameStatus = 'WAITING';
            localStorage.removeItem('cauCaGameId');
            this.stopHeartbeat();
        }
        return res;
    },

    async startGame() {
        if (!this.state.gameId) return null;
        return await this.request('start_game', {
            game_id: this.state.gameId,
            user_id: this.state.playerId
        });
    },

    async playTurn(cardCode, targetCode = null) {
        if (!this.state.gameId) return null;
        return await this.request('play_turn', {
            game_id: this.state.gameId,
            user_id: this.state.playerId,
            card_code: cardCode,
            target_code: targetCode
        }, 'POST');
    },

    async drawCard() {
        if (!this.state.gameId) return null;
        return await this.request('draw_card', {
            game_id: this.state.gameId,
            user_id: this.state.playerId
        }, 'POST');
    },

    async syncState() {
        if (!this.state.gameId) return null;

        const res = await this.request('get_state', { game_id: this.state.gameId });
        if (res?.status === 'error') {
            if (window.GameUI) window.GameUI.handleRemovedFromGame(res.message || 'Bàn chơi không còn tồn tại.');
            return res;
        }
        if (res && !res.message) {
            this.state.players = res.players || [];
            this.state.gameStatus = res.status;
            this.state.lastEvent = res.last_event;
            if (window.GameUI) {
                window.GameUI.render(res);
            }
        }
        return res;
    },

    async restoreActiveGame() {
        const storedGameId = localStorage.getItem('cauCaGameId');
        const res = await this.request('get_active_game', {
            user_id: this.state.playerId,
            game_id: storedGameId || ''
        });
        if (res?.status !== 'success') {
            localStorage.removeItem('cauCaGameId');
            return null;
        }

        this.state.gameId = res.game_id;
        this.state.position = res.assigned_position;
        localStorage.setItem('cauCaGameId', String(res.game_id));
        this.startPolling();
        this.startHeartbeat();
        return res;
    },

    async getUserStats() {
        await this.ensureSession();
        return await this.request('get_user_stats', { user_id: this.state.playerId });
    },

    async getUserHistory(limit = 5) {
        await this.ensureSession();
        return await this.request('get_user_history', { user_id: this.state.playerId, limit });
    },

    isValidUsername(username) {
        return /^[\p{L}\p{M}\p{N} ]+$/u.test(username.trim());
    }
};
