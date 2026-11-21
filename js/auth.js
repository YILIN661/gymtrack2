(() => {
    'use strict';

    const MEMBERS = 'if_auth_members';
    const SESSION = 'if_auth_session';
    const HOME = 'index.html';
    const $ = (sel) => document.querySelector(sel);
    const own = (obj, key) => Object.prototype.hasOwnProperty.call(obj, key);

    /* ---------- storage and hashing ---------- */

    const readMembers = () => {
        try { return JSON.parse(localStorage.getItem(MEMBERS)) || {}; } catch { return {}; }
    };
    const writeMembers = (members) => localStorage.setItem(MEMBERS, JSON.stringify(members));

    const enc = new TextEncoder();
    const hex = (buf) => [...new Uint8Array(buf)].map((b) => b.toString(16).padStart(2, '0')).join('');
    const randomHex = (bytes) => hex(crypto.getRandomValues(new Uint8Array(bytes)));

    async function hash(password, salt) {
        const key = await crypto.subtle.importKey('raw', enc.encode(password), 'PBKDF2', false, ['deriveBits']);
        const bits = await crypto.subtle.deriveBits(
            { name: 'PBKDF2', salt: enc.encode(salt), iterations: 100000, hash: 'SHA-256' }, key, 256);
        return hex(bits);
    }

    const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    function newGymId(members) {
        let id;
        do {
            id = 'IF-' + [...crypto.getRandomValues(new Uint8Array(5))].map((n) => ALPHABET[n % ALPHABET.length]).join('');
        } while (own(members, id));
        return id;
    }

    /* ---------- validation ---------- */

    const passwordError = (v) => {
        if (v.length < 8) return 'Use at least 8 characters.';
        if (!/[a-z]/.test(v)) return 'Add a lowercase letter.';
        if (!/[A-Z]/.test(v)) return 'Add an uppercase letter.';
        if (!/\d/.test(v)) return 'Add a number.';
        return '';
    };

    const emailTaken = (v) => Object.values(readMembers()).some((m) => m.email.toLowerCase() === v.trim().toLowerCase());

    const rules = {
        'login-id': (v) => (v.trim() ? '' : 'Enter your gym ID.'),
        'login-pw': (v) => (v ? '' : 'Enter your password.'),
        'reg-name': (v) => (v.trim().length >= 2 ? '' : 'Enter your full name.'),
        'reg-email': (v) => {
            if (!/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(v.trim())) return 'Enter a valid email address.';
            return emailTaken(v) ? 'An account with this email already exists.' : '';
        },
        'reg-branch': (v) => (v ? '' : 'Choose your home branch.'),
        'reg-pw': passwordError,
        'reg-confirm': (v) => (!v ? 'Confirm your password.' : v === $('#reg-pw').value ? '' : 'Passwords do not match.')
    };

    function check(input) {
        const message = rules[input.id](input.value);
        input.setAttribute('aria-invalid', message ? 'true' : 'false');
        input.closest('.field').querySelector('.error').textContent = message;
        return !message;
    }

    function checkForm(form) {
        const inputs = [...form.querySelectorAll('input, select')].filter((el) => rules[el.id]);
        const failed = inputs.filter((el) => { el.dataset.touched = '1'; return !check(el); });
        if (failed.length) failed[0].focus();
        return !failed.length;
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
    const secure = () => Boolean(window.crypto && crypto.subtle);
    const SECURE_MSG = 'This page needs a secure connection (https or localhost) to protect your password.';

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
        if (!secure()) return setMessage(message, 'error', SECURE_MSG);

        setBusy(button, true);
        const id = $('#login-id').value.trim();    // trimmed, never case-folded
        const password = $('#login-pw').value;     // used exactly as typed
        const members = readMembers();
        const member = own(members, id) ? members[id] : null;
        const attempt = await hash(password, member ? member.salt : 'no-such-member');

        if (!member || attempt !== member.hash) {
            setBusy(button, false);
            setMessage(message, 'error', 'Gym ID or password is incorrect. Both are case-sensitive.');
            $('#login-pw').select();
            return;
        }

        const store = $('#remember').checked ? localStorage : sessionStorage;
        store.setItem(SESSION, JSON.stringify({ id, name: member.name, at: Date.now() }));
        setMessage(message, 'success', `Welcome back, ${member.name.split(' ')[0]}. Taking you home…`);
        setTimeout(() => location.replace(HOME), 700);
    });

    /* ---------- register ---------- */

    $('#register-form').addEventListener('submit', async (e) => {
        e.preventDefault();
        const message = $('#reg-msg');
        const form = e.currentTarget;
        const button = form.querySelector('.submit');
        setMessage(message, '', '');
        if (!checkForm(form)) return;
        if (!secure()) return setMessage(message, 'error', SECURE_MSG);

        const members = readMembers();
        const email = $('#reg-email').value.trim();
        setBusy(button, true);
        const id = newGymId(members);
        const salt = randomHex(16);
        members[id] = {
            name: $('#reg-name').value.trim(),
            email,
            branch: $('#reg-branch').value,
            salt,
            hash: await hash($('#reg-pw').value, salt),
            created: Date.now()
        };
        writeMembers(members);

        form.reset();
        form.querySelectorAll('[data-touched]').forEach((el) => delete el.dataset.touched);
        updateMeter('');
        setBusy(button, false);
        $('#done-id').textContent = id;
        $('#done-name').textContent = members[id].name;
        $('#done-branch').textContent = members[id].branch;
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

    /* ---------- start ---------- */

    show(location.hash === '#register' ? 'register' : 'login', false);
})();