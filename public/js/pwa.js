(function () {
    const notice = () => document.getElementById('pwa-notice');
    const messageEl = () => document.getElementById('pwa-notice-message');
    const actionBtn = () => document.getElementById('pwa-notice-action');
    let refreshing = false;

    function showNotice(message, actionLabel = '', onAction = null) {
        const box = notice();
        const messageNode = messageEl();
        const button = actionBtn();
        if (!box || !messageNode || !button) return;

        messageNode.innerText = message;
        button.innerText = actionLabel;
        button.classList.toggle('hidden', !actionLabel);
        button.onclick = onAction;
        box.classList.remove('hidden');
    }

    function hideNotice() {
        notice()?.classList.add('hidden');
    }

    function updateOnlineState() {
        if (navigator.onLine) {
            hideNotice();
            if (window.GameCore?.state?.gameId) {
                window.GameCore.syncState();
            }
            return;
        }

        showNotice('Mất kết nối mạng. Game sẽ tự đồng bộ lại khi có mạng.');
    }

    window.addEventListener('online', updateOnlineState);
    window.addEventListener('offline', updateOnlineState);

    if (!('serviceWorker' in navigator)) {
        return;
    }

    window.addEventListener('load', async () => {
        try {
            const version = encodeURIComponent(window.APP_VERSION || '1.0');
            const registration = await navigator.serviceWorker.register(`service-worker.php?v=${version}`);

            registration.addEventListener('updatefound', () => {
                const worker = registration.installing;
                if (!worker) return;

                worker.addEventListener('statechange', () => {
                    if (worker.state === 'installed' && navigator.serviceWorker.controller) {
                        showNotice('Có bản cập nhật mới. Hãy tải lại sau ván này.', 'Tải lại', () => window.location.reload());
                    }
                });
            });
        } catch (error) {
            console.warn('Không thể đăng ký PWA service worker:', error);
        }
    });

    navigator.serviceWorker.addEventListener('controllerchange', () => {
        if (refreshing) return;
        refreshing = true;
    });

    updateOnlineState();
})();
