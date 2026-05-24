<?php
$config = parse_ini_file(dirname(__DIR__) . '/config.conf', true) ?: [];
$appVersion = $config['app']['app_version']
    ?? $config['app_version']
    ?? $config['ui']['app_version']
    ?? '1.0';
$assetVersion = rawurlencode((string)$appVersion);
$themeColor = '#0f172a';
?>
<!DOCTYPE html>
<html lang="vi">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Game Câu Cá 52 Lá</title>
    <link rel="manifest" href="manifest.webmanifest?v=<?= $assetVersion ?>">
    <meta name="theme-color" content="<?= $themeColor ?>">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="Bài Câu Cá">
    <link rel="apple-touch-icon" href="images/pwa/icon-192.png?v=<?= $assetVersion ?>">
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/gsap/3.12.2/gsap.min.js"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        'game-bg': '#0f172a',
                        'card-red': '#ef4444',
                        'card-black': '#1e293b'
                    },
                    fontFamily: {
                        sans: ['Inter', 'system-ui', 'sans-serif']
                    }
                }
            }
        };
    </script>
    <link rel="stylesheet" href="css/style.css?v=<?= $assetVersion ?>">
</head>

<body class="bg-game-bg text-white min-h-screen overflow-hidden flex flex-col font-sans">
    <header class="app-header h-14 bg-slate-800/90 backdrop-blur-md flex items-center justify-between px-6 border-b border-slate-700 z-50">
        <div class="header-meta flex items-center gap-4">
            <h1 class="text-xl font-bold text-yellow-400">Game Câu Cá</h1>
            <span id="room-id-display" class="text-slate-400 text-sm hidden">Bàn: <span class="font-mono text-white">#000</span></span>
            <span class="text-slate-400 text-sm">Ván <span id="round-number" class="font-mono text-white">0</span></span>
        </div>
    </header>

    <main id="game-container" class="flex-1 relative">
        <section id="welcome-screen" class="absolute inset-0 grid grid-cols-1 lg:grid-cols-[minmax(320px,420px)_1fr] bg-slate-900 z-40 transition-opacity duration-500">
            <div class="flex items-center justify-center p-6">
                <div class="w-full max-w-md space-y-5">
                    <div>
                        <h2 class="text-3xl font-bold">Vào bàn Câu Cá</h2>
                        <p class="text-slate-400 mt-2">Tạo bàn mới hoặc nhập ID bàn để chơi nhiều ván liên tiếp.</p>
                    </div>

                    <div id="player-profile" class="welcome-profile">
                        <input id="username-input" class="name-input" value="Player" maxlength="15" placeholder="Nhập tên người chơi">
                        <button onclick="GameUI.saveUsername()" class="table-action">Lưu tên</button>
                    </div>

                    <div class="flex gap-2">
                        <input type="text" id="join-room-id" inputmode="numeric" pattern="[0-9]*" oninput="this.value = this.value.replace(/[^0-9]/g, '')" placeholder="Nhập ID bàn (số)..." class="flex-1 bg-slate-800 border border-slate-700 rounded-lg px-4 focus:ring-2 focus:ring-blue-500 outline-none text-white">
                        <button onclick="GameUI.joinGame()" class="px-6 py-3 bg-emerald-600 hover:bg-emerald-500 rounded-lg font-bold transition-all">
                            Vào
                        </button>
                    </div>

                    <button onclick="GameUI.createGame()" class="w-full py-3 px-6 bg-blue-600 hover:bg-blue-500 rounded-lg font-bold transition-all">
                        Tạo bàn mới
                    </button>
                </div>
            </div>

            <aside class="hidden lg:flex flex-col border-l border-slate-800 p-6 gap-5 overflow-y-auto">
                <div class="grid grid-cols-3 gap-3">
                    <div class="stat-box"><span>Ván</span><strong id="stat-games">0</strong></div>
                    <div class="stat-box"><span>Thắng</span><strong id="stat-wins">0</strong></div>
                    <div class="stat-box"><span>Điểm TB</span><strong id="stat-avg">0</strong></div>
                </div>
                <div>
                    <h3 class="font-bold mb-3">Lịch sử gần đây</h3>
                    <div id="history-list" class="space-y-2"></div>
                </div>
            </aside>
        </section>

        <section id="game-table" class="hidden absolute inset-0 grid grid-cols-[260px_1fr_300px]">
            <div id="mobile-sheet-backdrop" class="hidden mobile-sheet-backdrop" onclick="GameUI.closeMobileSheets()"></div>

            <aside id="players-panel" class="side-panel players-panel border-r border-slate-800 p-4 flex flex-col gap-4 overflow-y-auto">
                <div class="mobile-sheet-handle">
                    <span>Người chơi</span>
                    <button onclick="GameUI.closeMobileSheets()" class="mobile-sheet-close">Đóng</button>
                </div>
                <button id="add-bot-btn" onclick="GameUI.addBot()" class="table-action bot-action hidden">Thêm bot</button>
                <button id="leave-game-btn" onclick="GameUI.leaveGame()" class="table-action danger-action">Thoát phòng</button>
                <div class="text-xs text-slate-400">Người được bắt đầu: <span id="starter-name" class="text-white font-semibold">-</span></div>
                <div id="kinh-card-panel" class="hidden">
                    <div class="text-xs text-slate-400 mb-2">Lá cuối người kinh bài thấy</div>
                    <div id="kinh-card"></div>
                </div>
                <div>
                    <h3 class="font-bold mb-2">Người chơi</h3>
                    <div id="players-list" class="space-y-2"></div>
                </div>
            </aside>

            <div class="table-stage relative overflow-hidden">
                <div id="mobile-toolbar" class="mobile-toolbar">
                    <button onclick="GameUI.openMobileSheet('players')" class="mobile-tool-btn">Người chơi</button>
                    <button onclick="GameUI.openMobileSheet('info')" class="mobile-tool-btn">Thông tin</button>
                    <div class="mobile-score-pill">
                        <span>Điểm</span>
                        <strong id="mobile-my-score">0</strong>
                    </div>
                </div>

                <div id="table-top-ui" class="table-top-ui">
                    <div id="game-event" class="event-bar game-popup">Đang chờ...</div>

                    <div id="round-controls" class="round-controls">
                        <button id="ready-btn" onclick="GameUI.toggleReady()" class="table-action hidden" hidden>Sẵn sàng</button>
                        <button id="start-game-btn" onclick="GameUI.startGame()" class="table-action hidden" hidden disabled>Bắt đầu</button>
                        <div id="round-control-status" class="round-control-status">Đang chờ...</div>
                    </div>
                </div>

                <div id="pond-area" class="absolute top-1/2 left-1/2 -translate-x-1/2 -translate-y-1/2 w-full max-w-2xl min-h-64 border-2 border-dashed border-slate-700/60 rounded-lg flex flex-wrap items-center justify-center content-center gap-2 p-4 transition-all">
                    <div class="text-slate-500 text-sm font-medium">Ao cá đang chờ chia bài...</div>
                </div>

                <div id="eat-preview" class="hidden absolute inset-0 z-30 pointer-events-none items-center justify-center">
                    <div class="eat-preview-panel">
                        <div id="eat-preview-title" class="text-sm font-bold text-emerald-300 mb-3">Vừa ăn bài</div>
                        <div id="eat-preview-cards" class="flex gap-4 justify-center"></div>
                    </div>
                </div>

                <button class="deck-stack absolute top-1/2 right-8 -translate-y-1/2" onclick="GameUI.drawCard()" title="Bốc bộ bài">
                    <div class="deck-card d1"></div>
                    <div class="deck-card d2"></div>
                    <div class="deck-card d3"><span id="deck-count">0</span></div>
                    <span class="draw-label">Bốc bài</span>
                </button>

                <div id="my-hand-container" class="absolute bottom-4 left-0 right-0 h-48 flex flex-col items-center">
                    <div id="my-hand" class="flex justify-center items-end h-full w-full max-w-4xl pb-4"></div>
                </div>

                <div class="absolute bottom-60 left-6">
                    <div id="turn-indicator" class="bg-slate-800/90 p-3 rounded-lg border border-slate-700 shadow-xl flex items-center gap-3">
                        <div class="w-3 h-3 rounded-full bg-slate-600 animate-pulse" id="turn-dot"></div>
                        <div>
                            <div class="text-[10px] text-slate-500 uppercase font-bold tracking-wider">Lượt hiện tại</div>
                            <div id="current-turn-name" class="text-sm font-bold text-white">Đang chờ...</div>
                        </div>
                        <div id="turn-timer" class="turn-timer hidden" hidden title="Thời gian còn lại của lượt">--</div>
                    </div>
                </div>

                <div id="game-toast" class="game-toast">
                    Thông báo game
                </div>
            </div>

            <aside id="info-panel" class="side-panel info-panel border-l border-slate-800 p-4 flex flex-col gap-4 overflow-y-auto">
                <div class="mobile-sheet-handle">
                    <span>Thông tin</span>
                    <button onclick="GameUI.closeMobileSheets()" class="mobile-sheet-close">Đóng</button>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div class="stat-box"><span>Điểm ván</span><strong id="my-score">0</strong></div>
                    <div class="stat-box"><span>Tổng điểm</span><strong id="my-total-score">0</strong></div>
                </div>
                <div>
                    <h3 class="font-bold mb-2">Bài đã ăn</h3>
                    <div id="eaten-board" class="space-y-3"></div>
                </div>
                <div>
                    <h3 class="font-bold mb-2">Lịch sử bàn</h3>
                    <div id="table-history" class="space-y-2"></div>
                </div>
            </aside>
        </section>
    </main>

    <div id="eaten-modal" class="hidden fixed inset-0 z-[80] bg-slate-950/80 items-center justify-center p-6">
        <div class="modal-panel">
            <div class="flex items-center justify-between mb-4">
                <h3 id="eaten-modal-title" class="font-bold text-lg">Bài đã ăn</h3>
                <button onclick="GameUI.closeEatenModal()" class="table-action">Đóng</button>
            </div>
            <div id="eaten-modal-cards" class="modal-card-grid"></div>
        </div>
    </div>

    <div id="pwa-notice" class="pwa-notice hidden">
        <span id="pwa-notice-message"></span>
        <button id="pwa-notice-action" class="pwa-notice-action hidden" type="button"></button>
    </div>

    <div id="action-loading-overlay" class="action-loading-overlay hidden" aria-live="polite" aria-busy="true">
        <div class="action-loading-spinner"></div>
    </div>

    <script>
        window.APP_VERSION = <?= json_encode((string)$appVersion) ?>;
    </script>
    <script src="js/game_core.js?v=<?= $assetVersion ?>"></script>
    <script src="js/game_ui.js?v=<?= $assetVersion ?>"></script>
    <script src="js/pwa.js?v=<?= $assetVersion ?>"></script>
</body>

</html>
