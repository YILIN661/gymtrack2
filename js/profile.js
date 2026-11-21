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

    /* ---------- plan and history ---------- */

    var mine = readJSON(PLANS, []).filter(function (r) { return r.gymId === me.id; })
        .sort(function (a, b) { return a.recordedAt < b.recordedAt ? 1 : -1; });

    var now = $('plan-now');
    if (mine.length) {
        var latest = mine[0];
        now.append(
            el('p', 'plan-label', 'Current plan'),
            el('h2', 'plan-name', latest.plan),
            el('p', 'plan-meta', latest.amount + ' \u00b7 ' + (latest.startDate > todayStr() ? 'starts ' : 'started ') + prettyDate(latest.startDate))
        );
    } else {
        now.classList.add('empty');
        var link = el('a', 'btn', 'See plans');
        link.href = 'index.html#plans';
        now.append(el('p', 'plan-label', 'Current plan'), el('h2', 'plan-name', 'No plan yet'), el('p', 'plan-meta', 'Pick a plan and it will show up here.'), link);
    }

    var history = $('history');
    if (mine.length) {
        mine.forEach(function (r) {
            var li = el('li');
            li.append(el('span', 'ref', r.ref + ' \u00b7 ' + r.plan), el('span', 'when', prettyDate(r.startDate)));
            history.append(li);
        });
    } else {
        history.replaceWith(el('p', 'history-empty', 'Plans you join will be listed here.'));
    }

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