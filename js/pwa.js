(function () {
    'use strict';

    let registration = null;
    let installEvent = null;
    const ui = {};

    function buildBar() {
        const bar = document.createElement('div');
        bar.id = 'gt-status';
        bar.setAttribute('role', 'status');
        bar.setAttribute('aria-live', 'polite');

        ui.dot = document.createElement('span');
        ui.dot.className = 'gt-dot';
        ui.text = document.createElement('span');
        ui.pending = document.createElement('span');
        ui.pending.className = 'gt-pending';

        ui.install = document.createElement('button');
        ui.install.type = 'button';
        ui.install.textContent = 'Install app';
        ui.install.hidden = true;
        ui.install.addEventListener('click', onInstallClick);

        ui.notify = document.createElement('button');
        ui.notify.type = 'button';
        ui.notify.textContent = 'Enable notifications';
        ui.notify.hidden = true;
        ui.notify.addEventListener('click', onNotifyClick);

        bar.append(ui.dot, ui.text, ui.pending, ui.install, ui.notify);
        document.body.append(bar);
        document.body.style.paddingBottom = '48px';
        ui.bar = bar;
    }

    async function pendingCount() {
        try { return await GymDB.countPending(); } catch (e) { return 0; }
    }

    async function refreshStatus() {
        if (!ui.bar) return;
        const online = navigator.onLine;
        const count = await pendingCount();
        ui.bar.classList.toggle('offline', !online);
        ui.text.textContent = online ? 'Online' : 'Offline: changes are saved on this device';
        ui.pending.textContent = count + ' waiting to send';
        ui.pending.classList.toggle('has', count > 0);
    }

    function onInstallClick() {
        if (!installEvent) return;
        installEvent.prompt();
        installEvent.userChoice.finally(() => {
            installEvent = null;
            ui.install.hidden = true;
        });
    }

    function updateNotifyButton() {
        ui.notify.hidden = !('Notification' in window) || Notification.permission !== 'default';
    }

    async function onNotifyClick() {
        if (!('Notification' in window)) return;
        await Notification.requestPermission();
        updateNotifyButton();
    }

    async function notify(title, body) {
        if (!('Notification' in window) || Notification.permission !== 'granted') return false;
        if (!('serviceWorker' in navigator)) return false;
        try {
            const reg = registration || await navigator.serviceWorker.ready;
            await reg.showNotification(title, {
                body,
                icon: new URL('icons/icon-192.png', document.baseURI).href,
                badge: new URL('icons/icon-192.png', document.baseURI).href,
                tag: 'gymtrack-sync',
            });
            return true;
        } catch (e) {
            return false;
        }
    }

    function registerWorker() {
        if (!('serviceWorker' in navigator)) return;
        navigator.serviceWorker.register('sw.js')
            .then((reg) => { registration = reg; })
            .catch((err) => console.warn('Service worker failed:', err));
    }

    function start() {
        buildBar();
        updateNotifyButton();
        refreshStatus();
        registerWorker();
    }

    window.addEventListener('online', refreshStatus);
    window.addEventListener('offline', refreshStatus);
    window.addEventListener('beforeinstallprompt', (event) => {
        event.preventDefault();
        installEvent = event;
        if (ui.install) ui.install.hidden = false;
    });
    window.addEventListener('appinstalled', () => {
        installEvent = null;
        if (ui.install) ui.install.hidden = true;
    });

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start);
    } else {
        start();
    }

    window.GymPWA = { refreshStatus, notify };
})();