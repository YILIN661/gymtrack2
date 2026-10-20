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