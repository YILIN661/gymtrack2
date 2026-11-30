/* "Join monthly / Join yearly" modal.
   Logged out (or no account): plan summary with "Create account" and
           "I already have an account" (both go to the login / register page).
   Logged in: the form to avail the plan (gym ID, payment method, start date),
           saved on the server, then a confirmation with a reference number.
   Who is logged in comes from the PHP session (api-profile.php) every time the modal opens.
   Joining is saved by api-plans.php: it records the plan and sets the member's plan and
   end date, which the admin page shows. */
(function () {
    'use strict';

    var modal = document.getElementById('plan-modal');
    if (!modal || typeof modal.showModal !== 'function') return;   // links fall back to the register page

    var PROFILE_API = 'API/api-profile.php';   // adjust if your folder differs
    var PLANS_API = 'API/api-plans.php';

    var $ = function (selector) { return modal.querySelector(selector); };
    var title = $('#plan-modal-title');
    var price = $('#plan-modal-price');
    var views = { choose: $('#plan-view-choose'), form: $('#plan-view-form'), done: $('#plan-view-done') };
    var message = $('#av-msg');
    var fields = { id: $('#av-id'), method: $('#av-method'), amount: $('#av-amount'), date: $('#av-date') };
    var plan = null;

    /* ---------- helpers ---------- */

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

    function callApi(url, body) {
        var options = body ? { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) } : {};
        return fetch(url, options)
            .then(function (res) { return res.json(); })
            .catch(function () { return { success: false, message: 'Could not reach the server. Please try again.' }; });
    }

    // the signed-in gym ID from the server session, or '' when logged out
    function signedInId() {
        return callApi(PROFILE_API + '?action=get').then(function (result) {
            return result.success && result.data ? (result.data.gym_id || '') : '';
        });
    }

    // "Rs. 5,000 / month" style text already comes from the server; this only formats a date for the summary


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

        signedInId().then(function (id) {
            if (modal.open) return;   // a second click while the first was still loading

            fields.id.value = id;
            fields.id.readOnly = Boolean(id);
            $('#av-as').textContent = id;

            show(id ? 'form' : 'choose');   // logged in: straight to the requirements
            modal.showModal();
            (id ? fields.method : $('.modal-actions .btn')).focus();   // focus only works once the dialog is open
        });
    }

    /* ---------- validation ---------- */

    var rules = {
        'av-id': function (v) { return v.trim() ? '' : 'Log in to join a plan.'; },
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

        var submit = views.form.querySelector('button[type="submit"]');
        if (submit) submit.disabled = true;   // one click, one record

        callApi(PLANS_API + '?action=join', {
            plan: plan.name.toLowerCase(),
            method: fields.method.value,
            start_date: fields.date.value
        }).then(function (result) {
            if (submit) submit.disabled = false;

            if (!result.success) {
                var errors = (result.data && result.data.errors) || {};
                message.textContent = errors.start_date || errors.method || errors.plan || result.message || 'Something went wrong. Please try again.';
                return;
            }

            var record = result.data;
            $('#plan-ref').textContent = record.ref;
            var summary = $('#plan-summary');
            summary.replaceChildren();
            [['Gym ID', fields.id.value.trim()], ['Plan', record.plan], ['Amount', record.amount], ['Payment', record.method], ['Starts', prettyDate(record.startDate)], ['Ends', prettyDate(record.expiresOn)]].forEach(function (row) {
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
    });
})();