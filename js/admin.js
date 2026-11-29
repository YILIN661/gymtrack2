(function () {
    'use strict';

    const API = 'API/api-admin.php';
    const BRANCHES = ['Galle', 'Kurunduwaththa', 'Kottawa', 'Mathara'];
    const STATUSES = [
        ['', 'All statuses'],
        ['active', 'Active'],
        ['expiring', 'Expiring in 7 days'],
        ['expired', 'Expired'],
        ['suspended', 'Suspended'],
        ['noplan', 'No plan']
    ];
    const SORTS = [
        ['newest', 'Newest first'],
        ['oldest', 'Oldest first'],
        ['name', 'Name A-Z'],
        ['expires', 'Expiring soonest'],
        ['workouts', 'Most workouts']
    ];
    const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
    const STATUS_LABEL = { active: 'Active', expiring: 'Expiring', expired: 'Expired', suspended: 'Suspended', noplan: 'No plan' };

    const $ = (id) => document.getElementById(id);
    const state = { page: 1, perPage: 10, rows: new Map(), request: 0, editingId: null, targetId: null };

    // ---------- helpers ----------

    function el(tag, text, className) {
        const node = document.createElement(tag);
        if (text !== undefined && text !== null) node.textContent = text;
        if (className) node.className = className;
        return node;
    }

    function button(label, action) {
        const b = el('button', label);
        b.type = 'button';
        b.dataset.action = action;
        return b;
    }

    function cell(content, col) {
        const td = document.createElement('td');
        td.dataset.col = col;
        if (content instanceof Node) td.append(content);
        else td.textContent = content;
        return td;
    }

    function debounce(fn, ms) {
        let timer;
        return (...args) => { clearTimeout(timer); timer = setTimeout(() => fn(...args), ms); };
    }

    function pad(n) { return n < 10 ? '0' + n : String(n); }

    function todayStr() {
        return new Date().toLocaleDateString('en-CA', { timeZone: 'Asia/Manila' });
    }

    function addPeriod(from, plan) {
        const [year, month, day] = from.split('-').map(Number);
        const d = new Date(year, month - 1 + (plan === 'yearly' ? 12 : 1), 1);
        const lastDay = new Date(d.getFullYear(), d.getMonth() + 1, 0).getDate();
        d.setDate(Math.min(day, lastDay));   // Jan 31 + 1 month = last day of February
        return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate());
    }

    function fmtDate(value) {
        if (!value) return '-';
        const p = String(value).split('-');
        if (p.length !== 3) return String(value);
        return MONTHS[Number(p[1]) - 1] + ' ' + Number(p[2]) + ', ' + p[0];
    }

    function fillSelect(select, pairs) {
        select.replaceChildren(...pairs.map(([value, label]) => new Option(label, value)));
    }

    function setNotice(text, kind) {
        const box = $('notice');
        box.textContent = text || '';
        box.className = 'notice' + (text && kind ? ' ' + kind : '');
    }

    // ---------- server ----------

    async function api(action, { method = 'GET', params = {}, body = null } = {}) {
        const url = new URL(API, window.location.href);
        url.searchParams.set('action', action);
        for (const [key, value] of Object.entries(params)) {
            if (value !== '' && value !== null && value !== undefined) url.searchParams.set(key, value);
        }

        const options = { method, headers: {}, credentials: 'same-origin' };
        if (method !== 'GET') {
            options.headers['Content-Type'] = 'application/json';
            options.body = JSON.stringify(body || {});
        }

        let response;
        try {
            response = await fetch(url, options);
        } catch (err) {
            return { success: false, message: 'Cannot reach the server. Check your connection.', data: null };
        }

        let json;
        try {
            json = await response.json();
        } catch (err) {
            return { success: false, message: 'Unexpected reply from the server.', data: null };
        }

        if (response.status === 401 && action !== 'login') showGate('Your session ended. Please log in again.');
        return json;
    }

    // ---------- gate / app ----------

    function showGate(message) {
        document.querySelectorAll('dialog[open]').forEach((d) => d.close());
        $('app').hidden = true;
        $('gate').hidden = false;
        $('login-msg').textContent = message || '';
        $('passcode').value = '';
        $('passcode').focus();
    }

    function showApp() {
        $('gate').hidden = true;
        $('app').hidden = false;
        refreshAll();
    }

    $('login-form').addEventListener('submit', async (event) => {
        event.preventDefault();
        const username = $('username').value.trim();
        const passcode = $('passcode').value;
        $('login-msg').textContent = '';
        if (!username || !passcode) { $('login-msg').textContent = 'Enter your username and password.'; return; }

        const btn = $('login-button');
        btn.disabled = true;
        const result = await api('login', { method: 'POST', body: { username, passcode } });   // field names must match the PHP
        btn.disabled = false;

        if (!result.success) {
            $('login-msg').textContent = result.message;
            $('passcode').select();
            return;
        }
        showApp();
    });

    $('logout').addEventListener('click', async () => {
        await api('logout', { method: 'POST' });
        showGate('');
    });

    // ---------- summary ----------

    async function loadSummary() {
        const result = await api('summary');
        if (!result.success) return;
        const d = result.data;

        $('stat-total').textContent = d.total;
        $('stat-active').textContent = d.active;
        $('stat-expiring').textContent = d.expiring_soon;
        $('stat-expired').textContent = d.expired;
        $('stat-new').textContent = d.new_this_month;
        $('stat-workouts').textContent = d.workouts;

        const max = Math.max(1, ...Object.values(d.branches));
        $('branch-bars').replaceChildren(...BRANCHES.map((name) => {
            const count = d.branches[name] || 0;
            const fill = el('span', '', 'bar-fill');
            fill.style.width = (count / max * 100) + '%';
            const track = el('span', '', 'bar-track');
            track.append(fill);
            const li = document.createElement('li');
            li.append(el('span', name), track, el('b', String(count)));
            return li;
        }));

        const soon = $('soon-list');
        soon.replaceChildren(...d.expiring.map((m) => {
            const li = document.createElement('li');
            const who = el('div', '', 'who');
            who.append(el('strong', m.name), el('span', m.gym_id + ' · ' + (m.branch || 'No branch')));
            const right = el('div', '', 'who');
            right.style.alignItems = 'flex-end';
            const renew = button('Renew', 'renew-soon');
            renew.dataset.id = m.id;
            right.append(el('span', 'Ends ' + fmtDate(m.expires_on)), renew);
            li.append(who, right);
            return li;
        }));
        $('soon-empty').hidden = d.expiring.length > 0;
        soon.hidden = d.expiring.length === 0;
    }

    // ---------- members table ----------

    function filtersActive() {
        return Boolean($('f-search').value.trim() || $('f-branch').value || $('f-status').value);
    }

    function effectiveStatus(m) {
        if (m.status === 'active' && m.days_left !== null && m.days_left <= 7) return 'expiring';
        return m.status;
    }

    function buildRow(m) {
        const tr = document.createElement('tr');
        tr.dataset.id = m.id;
        const status = effectiveStatus(m);
        tr.className = status === 'expired' ? 'is-expired' : status === 'expiring' ? 'is-expiring' : status === 'active' ? 'is-active' : '';

        const who = el('div', '', 'who');
        who.append(el('strong', m.name), el('span', m.email || 'No email'));

        let expires = fmtDate(m.expires_on);
        const expiresCell = cell(expires, 'expires');
        if (m.expires_on && m.days_left !== null) {
            const note = m.days_left < 0 ? Math.abs(m.days_left) + ' days ago'
                : m.days_left === 0 ? 'today'
                : 'in ' + m.days_left + ' day' + (m.days_left === 1 ? '' : 's');
            expiresCell.append(el('small', note));
        }

        const label = status === 'expiring' ? 'Expiring' : STATUS_LABEL[status];
        const statusCell = cell(el('span', label, 'status ' + status), 'status');

        const workouts = cell(String(m.workouts), 'workouts');
        workouts.append(el('small', m.last_workout ? 'Last ' + fmtDate(m.last_workout) : 'Never'));

        const actions = cell('', 'actions');
        const renew = button('Renew', 'renew');
        actions.append(
            renew,
            button('Edit', 'edit'),
            button(m.is_suspended ? 'Reactivate' : 'Suspend', m.is_suspended ? 'reactivate' : 'suspend'),
            button('Delete', 'delete')
        );

        tr.append(
            cell(el('span', m.gym_id || '-', 'gym-id'), 'gym_id'),
            cell(who, 'member'),
            cell(m.branch || '-', 'branch'),
            cell(m.plan ? m.plan.charAt(0).toUpperCase() + m.plan.slice(1) : 'None', 'plan'),
            expiresCell,
            statusCell,
            workouts,
            actions
        );
        return tr;
    }

    function renderPagination(page, totalPages) {
        const box = $('pagination');
        box.replaceChildren();
        if (totalPages <= 1) return;

        const prev = el('button', 'Previous');
        prev.type = 'button';
        prev.dataset.page = page - 1;
        prev.disabled = page <= 1;

        const next = el('button', 'Next');
        next.type = 'button';
        next.dataset.page = page + 1;
        next.disabled = page >= totalPages;

        box.append(prev, el('span', 'Page ' + page + ' of ' + totalPages), next);
    }

    async function loadMembers() {
        const id = ++state.request;
        const result = await api('list', {
            params: {
                search: $('f-search').value.trim(),
                branch: $('f-branch').value,
                status: $('f-status').value,
                sort: $('f-sort').value,
                page: state.page,
                per_page: state.perPage
            }
        });
        if (id !== state.request) return;               // a newer request is on its way

        if (!result.success) {
            if (result.message) setNotice(result.message, 'error');
            return;
        }

        const data = result.data;
        if (data.rows.length === 0 && data.total > 0 && state.page > 1) {
            state.page = data.total_pages;              // the last page emptied: step back
            return loadMembers();
        }

        state.page = data.page;
        state.rows = new Map(data.rows.map((m) => [m.id, m]));
        $('member-body').replaceChildren(...data.rows.map(buildRow));

        const empty = $('empty-state');
        empty.hidden = data.rows.length > 0;
        empty.textContent = filtersActive() ? 'No members match your filters.' : 'No members yet. Add the first one.';
        $('member-table').parentElement.hidden = data.rows.length === 0;
        renderPagination(data.page, data.total_pages);
    }

    function refreshAll() {
        return Promise.all([loadSummary(), loadMembers()]);
    }

    function onFilterChange() {
        state.page = 1;
        setNotice('');
        loadMembers();
    }

    // ---------- add / edit ----------

    const modal = $('member-modal');
    const form = $('member-form');
    const FIELDS = { name: 'm-name', email: 'm-email', branch: 'm-branch', plan: 'm-plan', expires_on: 'm-expires' };

    function clearFormErrors() {
        Object.entries(FIELDS).forEach(([key, id]) => {
            $(id).classList.remove('invalid');
            $(id + '-error').textContent = '';
        });
        $('member-msg').textContent = '';
    }

    function showFormErrors(errors) {
        let first = null;
        Object.entries(errors).forEach(([key, message]) => {
            const id = FIELDS[key];
            if (!id) return;
            $(id).classList.add('invalid');
            $(id + '-error').textContent = message;
            if (!first) first = $(id);
        });
        if (first) first.focus();
    }

    function syncExpiresField() {
        const hasPlan = Boolean($('m-plan').value);
        $('m-expires').disabled = !hasPlan;
        if (!hasPlan) $('m-expires').value = '';
    }

    function openMemberModal(member) {
        state.editingId = member ? member.id : null;
        form.reset();
        clearFormErrors();

        $('m-branch').replaceChildren(new Option('Choose a branch', ''), ...BRANCHES.map((b) => new Option(b, b)));
        $('member-title').textContent = member ? 'Edit member' : 'Add member';
        $('member-save').textContent = member ? 'Save changes' : 'Save member';

        const note = $('member-id-note');
        note.hidden = !member;
        note.textContent = member ? 'Gym ID ' + member.gym_id + ' (it does not change).' : '';

        if (member) {
            $('m-name').value = member.name;
            $('m-email').value = member.email || '';
            $('m-branch').value = member.branch || '';
            $('m-plan').value = member.plan || '';
            $('m-expires').value = member.expires_on || '';
            $('m-suspended').checked = member.is_suspended;
        } else {
            $('m-plan').value = 'monthly';
            $('m-expires').value = addPeriod(todayStr(), 'monthly');
        }

        syncExpiresField();
        modal.showModal();
        $('m-name').focus();
    }

    $('m-plan').addEventListener('change', () => {
        const plan = $('m-plan').value;
        if (plan && (!state.editingId || !$('m-expires').value)) {
            $('m-expires').value = addPeriod(todayStr(), plan);
        }
        syncExpiresField();
    });

    function validateForm(v) {
        const errors = {};
        if (v.name.trim().length < 2) errors.name = 'Enter the member’s full name.';
        if (!/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(v.email.trim())) errors.email = 'Enter a valid email address.';
        if (!v.branch) errors.branch = 'Choose a branch.';
        if (v.plan && !v.expires_on) errors.expires_on = 'Choose when the membership ends.';
        return errors;
    }

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        clearFormErrors();

        const values = {
            name: $('m-name').value.trim(),
            email: $('m-email').value.trim(),
            branch: $('m-branch').value,
            plan: $('m-plan').value,
            expires_on: $('m-expires').value,
            is_suspended: $('m-suspended').checked
        };
        const errors = validateForm(values);
        if (Object.keys(errors).length) { showFormErrors(errors); return; }

        const editing = state.editingId;
        if (editing) values.id = editing;

        const btn = $('member-save');
        btn.disabled = true;
        const result = await api(editing ? 'update' : 'create', { method: 'POST', body: values });
        btn.disabled = false;

        if (!result.success) {
            if (result.data && result.data.errors) showFormErrors(result.data.errors);
            $('member-msg').textContent = result.message;
            return;
        }

        modal.close();
        if (!editing) state.page = 1;
        setNotice(editing ? 'Member updated.' : 'Member added with gym ID ' + result.data.gym_id + '. One-time password: ' + result.data.temp_password + ' (shown once, give it to the member).', 'success');
        await refreshAll();
    });

    [...Object.values(FIELDS)].forEach((id) => {
        $(id).addEventListener('input', () => {
            $(id).classList.remove('invalid');
            $(id + '-error').textContent = '';
        });
    });

    // ---------- renew ----------

    const renewModal = $('renew-modal');

    function openRenew(member) {
        state.targetId = member.id;
        const base = member.expires_on && member.expires_on >= todayStr() ? member.expires_on : todayStr();
        $('renew-copy').textContent = member.name + ' (' + member.gym_id + ') ' +
            (member.expires_on ? (member.expires_on < todayStr() ? 'expired on ' : 'is paid until ') + fmtDate(member.expires_on) + '. ' : 'has no plan yet. ') +
            'Renewing counts from ' + fmtDate(base) + '.';
        $('r-plan').value = member.plan || 'monthly';
        $('renew-msg').textContent = '';
        renewModal.showModal();
    }

    $('renew-confirm').addEventListener('click', async () => {
        const btn = $('renew-confirm');
        btn.disabled = true;
        const result = await api('renew', { method: 'POST', body: { id: state.targetId, plan: $('r-plan').value } });
        btn.disabled = false;
        if (!result.success) { $('renew-msg').textContent = result.message; return; }
        renewModal.close();
        setNotice(result.message, 'success');
        await refreshAll();
    });

    // ---------- delete ----------

    const deleteModal = $('delete-modal');

    function openDelete(member) {
        state.targetId = member.id;
        $('delete-title').textContent = 'Delete ' + member.name + '?';
        $('delete-copy').textContent = 'This removes the member and their ' + member.workouts +
            ' logged workout' + (member.workouts === 1 ? '' : 's') + '. It cannot be undone. To keep the records, suspend the member instead.';
        $('delete-msg').textContent = '';
        deleteModal.showModal();
    }

    $('delete-confirm').addEventListener('click', async () => {
        const btn = $('delete-confirm');
        btn.disabled = true;
        const result = await api('delete', { method: 'POST', body: { id: state.targetId } });
        btn.disabled = false;
        if (!result.success) { $('delete-msg').textContent = result.message; return; }
        deleteModal.close();
        setNotice('Member deleted.', 'success');
        await refreshAll();
    });

    // ---------- suspend / reactivate ----------

    async function setSuspended(member, suspend) {
        const result = await api('suspend', { method: 'POST', body: { id: member.id, suspend } });
        setNotice(result.message, result.success ? 'success' : 'error');
        if (result.success) await refreshAll();
    }

    // ---------- events ----------

    document.querySelectorAll('dialog').forEach((dialog) => {
        dialog.querySelectorAll('[data-close]').forEach((b) => b.addEventListener('click', () => dialog.close()));
        dialog.addEventListener('click', (event) => { if (event.target === dialog) dialog.close(); });
    });

    $('add-member').addEventListener('click', () => openMemberModal(null));

    $('member-body').addEventListener('click', (event) => {
        const clicked = event.target.closest('button[data-action]');
        if (!clicked) return;
        const member = state.rows.get(Number(clicked.closest('tr').dataset.id));
        if (!member) return;
        switch (clicked.dataset.action) {
            case 'edit':       openMemberModal(member); break;
            case 'renew':      openRenew(member); break;
            case 'suspend':    setSuspended(member, true); break;
            case 'reactivate': setSuspended(member, false); break;
            case 'delete':     openDelete(member); break;
        }
    });

    $('soon-list').addEventListener('click', async (event) => {
        const clicked = event.target.closest('button[data-action="renew-soon"]');
        if (!clicked) return;
        const id = Number(clicked.dataset.id);
        let member = state.rows.get(id);
        if (!member) {
            // not on this page of the table: search every page of expiring members
            let page = 1;
            let totalPages = 1;
            do {
                const result = await api('list', { params: { status: 'expiring', per_page: 50, page } });
                if (!result.success) {
                    showSoonError(result.message);
                    return;
                }
                member = result.data.rows.find((m) => Number(m.id) === id);
                totalPages = result.data.total_pages;
                page++;
            } while (!member && page <= totalPages);
        }

        if (member) openRenew(member);
        else showSoonError('Could not find that member. Refresh the page and try again.');
    });

    function showSoonError(message) {
        setNotice(message, 'error');
        $('notice').scrollIntoView({ block: 'center' });
    }

    $('pagination').addEventListener('click', (event) => {
        const clicked = event.target.closest('button[data-page]');
        if (!clicked || clicked.disabled) return;
        state.page = Number(clicked.dataset.page);
        loadMembers();
    });

    $('f-search').addEventListener('input', debounce(onFilterChange, 300));
    ['f-branch', 'f-status', 'f-sort'].forEach((id) => $(id).addEventListener('change', onFilterChange));

    // ---------- start ----------

    async function init() {
        fillSelect($('f-branch'), [['', 'All branches'], ...BRANCHES.map((b) => [b, b])]);
        fillSelect($('f-status'), STATUSES);
        fillSelect($('f-sort'), SORTS);

        const result = await api('session');
        if (result.success && result.data && result.data.admin) showApp();
        else showGate(result.success ? '' : result.message);
    }

    init();
})();