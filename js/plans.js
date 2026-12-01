/* "Join monthly / Join yearly" modal.
   Logged out: plan summary with "Create account" and "I already have an account".
   Logged in as a member: asks to Confirm or Cancel. Confirm saves the plan on the
   server (API/api-profile.php?action=join_plan), so it shows on the member's
   profile and in the admin dashboard.
   Who is logged in comes from the server session every time the modal opens. */
(function () {
    'use strict';

    var PROFILE_API = 'API/api-profile.php';

    var modal = document.getElementById('plan-modal');
    if (!modal || typeof modal.showModal !== 'function') return;   // links fall back to the register page

    var $ = function (selector) { return modal.querySelector(selector); };
    var title = $('#plan-modal-title');
    var price = $('#plan-modal-price');
    var views = { choose: $('#plan-view-choose'), confirm: $('#plan-view-confirm'), done: $('#plan-view-done') };
    var confirmButton = $('#plan-confirm');
    var cancelButton = $('#plan-cancel');
    var message = $('#plan-confirm-msg');
    var plan = null;        // { key: 'monthly' | 'yearly', name, amount }
    var checking = false;   // true while the login check is running
    var saving = false;     // true while the plan is being saved

    /* ---------- server ---------- */

    function api(action, body) {
        var options = { credentials: 'same-origin' };
        if (body) {
            options.method = 'POST';
            options.headers = { 'Content-Type': 'application/json' };
            options.body = JSON.stringify(body);
        }
        return fetch(PROFILE_API + '?action=' + action, options)
            .then(function (res) {
                return res.json().then(function (json) { json.status = res.status; return json; });
            })
            .catch(function () {
                return { success: false, status: 0, message: 'Could not reach the server. Please try again.' };
            });
    }

    /* ---------- helpers ---------- */

    function capitalise(s) { return s ? s.charAt(0).toUpperCase() + s.slice(1) : ''; }

    function prettyDate(s) {
        var p = s.split('-').map(Number);
        return new Date(p[0], p[1] - 1, p[2]).toLocaleDateString(undefined, { day: 'numeric', month: 'short', year: 'numeric' });
    }

    function fillList(list, card) {
        list.replaceChildren.apply(list, Array.prototype.map.call(
            card.querySelectorAll('li'),
            function (item) { var li = document.createElement('li'); li.textContent = item.textContent.trim(); return li; }
        ));
    }

    /* ---------- views ---------- */

    function show(view) {
        Object.keys(views).forEach(function (name) { views[name].hidden = name !== view; });
        title.textContent = view === 'done' ? 'You are all set' : 'Join ' + plan.name;
        price.hidden = view === 'done';
    }

    function focusFirst(view) {
        var target = view === 'choose' ? $('#plan-view-choose .btn')
            : view === 'confirm' ? (confirmButton.hidden ? cancelButton : confirmButton)
            : $('#plan-view-done .btn');
        target.focus();
    }

    // Logged in as a member: ask them to confirm
    function showConfirm(profile) {
        $('#plan-as').textContent = profile.gym_id;
        confirmButton.hidden = false;
        cancelButton.textContent = 'Cancel';

        var period = plan.key === 'yearly' ? 'year' : 'month';
        $('#plan-confirm-note').textContent = profile.plan_status === 'active'
            ? 'You are on the ' + capitalise(profile.plan) + ' plan until ' + prettyDate(profile.expires_on) +
              '. Confirming adds a ' + period + ' from that date.'
            : 'Confirm to join the ' + plan.name + ' plan. It shows on your profile straight away.';
        show('confirm');
    }

    // Logged in as an admin: admins have no plan
    function showAdminNotice(profile) {
        $('#plan-as').textContent = 'an admin';
        confirmButton.hidden = true;
        cancelButton.textContent = 'Close';
        $('#plan-confirm-note').textContent = 'Admin accounts cannot join a plan. Log in with a member account to join.';
        show('confirm');
    }

    function showDone(saved) {
        var summary = $('#plan-summary');
        summary.replaceChildren();
        [['Plan', capitalise(saved.plan)], ['Amount', plan.amount], ['Membership ends', prettyDate(saved.expires_on)]].forEach(function (row) {
            var wrap = document.createElement('div');
            var dt = document.createElement('dt');
            var dd = document.createElement('dd');
            dt.textContent = row[0];
            dd.textContent = row[1];
            wrap.append(dt, dd);
            summary.append(wrap);
        });
        show('done');
        focusFirst('done');
    }

    function open(button) {
        if (checking || modal.open) return;
        checking = true;

        var card = button.closest('.plan');
        plan = {
            key: button.dataset.join,
            name: card.querySelector('h3').textContent.trim(),
            amount: card.querySelector('.plan-price').textContent.replace(/\s+/g, ' ').trim()
        };

        price.replaceChildren.apply(price, Array.prototype.map.call(
            card.querySelector('.plan-price').childNodes,
            function (node) { return node.cloneNode(true); }
        ));
        fillList($('#plan-modal-list'), card);
        fillList($('#plan-confirm-list'), card);
        message.textContent = '';
        confirmButton.disabled = false;

        // Ask the server who is logged in, then pick the view
        api('get').then(function (result) {
            checking = false;
            var view = 'choose';
            if (result.success) {
                showConfirm(result.data);
                view = 'confirm';
            } else if (result.status === 403) {
                showAdminNotice();
                view = 'confirm';
            } else {
                show('choose');   // logged out, or the session ended
            }
            modal.showModal();
            focusFirst(view);     // focus only works once the dialog is open
        });
    }

    /* ---------- events ---------- */

    document.querySelectorAll('[data-join]').forEach(function (button) {
        button.addEventListener('click', function (event) {
            event.preventDefault();
            open(button);
        });
    });

    modal.querySelectorAll('[data-close]').forEach(function (b) { b.addEventListener('click', function () { modal.close(); }); });

    // a click on the dimmed area behind the box lands on the dialog itself
    modal.addEventListener('click', function (event) { if (event.target === modal) modal.close(); });

    confirmButton.addEventListener('click', function () {
        if (saving) return;
        saving = true;
        confirmButton.disabled = true;
        message.textContent = '';

        api('join_plan', { plan: plan.key }).then(function (result) {
            saving = false;
            confirmButton.disabled = false;

            if (result.success) { showDone(result.data); return; }
            if (result.status === 401) {      // the session ended while the box was open
                show('choose');
                focusFirst('choose');
                return;
            }
            message.textContent = result.message || 'We couldn\u2019t save your plan. Please try again.';
        });
    });
})();