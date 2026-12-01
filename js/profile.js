/* profile.html: member details, current plan, photo upload.
   Details, the plan and the profile photo come from the database through api-profile.php.
   The plan is the same one the admin dashboard shows (users.plan and users.expires_on).
   Photos are cropped to a square, shrunk to 256px and sent to the server. */
   (function () {
    'use strict';

    var A = window.IFAccount;
    var PROFILE_API = 'API/api-profile.php';   // adjust if your folder differs
    var AUTH_API = 'API/api-auth.php';
    var SESSION = 'if_auth_session';
    var me = null;                              // filled in from the server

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

    /* ---------- current plan and cancelling ---------- */

    var now = $('plan-now');
    var cancelModal = $('cancel-modal');

    function capitalise(text) { return text ? text.charAt(0).toUpperCase() + text.slice(1) : ''; }

    function renderPlan() {
        now.textContent = '';
        now.className = 'plan-now';

        if (me.plan && me.plan_status === 'active') {
            var cancel = el('button', 'btn btn-cancel', 'Cancel plan');
            cancel.type = 'button';
            cancel.addEventListener('click', openCancel);
            now.append(
                el('p', 'plan-label', 'Current plan'),
                el('h2', 'plan-name', capitalise(me.plan)),
                el('p', 'plan-meta', 'Active until ' + prettyDate(me.expires_on)),
                cancel
            );
            return;
        }

        now.classList.add('empty');
        var link = el('a', 'btn', me.plan ? 'Renew plan' : 'See plans');
        link.href = 'index.html#plans';
        now.append(
            el('p', 'plan-label', 'Current plan'),
            el('h2', 'plan-name', me.plan ? capitalise(me.plan) : 'No plan yet'),
            el('p', 'plan-meta', me.plan ? 'Expired on ' + prettyDate(me.expires_on) + '.' : 'Pick a plan and it will show up here.'),
            link
        );
    }

    // Removes the plan on the server, so the admin side shows "No plan" too
    function cancelPlan() {
        return api(PROFILE_API + '?action=cancel_plan', {}).then(function (result) {
            if (result.success) {
                me.plan = null;
                me.expires_on = null;
                me.plan_status = 'none';
            }
            return result;
        });
    }

    function openCancel() {
        if (!me.plan) return;
        var question = 'Cancel your ' + me.plan + ' plan?';
        var detail = 'Your ' + me.plan + ' plan runs until ' + prettyDate(me.expires_on) +
            '. If you cancel, it is removed from your profile and from the gym\u2019s records now, and the days you have left are lost. You can join again whenever you like.';
        if (typeof cancelModal.showModal !== 'function') {   // very old browsers: plain confirm box
            if (window.confirm(question + '\n\n' + detail)) {
                cancelPlan().then(function (result) { if (result.success) { renderPlan(); now.focus(); } });
            }
            return;
        }
        $('cancel-title').textContent = question;
        $('cancel-copy').textContent = detail;
        $('cancel-msg').textContent = '';
        cancelModal.showModal();
    }

    $('cancel-confirm').addEventListener('click', function () {
        var button = $('cancel-confirm');
        button.disabled = true;
        $('cancel-msg').textContent = '';

        cancelPlan().then(function (result) {
            button.disabled = false;
            if (!result.success) {
                $('cancel-msg').textContent = result.message || 'We couldn\u2019t cancel your plan. Please try again.';
                return;
            }
            cancelModal.close();
            renderPlan();
            now.focus();   // the button that opened the dialog is gone, so keep focus on the card
        });
    });

    cancelModal.querySelectorAll('[data-close]').forEach(function (b) { b.addEventListener('click', function () { cancelModal.close(); }); });
    cancelModal.addEventListener('click', function (event) { if (event.target === cancelModal) cancelModal.close(); });

    renderPlan();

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