/* profile.html: member details, current plan, plan history, photo upload.
   Details and the profile photo come from the database through api-profile.php.
   Photos are cropped to a square, shrunk to 256px and sent to the server.
   The current plan, plan history and cancelling come from the database through api-plans.php. */
   (function () {
    'use strict';

    var A = window.IFAccount;
    var PROFILE_API = 'API/api-profile.php';   // adjust if your folder differs
    var AUTH_API = 'API/api-auth.php';
    var SESSION = 'if_auth_session';
    var me = null;                              // filled in from the server

    var PLANS_API = 'API/api-plans.php';
    var TYPES = ['image/jpeg', 'image/png', 'image/webp'];
    var MAX_BYTES = 8 * 1024 * 1024;
    var $ = function (id) { return document.getElementById(id); };

    /* ---------- server calls ---------- */

    function api(url, body) {
        var options = body ? { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) } : {};
        return fetch(url, options)
            .then(function (res) { return res.json(); })
            .catch(function () { return { success: false, message: 'Could not reach the server. Please try again.' }; });
    }

    // Not logged in (or not a member): back to the login page
    api(PROFILE_API + '?action=get').then(function (result) {
        if (!result.success) {
            var expired = result.data && result.data.session === 'expired';
            location.replace('login.html' + (expired ? '?expired=1' : ''));
            return;
        }
        me = result.data;
        start();
    });

    function prettyDate(s) {
        var p = s.split('-').map(Number);
        return new Date(p[0], p[1] - 1, p[2]).toLocaleDateString(undefined, { day: 'numeric', month: 'short', year: 'numeric' });
    }

    function todayStr() {
        var d = new Date();
        return d.getFullYear() + '-' + ('0' + (d.getMonth() + 1)).slice(-2) + '-' + ('0' + d.getDate()).slice(-2);
    }

    function el(tag, className, text) {
        var node = document.createElement(tag);
        if (className) node.className = className;
        if (text != null) node.textContent = text;
        return node;
    }

    function start() {

    /* ---------- details ---------- */

    $('p-name').textContent = me.name || '';
    $('p-id').textContent = me.gym_id || '';
    $('p-branch').textContent = (me.branch ? me.branch + ' branch' : '');
    $('p-email').textContent = me.email || '';

    function paintPhoto() {
        if (A && A.paintAvatar) A.paintAvatar($('profile-avatar'), { name: me.name, avatar: me.avatar || null });
        $('remove-photo').hidden = !me.avatar;
        if (A && A.refresh) A.refresh();
    }
    paintPhoto();

    /* ---------- plan, history and cancelling ---------- */

    var now = $('plan-now');
    var history = $('history');
    var cancelModal = $('cancel-modal');
    var target = null;   // the plan shown on the "Current plan" card

    var plansData = { membership: { plan: null, amount: null, expires_on: null }, records: [] };

    function isActive(record) { return record.status !== 'cancelled'; }

    function myPlans() { return plansData.records; }   // newest first, as the server sends them

    function loadPlans() {
        return api(PLANS_API + '?action=list').then(function (result) {
            if (result.success && result.data) plansData = result.data;
            renderPlans();
        });
    }

    // "Rs. 5,000 / month · started 29 Nov 2026 · ends 29 Dec 2026"
    function planMeta(record) {
        var parts = [record.amount];
        if (record.startDate) parts.push((record.startDate > todayStr() ? 'starts ' : 'started ') + prettyDate(record.startDate));
        if (plansData.membership.expires_on) parts.push('ends ' + prettyDate(plansData.membership.expires_on));
        return parts.join(' \u00b7 ');
    }

    function dayOf(iso) {
        return new Date(iso).toLocaleDateString(undefined, { day: 'numeric', month: 'short', year: 'numeric' });
    }

    function renderPlans() {
        var mine = myPlans();
        var active = mine.filter(isActive);
        var cancelled = mine.filter(function (r) { return !isActive(r); })
            .sort(function (a, b) { return a.cancelledAt < b.cancelledAt ? 1 : -1; })[0];

        now.textContent = '';
        now.className = 'plan-now';
        // the admin page reads the membership, so the card follows it: no plan there means no plan here
        var membership = plansData.membership;
        target = membership.plan
            ? (active[0] || { plan: membership.plan, amount: membership.amount, startDate: null, ref: null })
            : null;

        if (target) {
            var cancel = el('button', 'btn btn-cancel', 'Cancel plan');
            cancel.type = 'button';
            cancel.addEventListener('click', openCancel);
            now.append(
                el('p', 'plan-label', 'Current plan'),
                el('h2', 'plan-name', target.plan),
                el('p', 'plan-meta', planMeta(target)),
                cancel
            );
        } else {
            now.classList.add('empty');
            var link = el('a', 'btn', 'See plans');
            link.href = 'index.html#plans';
            now.append(
                el('p', 'plan-label', 'Current plan'),
                el('h2', 'plan-name', cancelled ? 'No active plan' : 'No plan yet'),
                el('p', 'plan-meta', cancelled ? 'Your ' + cancelled.plan + ' plan was cancelled on ' + dayOf(cancelled.cancelledAt) + '.' : 'Pick a plan and it will show up here.'),
                link
            );
        }

        history.textContent = '';
        mine.forEach(function (r) {
            var li = el('li', isActive(r) ? '' : 'is-cancelled');
            var when = el('span', 'when');
            when.append(prettyDate(r.startDate), el('span', 'chip ' + (isActive(r) ? 'on' : 'off'), isActive(r) ? 'Active' : 'Cancelled'));
            li.append(el('span', 'ref', r.ref + ' \u00b7 ' + r.plan), when);
            history.append(li);
        });
        history.hidden = !mine.length;
        $('history-empty').hidden = mine.length > 0;
    }

    // resolves to true once the server has cancelled the plan and the card has been redrawn
    function cancelPlan() {
        return api(PLANS_API + '?action=cancel', {}).then(function (result) {
            if (!result.success) return false;
            return loadPlans().then(function () { return true; });
        });
    }

    function openCancel() {
        if (!target) return;
        var question = 'Cancel your ' + target.plan + ' plan?';
        var detail = target.plan + ' \u00b7 ' + target.amount + '. Your membership will end now and be marked as cancelled in your records. You can join again whenever you like.';
        if (typeof cancelModal.showModal !== 'function') {   // very old browsers: plain confirm box
            if (window.confirm(question + '\n\n' + detail)) {
                cancelPlan().then(function (ok) { if (ok) now.focus(); });
            }
            return;
        }
        $('cancel-title').textContent = question;
        $('cancel-copy').textContent = detail;
        $('cancel-msg').textContent = '';
        cancelModal.showModal();
    }

    $('cancel-confirm').addEventListener('click', function () {
        var confirmButton = $('cancel-confirm');
        confirmButton.disabled = true;   // one click, one request
        cancelPlan().then(function (ok) {
            confirmButton.disabled = false;
            if (!ok) {
                $('cancel-msg').textContent = 'We couldn\u2019t cancel your plan. Please try again.';
                return;
            }
            cancelModal.close();
            now.focus();   // the button that opened the dialog is gone, so keep focus on the card
        });
    });

    cancelModal.querySelectorAll('[data-close]').forEach(function (b) { b.addEventListener('click', function () { cancelModal.close(); }); });
    cancelModal.addEventListener('click', function (event) { if (event.target === cancelModal) cancelModal.close(); });

    loadPlans();

    /* ---------- photo upload ---------- */

    var input = $('photo-input');
    var message = $('photo-msg');

    function say(text, isError) {
        message.textContent = text;
        message.className = 'p-msg' + (isError ? ' error' : '');
    }

    function toSquare(file) {
        return new Promise(function (resolve, reject) {
            var url = URL.createObjectURL(file);
            var img = new Image();
            img.onload = function () {
                URL.revokeObjectURL(url);
                var side = Math.min(img.width, img.height);
                var canvas = document.createElement('canvas');
                canvas.width = canvas.height = 256;
                canvas.getContext('2d').drawImage(img, (img.width - side) / 2, (img.height - side) / 2, side, side, 0, 0, 256, 256);
                resolve(canvas.toDataURL('image/jpeg', 0.85));
            };
            img.onerror = function () { URL.revokeObjectURL(url); reject(new Error('unreadable')); };
            img.src = url;
        });
    }

    $('change-photo').addEventListener('click', function () { input.click(); });

    input.addEventListener('change', function () {
        var file = input.files && input.files[0];
        input.value = '';   // lets the same file be chosen again later
        if (!file) return;
        if (TYPES.indexOf(file.type) === -1) return say('Choose a JPG, PNG or WebP image.', true);
        if (file.size > MAX_BYTES) return say('That image is too big. Choose one under 8 MB.', true);

        say('Saving photo\u2026');
        toSquare(file).then(function (dataUrl) {
            return api(PROFILE_API + '?action=set_avatar', { image: dataUrl }).then(function (result) {
                if (!result.success) return say(result.message, true);
                me.avatar = dataUrl;
                paintPhoto();
                say('Photo updated.');
            });
        }, function () {
            say('We couldn\u2019t read that image. Try a different one.', true);
        });
    });

    $('remove-photo').addEventListener('click', function () {
        api(PROFILE_API + '?action=remove_avatar', {}).then(function (result) {
            if (!result.success) return say(result.message, true);
            me.avatar = null;
            paintPhoto();
            say('Photo removed.');
        });
    });

    /* ---------- log out ---------- */

    $('logout').addEventListener('click', function () {
        api(AUTH_API + '?action=logout', {}).then(function () {
            try { sessionStorage.removeItem(SESSION); localStorage.removeItem(SESSION); } catch (e) { /* ignore */ }
            if (A && A.logOut) A.logOut();     // clears whatever account.js keeps in the browser
            location.href = 'index.html';
        });
    });

    }   // end of start()
})();