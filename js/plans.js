/* "Join monthly / Join yearly" modal.
   Logged out (or no account): plan summary with "Create account" and
           "I already have an account" (both go to the login / register page).
   Logged in: the form to avail the plan (gym ID, payment method, start date),
           saved as a record, then a confirmation with a reference number.
   Login state is read from the session the login page writes
   (key 'if_auth_session' in localStorage or sessionStorage) every time the modal opens.
   Accounts and records live in this browser only (localStorage), like the
   login page. A real site would send the record to a server. */
(function () {
    'use strict';

    var modal = document.getElementById('plan-modal');
    if (!modal || typeof modal.showModal !== 'function') return;   // links fall back to the register page

    var MEMBERS = 'if_auth_members';
    var SESSION = 'if_auth_session';
    var PLANS = 'if_auth_plans';
    var ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    var $ = function (selector) { return modal.querySelector(selector); };
    var title = $('#plan-modal-title');
    var price = $('#plan-modal-price');
    var views = { choose: $('#plan-view-choose'), form: $('#plan-view-form'), done: $('#plan-view-done') };
    var message = $('#av-msg');
    var fields = { id: $('#av-id'), method: $('#av-method'), amount: $('#av-amount'), date: $('#av-date') };
    var plan = null;

    /* ---------- helpers ---------- */

    function readJSON(key, fallback) {
        try { return JSON.parse(localStorage.getItem(key)) || fallback; } catch (e) { return fallback; }
    }

    function pad(n) { return n < 10 ? '0' + n : String(n); }
    function ymd(date) { return date.getFullYear() + '-' + pad(date.getMonth() + 1) + '-' + pad(date.getDate()); }
    function todayStr() { return ymd(new Date()); }
    function inOneYear() { var d = new Date(); d.setFullYear(d.getFullYear() + 1); return ymd(d); }

    function validDate(s) {
        if (!/^\d{4}-\d{2}-\d{2}$/.test(s)) return false;
        var p = s.split('-').map(Number);
        var d = new Date(p[0], p[1] - 1, p[2]);
        return d.getFullYear() === p[0] && d.getMonth() === p[1] - 1 && d.getDate() === p[2];
    }

    function prettyDate(s) {
        var p = s.split('-').map(Number);
        return new Date(p[0], p[1] - 1, p[2]).toLocaleDateString(undefined, { day: 'numeric', month: 'short', year: 'numeric' });
    }

    function newRef() {
        var bytes = crypto.getRandomValues(new Uint8Array(6));
        return 'PL-' + Array.prototype.map.call(bytes, function (b) { return ALPHABET[b % ALPHABET.length]; }).join('');
    }

    // case-sensitive: the ID must match exactly
    function memberExists(id) {
        return Object.prototype.hasOwnProperty.call(readJSON(MEMBERS, {}), id);
    }

    // the signed-in gym ID, or '' when logged out (a session for an account that no longer exists counts as logged out)
    function signedInId() {
        try {
            var raw = localStorage.getItem(SESSION) || sessionStorage.getItem(SESSION);
            var id = raw ? (JSON.parse(raw).id || '') : '';
            return id && memberExists(id) ? id : '';
        } catch (e) { return ''; }
    }


    /* ---------- views ---------- */

    function show(view) {
        Object.keys(views).forEach(function (name) { views[name].hidden = name !== view; });
        title.textContent = view === 'done' ? 'You are all set' : 'Join ' + plan.name;
        price.hidden = view === 'done';
        var focusTarget = view === 'choose' ? $('.modal-actions .btn') : view === 'form' ? fields.method : $('#plan-view-done .btn');
        focusTarget.focus();
    }

    function open(card) {
        plan = {
            name: card.querySelector('h3').textContent.trim(),
            amount: card.querySelector('.plan-price').textContent.replace(/\s+/g, ' ').trim()
        };

        price.replaceChildren.apply(price, Array.prototype.map.call(
            card.querySelector('.plan-price').childNodes,
            function (node) { return node.cloneNode(true); }
        ));

        $('#plan-modal-list').replaceChildren.apply($('#plan-modal-list'), Array.prototype.map.call(
            card.querySelectorAll('li'),
            function (item) { var li = document.createElement('li'); li.textContent = item.textContent.trim(); return li; }
        ));

        views.form.reset();
        Object.keys(fields).forEach(function (key) { fields[key].removeAttribute('aria-invalid'); });
        views.form.querySelectorAll('.field-error').forEach(function (p) { p.textContent = ''; });
        message.textContent = '';
        fields.amount.value = plan.amount;
        fields.date.min = todayStr();
        fields.date.max = inOneYear();
        fields.date.value = todayStr();

        var id = signedInId();
        fields.id.value = id;
        fields.id.readOnly = Boolean(id);
        $('#av-as').textContent = id;

        show(id ? 'form' : 'choose');   // logged in: straight to the requirements
        modal.showModal();
        (id ? fields.method : $('.modal-actions .btn')).focus();   // focus only works once the dialog is open
    }

    /* ---------- validation ---------- */

    var rules = {
        'av-id': function (v) {
            if (!v.trim()) return 'Enter your gym ID.';
            return memberExists(v.trim()) ? '' : 'We can\u2019t find that gym ID. Gym IDs are case-sensitive.';
        },
        'av-method': function (v) { return v ? '' : 'Choose how you are paying.'; },
        'av-date': function (v) {
            if (!validDate(v)) return 'Choose the date you want to start.';
            if (v < todayStr()) return 'The date can\u2019t be in the past.';
            return v > inOneYear() ? 'Choose a date within the next year.' : '';
        }
    };

    function check(input) {
        var error = rules[input.id](input.value);
        input.setAttribute('aria-invalid', error ? 'true' : 'false');
        input.closest('.field').querySelector('.field-error').textContent = error;
        return !error;
    }

    [fields.id, fields.method, fields.date].forEach(function (input) {
        input.addEventListener('blur', function () { input.dataset.touched = '1'; check(input); });
        input.addEventListener('input', function () { if (input.dataset.touched) check(input); });
        input.addEventListener('change', function () { input.dataset.touched = '1'; check(input); });
    });

    /* ---------- events ---------- */

    document.querySelectorAll('[data-join]').forEach(function (button) {
        button.addEventListener('click', function (event) {
            event.preventDefault();
            open(button.closest('.plan'));
        });
    });

    modal.querySelectorAll('[data-close]').forEach(function (b) { b.addEventListener('click', function () { modal.close(); }); });

    // a click on the dimmed area behind the box lands on the dialog itself
    modal.addEventListener('click', function (event) { if (event.target === modal) modal.close(); });

    views.form.addEventListener('submit', function (event) {
        event.preventDefault();
        message.textContent = '';

        var inputs = [fields.id, fields.method, fields.date];
        var failed = inputs.filter(function (input) { input.dataset.touched = '1'; return !check(input); });
        if (failed.length) { failed[0].focus(); return; }

        var record = {
            ref: newRef(),
            gymId: fields.id.value.trim(),
            plan: plan.name,
            amount: plan.amount,
            method: fields.method.value,
            startDate: fields.date.value,
            recordedAt: new Date().toISOString()
        };

        try {
            var records = readJSON(PLANS, []);
            records.push(record);
            localStorage.setItem(PLANS, JSON.stringify(records));
        } catch (e) {
            message.textContent = 'We couldn\u2019t save this on your device. Please try again.';
            return;
        }

        $('#plan-ref').textContent = record.ref;
        var summary = $('#plan-summary');
        summary.replaceChildren();
        [['Gym ID', record.gymId], ['Plan', record.plan], ['Amount', record.amount], ['Payment', record.method], ['Starts', prettyDate(record.startDate)]].forEach(function (row) {
            var wrap = document.createElement('div');
            var dt = document.createElement('dt');
            var dd = document.createElement('dd');
            dt.textContent = row[0];
            dd.textContent = row[1];
            wrap.append(dt, dd);
            summary.append(wrap);
        });

        show('done');
    });
})();