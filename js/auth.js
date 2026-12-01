(() => {
    'use strict';

    const API = 'API/api-auth.php';
    const DEFAULT_HOME = 'profile.html';  // used only if the server sends no redirect
    const $ = (sel) => document.querySelector(sel);

    /* ---------- backend ---------- */

    async function api(action, body) {
        try {
            const res = await fetch(`${API}?action=${action}`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                credentials: 'same-origin',
                body: JSON.stringify(body)
            });
            const json = await res.json();
            if (json && typeof json.success === 'boolean') return json;
        } catch { /* network error or non-JSON reply */ }
        return { success: false, message: 'Could not reach the server. Please try again.', data: null };
    }

    /* ---------- validation (instant feedback; the server checks again) ---------- */

    const passwordError = (v) => {
        if (v.length < 8) return 'Use at least 8 characters.';
        if (!/[a-z]/.test(v)) return 'Add a lowercase letter.';
        if (!/[A-Z]/.test(v)) return 'Add an uppercase letter.';
        if (!/\d/.test(v)) return 'Add a number.';
        return '';
    };

    const rules = {
        'login-id': (v) => (v.trim() ? '' : 'Enter your gym ID.'),
        'login-pw': (v) => (v ? '' : 'Enter your password.'),
        'reg-name': (v) => (v.trim().length >= 2 ? '' : 'Enter your full name.'),
        'reg-email': (v) => (/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(v.trim()) ? '' : 'Enter a valid email address.'),
        'reg-branch': (v) => (v ? '' : 'Choose your home branch.'),
        'reg-pw': passwordError,
        'reg-confirm': (v) => (!v ? 'Confirm your password.' : v === $('#reg-pw').value ? '' : 'Passwords do not match.')
    };

    function setError(input, message) {
        input.setAttribute('aria-invalid', message ? 'true' : 'false');
        input.closest('.field').querySelector('.error').textContent = message;
    }

    function check(input) {
        const message = rules[input.id](input.value);
        setError(input, message);
        return !message;
    }

    function checkForm(form) {
        const inputs = [...form.querySelectorAll('input, select')].filter((el) => rules[el.id]);
        const failed = inputs.filter((el) => { el.dataset.touched = '1'; return !check(el); });
        if (failed.length) failed[0].focus();
        return !failed.length;
    }

    // Server field names -> form inputs
    const FIELD_IDS = { name: 'reg-name', email: 'reg-email', branch: 'reg-branch', password: 'reg-pw', confirm: 'reg-confirm' };

    function showFieldErrors(errors) {
        let first = null;
        Object.entries(errors).forEach(([field, message]) => {
            const input = $('#' + FIELD_IDS[field]);
            if (!input) return;
            input.dataset.touched = '1';
            setError(input, message);
            first = first || input;
        });
        if (first) first.focus();
    }

    document.querySelectorAll('input, select').forEach((el) => {
        if (!rules[el.id]) return;
        el.addEventListener('blur', () => { el.dataset.touched = '1'; check(el); });
        el.addEventListener('input', () => {
            if (el.dataset.touched) check(el);
            if (el.id === 'reg-pw') {
                updateMeter(el.value);
                const confirm = $('#reg-confirm');
                if (confirm.dataset.touched) check(confirm);
            }
        });
    });

    function updateMeter(value) {
        const score = value ? Math.max(1, [value.length >= 8, /[a-z]/.test(value) && /[A-Z]/.test(value), /\d/.test(value), /[^A-Za-z0-9]/.test(value) || value.length >= 12].filter(Boolean).length) : 0;
        $('#meter').dataset.level = score;
        $('#meter-label').textContent = ['', 'Weak.', 'Okay.', 'Good.', 'Strong.'][score];
    }

    /* ---------- small UI helpers ---------- */

    const setMessage = (el, type, text) => { el.className = text ? `msg ${type}` : 'msg'; el.textContent = text; };
    const setBusy = (btn, busy) => { btn.disabled = busy; btn.textContent = busy ? btn.dataset.busy : btn.dataset.label; };

    document.querySelectorAll('.toggle').forEach((btn) => {
        btn.addEventListener('click', () => {
            const input = btn.parentElement.querySelector('input');
            const show = input.type === 'password';
            input.type = show ? 'text' : 'password';
            btn.textContent = show ? 'Hide' : 'Show';
            btn.setAttribute('aria-pressed', String(show));
            btn.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
        });
    });

    /* ---------- tabs ---------- */

    const copy = {
        login: ['Welcome back', 'Log in with your gym ID to track your lifts and personal records.'],
        register: ['Join the club', 'Create an account and get your personal gym ID.'],
        done: ['You are in', 'Your account is ready. Keep your gym ID safe.']
    };

    function show(view, focus = true) {
        ['login', 'register', 'done'].forEach((name) => { $('#panel-' + name).hidden = name !== view; });
        $('#tabs').hidden = view === 'done';
        ['login', 'register'].forEach((name) => {
            const tab = $('#tab-' + name);
            tab.setAttribute('aria-selected', String(name === view));
            tab.tabIndex = name === view ? 0 : -1;
        });
        $('#intro-title').textContent = copy[view][0];
        $('#intro-copy').textContent = copy[view][1];
        document.title = (view === 'register' ? 'Register' : 'Log in') + ' | INVINCIBLE FITNESS';
        if (view !== 'done') history.replaceState(null, '', view === 'register' ? '#register' : location.pathname + location.search);
        if (focus) $(view === 'login' ? '#login-id' : view === 'register' ? '#reg-name' : '#copy-id').focus();
    }

    $('#tabs').addEventListener('click', (e) => {
        const tab = e.target.closest('[role="tab"]');
        if (tab) show(tab.id === 'tab-register' ? 'register' : 'login');
    });

    $('#tabs').addEventListener('keydown', (e) => {
        if (e.key !== 'ArrowLeft' && e.key !== 'ArrowRight') return;
        show($('#tab-login').getAttribute('aria-selected') === 'true' ? 'register' : 'login');
        e.preventDefault();
    });

    document.querySelectorAll('[data-go]').forEach((btn) => btn.addEventListener('click', () => show(btn.dataset.go)));

    /* ---------- log in ---------- */

    $('#login-form').addEventListener('submit', async (e) => {
        e.preventDefault();
        const message = $('#login-msg');
        const form = e.currentTarget;
        const button = form.querySelector('.submit');
        setMessage(message, '', '');
        if (!checkForm(form)) return;

        setBusy(button, true);
        const result = await api('login', {
            username: $('#login-id').value.trim(),   // trimmed, never case-folded
            password: $('#login-pw').value,          // used exactly as typed
            remember: $('#remember').checked
        });

        if (!result.success) {
            setBusy(button, false);
            setMessage(message, 'error', result.message);
            $('#login-pw').select();
            return;
        }

        // The server says where this account goes: admin.html for admins, index.html for members
        const target = result.data.redirect || DEFAULT_HOME;
        setMessage(message, 'success', `Welcome back, ${result.data.name.split(' ')[0]}. Taking you home…`);
        setTimeout(() => location.replace(target), 700);
    });

    /* ---------- register ---------- */

    $('#register-form').addEventListener('submit', async (e) => {
        e.preventDefault();
        const message = $('#reg-msg');
        const form = e.currentTarget;
        const button = form.querySelector('.submit');
        setMessage(message, '', '');
        if (!checkForm(form)) return;

        setBusy(button, true);
        const result = await api('register', {
            name: $('#reg-name').value.trim(),
            email: $('#reg-email').value.trim(),
            branch: $('#reg-branch').value,
            password: $('#reg-pw').value,
            confirm: $('#reg-confirm').value
        });
        setBusy(button, false);

        if (!result.success) {
            if (result.data && result.data.errors) showFieldErrors(result.data.errors);
            else setMessage(message, 'error', result.message);
            return;
        }

        form.reset();
        form.querySelectorAll('[data-touched]').forEach((el) => delete el.dataset.touched);
        updateMeter('');
        $('#done-id').textContent = result.data.id;
        $('#done-name').textContent = result.data.name;
        $('#done-branch').textContent = result.data.branch;
        show('done');
    });

    /* ---------- after registering ---------- */

    $('#copy-id').addEventListener('click', async (e) => {
        const button = e.currentTarget;
        try {
            await navigator.clipboard.writeText($('#done-id').textContent);
            button.textContent = 'Copied';
        } catch {
            button.textContent = 'Select the ID above and copy it';
        }
    });

    $('#to-login').addEventListener('click', () => {
        const id = $('#done-id').textContent;
        show('login', false);
        $('#login-id').value = id;
        $('#login-pw').focus();
        $('#copy-id').textContent = 'Copy ID';
    });

    /* ---------- branches (set by the admin) ---------- */

    async function loadBranches() {
        try {
            const res = await fetch(`${API}?action=branches`, { credentials: 'same-origin' });
            const json = await res.json();
            if (!json || !json.success) return;
            const select = $('#reg-branch');
            const placeholder = [...select.options].find((o) => o.value === '') || new Option('Choose your home branch', '');
            select.replaceChildren(placeholder, ...json.data.branches.map((b) => new Option(b, b)));
        } catch { /* keep whatever the page already lists */ }
    }

    /* ---------- start ---------- */

    // Sent back here by another page: say why
    const params = new URLSearchParams(location.search);
    if (params.has('disabled')) {
        setMessage($('#login-msg'), 'error', 'This account has been suspended. Please contact your gym.');
    } else if (params.has('expired')) {
        setMessage($('#login-msg'), 'error', 'Your session expired. Please log in again.');
    }

    loadBranches();
    show(location.hash === '#register' ? 'register' : 'login', false);
})();
