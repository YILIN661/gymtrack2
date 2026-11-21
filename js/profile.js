/* profile.html: member details, current plan, plan history, photo upload.
   Photos are cropped to a square, shrunk to 256px and saved with the account
   in this browser (localStorage), like the rest of the demo data. */
(function () {
    'use strict';

    var A = window.IFAccount;
    var me = A && A.current();
    if (!me) { location.replace('login.html'); return; }

    var PLANS = 'if_auth_plans';
    var TYPES = ['image/jpeg', 'image/png', 'image/webp'];
    var MAX_BYTES = 8 * 1024 * 1024;
    var $ = function (id) { return document.getElementById(id); };

    function readJSON(key, fallback) {
        try { return JSON.parse(localStorage.getItem(key)) || fallback; } catch (e) { return fallback; }
    }

    function saveMember(patch) {
        var members = readJSON(A.MEMBERS, {});
        members[me.id] = Object.assign({}, members[me.id], patch);
        if (patch.avatar === null) delete members[me.id].avatar;
        try { localStorage.setItem(A.MEMBERS, JSON.stringify(members)); } catch (e) { return false; }
        me.member = members[me.id];
        return true;
    }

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

    /* ---------- details ---------- */

    $('p-name').textContent = me.member.name || '';
    $('p-id').textContent = me.id;
    $('p-branch').textContent = (me.member.branch ? me.member.branch + ' branch' : '');
    $('p-email').textContent = me.member.email || '';

    function paintPhoto() {
        A.paintAvatar($('profile-avatar'), me.member);
        $('remove-photo').hidden = !me.member.avatar;
        A.refresh();
    }
    paintPhoto();

    /* ---------- plan, history and cancelling ---------- */

    var now = $('plan-now');
    var history = $('history');
    var cancelModal = $('cancel-modal');
    var target = null;   // the plan shown on the "Current plan" card

    function isActive(record) { return record.status !== 'cancelled'; }

    function myPlans() {
        return readJSON(PLANS, []).filter(function (r) { return r.gymId === me.id; })
            .sort(function (a, b) { return a.recordedAt < b.recordedAt ? 1 : -1; });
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
        target = active[0] || null;

        if (target) {
            var cancel = el('button', 'btn btn-cancel', 'Cancel plan');
            cancel.type = 'button';
            cancel.addEventListener('click', openCancel);
            now.append(
                el('p', 'plan-label', 'Current plan'),
                el('h2', 'plan-name', target.plan),
                el('p', 'plan-meta', target.amount + ' \u00b7 ' + (target.startDate > todayStr() ? 'starts ' : 'started ') + prettyDate(target.startDate)),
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

    function cancelPlan() {
        var records = readJSON(PLANS, []);
        var record = records.filter(function (r) { return target && r.ref === target.ref; })[0];
        if (!record) return false;
        record.status = 'cancelled';
        record.cancelledAt = new Date().toISOString();
        try { localStorage.setItem(PLANS, JSON.stringify(records)); } catch (e) { return false; }
        return true;
    }

    function openCancel() {
        if (!target) return;
        var question = 'Cancel your ' + target.plan + ' plan?';
        var detail = target.plan + ' \u00b7 ' + target.amount + '. It will be marked as cancelled in your records. You can join again whenever you like.';
        if (typeof cancelModal.showModal !== 'function') {   // very old browsers: plain confirm box
            if (window.confirm(question + '\n\n' + detail) && cancelPlan()) { renderPlans(); now.focus(); }
            return;
        }
        $('cancel-title').textContent = question;
        $('cancel-copy').textContent = detail;
        $('cancel-msg').textContent = '';
        cancelModal.showModal();
    }

    $('cancel-confirm').addEventListener('click', function () {
        if (!cancelPlan()) {
            $('cancel-msg').textContent = 'We couldn\u2019t save this on your device. Please try again.';
            return;
        }
        cancelModal.close();
        renderPlans();
        now.focus();   // the button that opened the dialog is gone, so keep focus on the card
    });

    cancelModal.querySelectorAll('[data-close]').forEach(function (b) { b.addEventListener('click', function () { cancelModal.close(); }); });
    cancelModal.addEventListener('click', function (event) { if (event.target === cancelModal) cancelModal.close(); });

    renderPlans();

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
            if (!saveMember({ avatar: dataUrl })) return say('Couldn\u2019t save the photo on this device. Try a smaller image.', true);
            paintPhoto();
            say('Photo updated.');
        }, function () {
            say('We couldn\u2019t read that image. Try a different one.', true);
        });
    });

    $('remove-photo').addEventListener('click', function () {
        if (!saveMember({ avatar: null })) return say('Couldn\u2019t remove the photo. Try again.', true);
        paintPhoto();
        say('Photo removed.');
    });

    $('logout').addEventListener('click', function () {
        A.logOut();
        location.href = 'index.html';
    });
})();