(() => {
    'use strict';

    if (!window.GymUtil) {
        console.error('GymTrack: js/script.js must be loaded before js/member.js');
        return;
    }
    const U = window.GymUtil;
    const $ = (id) => document.getElementById(id);
 
    

    function el(tag, text, className) {
        const node = document.createElement(tag);
        if (text !== undefined) node.textContent = text;
        if (className) node.className = className;
        return node;
    }
    
    function todayPH() {
        return new Date().toLocaleDateString('en-CA', { timeZone: 'Asia/Manila' });
    }

    // 'Dec 1, 2026, 3:04 PM' in Manila time, from a millisecond timestamp
    function formatTime(ms) {
        return new Date(ms).toLocaleString('en-PH', {
            timeZone: 'Asia/Manila', month: 'short', day: 'numeric', year: 'numeric', hour: 'numeric', minute: '2-digit'
        });
    }

    function button(label, action) {
        const b = el('button', label);
        b.type = 'button';
        b.dataset.action = action;
        return b;
    }

    function cell(text, col) {
        const td = el('td', text);
        if (col) td.dataset.col = col;
        return td;
    }



    function newUuid() {
        if (window.crypto && crypto.randomUUID) return crypto.randomUUID();
        return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, (c) => {
            const r = (Math.random() * 16) | 0;
            return (c === 'x' ? r : (r & 0x3) | 0x8).toString(16);
        });
    }

    function debounce(fn, ms) {
        let timer;
        return (...args) => {
            clearTimeout(timer);
            timer = setTimeout(() => fn(...args), ms);
        };
    }

    const SNAPSHOT_ROWS = 50;

    const state = {
        exercises: [],
        exerciseById: new Map(),
        muscleGroups: U.MUSCLE_GROUPS.slice(),
        rows: new Map(),
        page: 1,
        perPage: 10,
        historyRequest: 0,
        snapshotBusy: false,
    };

    function withInfo(ex) {
        const description = String(ex.description || U.exerciseInfo(ex.name) || '').trim();
        return { ...ex, description };
    }

    function starterCatalog() {
        return (U.STARTER_EXERCISES || []).map((ex) => withInfo({
            id: ex.id,
            name: ex.name,
            muscle_group: ex.muscle_group,
            description: ex.description,
        }));
    }

    function matchesExerciseQuery(ex, query) {
        if (!query) return true;
        const q = query.trim().toLowerCase();
        if (!q) return true;
        return ex.name.toLowerCase().includes(q)
            || String(ex.muscle_group || '').toLowerCase().includes(q)
            || String(ex.description || '').toLowerCase().includes(q);
    }

    function infoText(ex) {
        if (!ex) return '';
        const group = U.capitalize(ex.muscle_group);
        return ex.description ? group + ' — ' + ex.description : group;
    }

         // Every reply: { success, message, data }. offline: true means the server could not be reached.
    async function api(action, { method = 'GET', params = {}, body = null } = {}) {
        if (!navigator.onLine) {
            return { success: false, message: 'No connection to the server.', data: null, offline: true, reason: 'offline' };
        }

        const url = new URL('API/api-member.php', window.location.href);
        url.searchParams.set('action', action);
        for (const [key, value] of Object.entries(params)) {
            if (value !== '' && value !== null && value !== undefined) {
                url.searchParams.set(key, value);
            }
        }

        const options = { method, headers: {}, credentials: 'same-origin' };   // credentials sends the login cookie
        if (method !== 'GET') {
            options.headers['Content-Type'] = 'application/json';
            options.body = JSON.stringify(body || {});
        }

        let response;
        try {
            response = await fetch(url, options);
        } catch (err) {
            return { success: false, message: 'No connection to the server.', data: null, offline: true, reason: navigator.onLine ? 'server' : 'offline' };
        }

        let json;
        try {
            json = await response.json();
        } catch (err) {
            return { success: false, message: 'Unexpected reply from the server.', data: null };
        }

        if (response.status === 401) {                  // not logged in, expired, or suspended
            const why = json.data && json.data.session;
            location.replace('login.html' + (why === 'expired' ? '?expired=1' : why === 'disabled' ? '?disabled=1' : ''));
        } else if (response.status === 403) {           // logged in, but as an admin
            location.replace('admin.html');
        }
        return json;
    }
    async function cacheSet(key, value) {
        try { await GymDB.setCache(key, value); } catch (e) { /* cache optional */ }
    }

    async function cacheGet(key) {
        try { return await GymDB.getCache(key); } catch (e) { return null; }
    }

    function refreshStatus() {
        if (window.GymPWA) GymPWA.refreshStatus();
    }

    function pendingToRow(p) {
        const ex = state.exerciseById.get(Number(p.exercise));
        return {
            id: null,
            uuid: p.client_uuid,
            pending: true,
            exercise_id: ex ? ex.id : null,
            exercise_name: ex ? ex.name : (p.new_exercise_name || 'New exercise'),
            muscle_group: ex ? ex.muscle_group : String(p.new_muscle_group || '').toLowerCase(),
            date: p.date,
            weight: Number(p.weight),
            reps: Number(p.reps),
            unit: p.unit,
            is_pr: false,
        };
    }

    async function getPendingRows() {
        try {
            return (await GymDB.allPending()).map(pendingToRow);
        } catch (e) {
            return [];
        }
    }

    async function queueRecord(record) {
        record.queued_at = Date.now();
        await GymDB.addPending(record);
        refreshStatus();
    }

    function getLocation() {
        const box = $('use-gps');
        if (box && !box.checked) return Promise.resolve(null);
        if (!('geolocation' in navigator)) return Promise.resolve(null);
        return new Promise((resolve) => {
            navigator.geolocation.getCurrentPosition(
                (pos) => resolve({
                    latitude: U.round(pos.coords.latitude, 6),
                    longitude: U.round(pos.coords.longitude, 6),
                }),
                () => resolve(null),
                { enableHighAccuracy: false, timeout: 3000, maximumAge: 60000 }
            );
        });
    }

    function validateWorkout(values, allowNew) {
        if (window.GymWorkouts && window.GymWorkouts.validateWorkout) {
            return window.GymWorkouts.validateWorkout(values, allowNew);
        }
        return {};
    }

    function applyExercises(data) {
        const incoming = Array.isArray(data.exercises) ? data.exercises : [];
        state.exercises = (incoming.length ? incoming : starterCatalog()).map(withInfo);
        state.muscleGroups = data.muscle_groups && data.muscle_groups.length
            ? data.muscle_groups
            : U.MUSCLE_GROUPS.slice();
        state.exerciseById = new Map(state.exercises.map((x) => [x.id, x]));
        fillExerciseSelect();
        fillMuscleSelects();
        renderSearchExerciseInfo();
        showSelectedExerciseInfo();
    }

    async function loadExercises() {
        let result = await api('exercises');
        if (result.success) {
            cacheSet('exercises', result.data);
        } else if (result.offline) {
            const cached = await cacheGet('exercises');
            if (cached) result = { success: true, data: cached.value };
        }
        if (!result.success) {
            applyExercises({ exercises: starterCatalog(), muscle_groups: U.MUSCLE_GROUPS.slice() });
            setLogMessage(result.message + ' Showing the built-in exercise list.', true);
            return;
        }
        applyExercises(result.data);
    }

    function fillExerciseSelect() {
        const select = $('exercise');
        const query = $('exercise-search') ? $('exercise-search').value : '';
        const current = select.value;
        const matches = state.exercises.filter((ex) => matchesExerciseQuery(ex, query));

        const placeholder = query.trim() && matches.length === 0
            ? 'No match — add a new exercise'
            : 'Choose an exercise';
        select.replaceChildren(new Option(placeholder, ''));
        matches.forEach((ex) => {
            const opt = new Option(ex.name, String(ex.id));
            opt.title = infoText(ex);
            select.append(opt);
        });
        if (!query.trim() || matches.length === 0) {
            select.append(new Option('+ New exercise', 'new'));
        }
        if ([...select.options].some((o) => o.value === current)) select.value = current;
        else if (matches.length === 1) select.value = String(matches[0].id);
        onExerciseChange();
    }

    function showSelectedExerciseInfo() {
        const box = $('exercise-info');
        if (!box) return;
        const value = $('exercise').value;
        const exercise = value && value !== 'new' ? state.exerciseById.get(Number(value)) : null;
        const text = infoText(exercise);
        box.textContent = text;
        box.hidden = !text;
    }

    function renderSearchExerciseInfo() {
        const box = $('exercise-match-info');
        if (!box) return;
        const q = $('search').value.trim();
        box.replaceChildren();
        if (!q) {
            box.hidden = true;
            return;
        }
        const matches = state.exercises.filter((ex) => matchesExerciseQuery(ex, q)).slice(0, 4);
        if (matches.length === 0) {
            box.hidden = true;
            return;
        }
        matches.forEach((ex) => {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'exercise-match';
            btn.dataset.id = String(ex.id);
            const name = el('strong', ex.name);
            const info = el('span', infoText(ex));
            btn.append(name, info);
            box.append(btn);
        });
        box.hidden = false;
    }

    function fillConstantSelects() {
        $('unit').replaceChildren(...U.UNITS.map((unit) => new Option(unit, unit)));$('sort').replaceChildren(...Object.entries(U.SORTS).map(([key, label]) => new Option(label, key)));
    }

    function fillMuscleSelects() {
        const filter = $('filter-muscle');
        const currentFilter = filter.value;
        filter.replaceChildren(new Option('All', ''));
        state.muscleGroups.forEach((g) => filter.append(new Option(U.capitalize(g), g)));
        filter.value = currentFilter;

        const newGroup = $('new-muscle-group');
        if (newGroup && newGroup.tagName === 'SELECT') {
            const current = newGroup.value;
            newGroup.replaceChildren(new Option('Choose a muscle group', ''));
            state.muscleGroups.forEach((g) => newGroup.append(new Option(U.capitalize(g), g)));
            newGroup.value = current;
        }
    }

    function onExerciseChange() {
        const value = $('exercise').value;
        $('new-exercise-fields').hidden = value !== 'new';
        const exercise = state.exerciseById.get(Number(value));
        $('muscle-group').value = exercise ? U.capitalize(exercise.muscle_group) : '';
        const hide = $('hide-exercise');
        if (hide) hide.hidden = !(value && value !== 'new');
        showSelectedExerciseInfo();
    }

    function setupHideExercise() {
        const hide = button('Hide this exercise', 'hide-exercise');
        hide.id = 'hide-exercise';
        hide.hidden = true;
        $('exercise').after(hide);

        hide.addEventListener('click', async () => {
            const exercise = state.exerciseById.get(Number($('exercise').value));
            if (!exercise) return;
            if (!window.confirm('Hide "' + exercise.name + '"? Your old logs are kept.')) return;

            hide.disabled = true;
            const result = await api('hide', { method: 'POST', body: { id: exercise.id } });
            hide.disabled = false;
            if (!result.success) {
                setLogMessage(result.message, true);
                return;
            }
            $('exercise').value = '';
            onExerciseChange();
            setLogMessage('"' + exercise.name + '" hidden.', false);
            await loadExercises();
        });
    }

    const FIELD_IDS = {
        exercise: 'exercise',
        new_exercise_name: 'new-exercise-name',
        new_muscle_group: 'new-muscle-group',
        date: 'log-date',
        weight: 'weight',
        reps: 'reps',
    };

    const errorEl = (key) => $(key.replace(/_/g, '-') + '-error');

    function clearErrors() {
        Object.keys(FIELD_IDS).forEach((key) => {
            const span = errorEl(key);
            if (span) span.textContent = '';
        });
        $('log-form').querySelectorAll('.invalid').forEach((f) => f.classList.remove('invalid'));
    }

    function showErrors(errors) {
        let first = null;
        for (const [key, message] of Object.entries(errors)) {
            const span = errorEl(key);
            const field = $(FIELD_IDS[key]);
            if (span) span.textContent = message;
            if (field) field.classList.add('invalid');
            if (!first && field) first = field;
        }
        if (first) first.focus();
    }

    function setLogMessage(text, isError) {
        const box = $('log-message');
        box.textContent = text;
        box.classList.toggle('error', Boolean(text) && isError);
        box.classList.toggle('success', Boolean(text) && !isError);
    }

    function readForm() {
        return {
            exercise: $('exercise').value,
            new_exercise_name: U.normName($('new-exercise-name').value),
            new_muscle_group: $('new-muscle-group').value,
            date: $('log-date').value,
            weight: $('weight').value,
            reps: $('reps').value,
            unit: $('unit').value,
        };
    }

    function resetForm() {
        $('log-form').reset();$('log-date').value = U.todayStr();
        $('muscle-group').value = '';
        $('new-exercise-fields').hidden = true;
        const hide = $('hide-exercise');
        if (hide) hide.hidden = true;
        if ($('exercise-search')) $('exercise-search').value = '';
        fillExerciseSelect();
        showSelectedExerciseInfo();
    }

    async function onLogSubmit(event) {
        event.preventDefault();                
        clearErrors();
        setLogMessage('', false);

        const values = readForm();
        const errors = validateWorkout(values, true);
        if (Object.keys(errors).length > 0) {
            showErrors(errors);
            return;
        }

        const submit = $('log-form').querySelector('button[type="submit"]');
        submit.disabled = true;
        
        const record = { ...values, client_uuid: newUuid() };
        const place = await getLocation();
        if (place) {
            record.latitude = place.latitude;
            record.longitude = place.longitude;
        }

        const result = await api('create', { method: 'POST', body: record});
        submit.disabled = false;

        if (result.offline) {
            try {
                await queueRecord(record);
            } catch (err) {
                setLogMessage('Could not save on this device: ' + err.message, true);
                return;
            }
            resetForm();
            setLogMessage((result.reason === 'server' ? 'Cannot reach the server. ' : 'You are offline. ')
                + 'Workout saved on this device and will be sent automatically.', false);
            state.page = 1;
            await loadHistory();
            return;
        }

        if (!result.success) {
            if (result.data && result.data.errors) showErrors(result.data.errors);
            setLogMessage(result.message, true);
            return;
        }

        $('log-form').reset();
        $('log-date').value = todayPH();
        $('muscle-group').value = '';
        $('new-exercise-fields').hidden = true;
        if ($('exercise-search')) $('exercise-search').value = '';
        fillExerciseSelect();
        showSelectedExerciseInfo();
        setLogMessage(result.data.new_pr ? 'Workout saved. New PR!' : 'Workout saved.', false);

        if (values.exercise === 'new') await loadExercises();  
        state.page = 1;
        await Promise.all([loadHistory(), loadProgress()]);
    }

    function showNotice(text, isError) {
        let notice = $('history-notice');
        if (!notice) {
            notice = el('p');
            notice.id = 'history-notice';
            notice.setAttribute('role', 'status');
            $('history-table').before(notice);
        }
        notice.textContent = text;
        notice.className = text ? (isError ? 'error' : 'success') : '';
    }

    function showOfflineNotice(text) {
        let notice = $('offline-notice');
        if (!notice) {
            notice = el('p');
            notice.id = 'offline-notice';
            notice.setAttribute('role', 'status');
            $('history-table').before(notice);
        }
        notice.textContent = text;
        notice.hidden = !text;
    }

    function filtersActive() {
        return Boolean(
            $('filter-muscle').value || $('filter-from').value || $('filter-to').value || $('search').value.trim()
        );
    }

    function matchesFilters(r) {
        const muscle = $('filter-muscle').value;
        const from = $('filter-from').value;
        const to = $('filter-to').value;
        const q = $('search').value.trim().toLowerCase();
        return (!muscle || r.muscle_group === muscle)
            && (!from || r.date >= from)
            && (!to || r.date <= to)
            && (!q || r.exercise_name.toLowerCase().includes(q));
    }

    const SORT_FNS = {
        newest: (a, b) => b.date.localeCompare(a.date),
        oldest: (a, b) => a.date.localeCompare(b.date),
        heaviest: (a, b) => U.toKg(b.weight, b.unit) - U.toKg(a.weight, a.unit),
        exercise: (a, b) => a.exercise_name.localeCompare(b.exercise_name) || b.date.localeCompare(a.date),
    };

    function statusCell(pending) {
        const td = cell(pending ? 'Pending' : 'Synced', 'status');
        td.classList.add(pending ? 'status-pending' : 'status-synced');
        return td;
    }

    function buildRow(r) {
        const tr = document.createElement('tr');
        const actions = cell('', 'actions');

        if (r.pending) {
            tr.dataset.uuid = r.uuid;
            tr.classList.add('pending-row');
            actions.append(button('Delete', 'delete'));
        } else {
            tr.dataset.id = r.id;
            if (r.is_pr) tr.classList.add('pr-row');
            actions.append(button('Edit', 'edit'), button('Delete', 'delete'));
        }

        tr.append(
            cell(r.date, 'date'),
            cell(r.exercise_name, 'exercise'),
            cell(U.capitalize(r.muscle_group), 'muscle'),
            cell(U.formatWeight(r.weight), 'weight'),
            cell(String(r.reps), 'reps'),
            cell(r.unit, 'unit'),
            statusCell(Boolean(r.pending)),
            actions
        );
        return tr;
    }

    function renderHistory(data, pendingRows, loadedAt) {
        const rows = [...pendingRows, ...data.rows];
        state.rows = new Map(data.rows.filter((r) => !r.pending).map((r) => [r.id, r]));
        $('history-body').replaceChildren(...rows.map(buildRow));

        const empty = $('empty-state');
        empty.hidden = rows.length > 0;
        empty.textContent = filtersActive() ? 'No workouts match your filters.' : 'No workouts logged yet.';

        $('last-updated').textContent = loadedAt ? formatTime(loadedAt.getTime ? loadedAt.getTime() : loadedAt) : 'never';
        renderPagination(data.page, data.total_pages);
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

        box.append(prev, el('span', `Page ${page} of ${totalPages}`), next);
    }

    async function saveSnapshot() {
        if (state.snapshotBusy) return;
        state.snapshotBusy = true;
        const result = await api('list', { params: { sort: 'newest', page: 1, per_page: SNAPSHOT_ROWS } });
        if (result.success) await cacheSet('history-snapshot', { rows: result.data.rows });
        state.snapshotBusy = false;
    }

    async function renderOffline(reason) {
        const why = reason === 'server' ? 'Cannot reach the server.' : 'You are offline.';
        const snapshot = await cacheGet('history-snapshot');
        const pending = await getPendingRows();
        const saved = snapshot ? snapshot.value.rows : [];

        const rows = [...pending, ...saved]
            .filter(matchesFilters)
            .sort(SORT_FNS[$('sort').value] || SORT_FNS.newest);

        const totalPages = Math.max(1, Math.ceil(rows.length / state.perPage));
        state.page = Math.min(state.page, totalPages);
        const start = (state.page - 1) * state.perPage;

        renderHistory(
            { rows: rows.slice(start, start + state.perPage), page: state.page, total_pages: totalPages },
            [],
            snapshot ? snapshot.saved_at : null
        );
        showOfflineNotice(snapshot
            ? why + ' Showing the data last loaded on ' + formatTime(snapshot.saved_at) + '.'
            : why + ' There is no saved data on this device yet.');
    }

    async function loadHistory() {
        const requestId = ++state.historyRequest;
        const result = await api('list', {
            params: {
                muscle: $('filter-muscle').value,
                from: $('filter-from').value,
                to: $('filter-to').value,
                search: $('search').value.trim(),
                sort: $('sort').value,
                page: state.page,
                per_page: state.perPage,
            },
        });
        if (requestId !== state.historyRequest) return;     // a newer request is on its way

        if (result.offline) {
            await renderOffline(result.reason);
            return;
        }
        if (!result.success) {
            showNotice(result.message, true);
            return;
        }
        const data = result.data;
        if (data.rows.length === 0 && data.total > 0 && state.page > 1) {
            state.page = data.total_pages;                  // the last page emptied: step back
            return loadHistory();
        }
        state.page = data.page;
        const pending = state.page === 1 ? (await getPendingRows()).filter(matchesFilters) : [];
        showOfflineNotice('');
        renderHistory(data, pending, new Date());
        saveSnapshot();
    }

    function onFilterChange() {
        state.page = 1;
        showNotice('', false);
        renderSearchExerciseInfo();
        loadHistory();
    }

    function onExerciseMatchClick(event) {
        const btn = event.target.closest('button.exercise-match');
        if (!btn) return;
        const id = btn.dataset.id;
        if ($('exercise-search')) $('exercise-search').value = '';
        fillExerciseSelect();
        $('exercise').value = id;
        onExerciseChange();
        $('log-form').scrollIntoView({ behavior: 'smooth', block: 'start' });
    }

    function input(type, value, field) {
        const i = el('input');
        i.type = type;
        i.value = value;
        i.dataset.field = field;
        return i;
    }

    function inCell(node, col) {
        const td = cell(undefined, col);
        td.append(node);
        return td;
    }

    function startEdit(tr) {
        document.querySelectorAll('#history-body tr.editing').forEach((other) => {
            if (other !== tr) cancelEdit(other);
        });
        const r = state.rows.get(Number(tr.dataset.id));
        if (!r) return;

        const date = input('date', r.date, 'date');
        date.max = U.todayStr();

        const exerciseList = state.exercises.some((e) => e.id === r.exercise_id)
            ? state.exercises
            : [...state.exercises, { id: r.exercise_id, name: r.exercise_name, muscle_group: r.muscle_group }];
        const exercise = el('select');
        exercise.dataset.field = 'exercise';
        exerciseList.forEach((e) => exercise.append(new Option(e.name, String(e.id))));
        exercise.value = String(r.exercise_id);

        const muscle = cell(U.capitalize(r.muscle_group), 'muscle');
        exercise.addEventListener('change', () => {
            const chosen = exerciseList.find((e) => String(e.id) === exercise.value);
            muscle.textContent = chosen ? U.capitalize(chosen.muscle_group) : '';
        });

        const weight = input('number', U.formatWeight(r.weight), 'weight');
        weight.step = '0.5';
        weight.min = '0';
        const reps = input('number', String(r.reps), 'reps');
        reps.step = '1';
        reps.min = '1';

        const unit = el('select');
        unit.dataset.field = 'unit';
        unit.append(new Option('kg', 'kg'), new Option('lb', 'lb'));
        unit.value = r.unit;

        const actions = cell('', 'actions');
        const error = el('span', '', 'error row-error');
        actions.append(button('Save', 'save'), button('Cancel', 'cancel'), error);

        tr.classList.add('editing');
        tr.replaceChildren(
            inCell(date, 'date'), inCell(exercise, 'exercise'), muscle,
            inCell(weight, 'weight'), inCell(reps, 'reps'), inCell(unit, 'unit'),
            statusCell(false), actions
        );
    }

     function cancelEdit(tr) {
        const r = state.rows.get(Number(tr.dataset.id));
        if (r) tr.replaceWith(buildRow(r));
    }

    function showRowError(tr, text) {
        const span = tr.querySelector('.row-error');
        if (span) span.textContent = text;
    }

    function setRowBusy(tr, busy) {
        tr.querySelectorAll('button').forEach((b) => { b.disabled = busy; });
    }

    async function saveEdit(tr) {
        const field = (name) => tr.querySelector(`[data-field="${name}"]`);
        const values = {
            id: Number(tr.dataset.id),
            exercise: field('exercise').value,
            date: field('date').value,
            weight: field('weight').value,
            reps: field('reps').value,
            unit: field('unit').value,
        };

        const errors = validateWorkout(values, false);
        const firstError = Object.values(errors)[0];
        if (firstError) {
            showRowError(tr, firstError);
            return;
        }

        showRowError(tr, '');
        setRowBusy(tr, true);
        const result = await api('update', { method: 'POST', body: values });

        if (result.success) {
            showNotice('Workout updated.', false);
            await Promise.all([loadHistory(), loadProgress()]);   // PR highlights may have changed
            return;
        }
        setRowBusy(tr, false);
        const serverErrors = result.data && result.data.errors;
        showRowError(tr, serverErrors ? Object.values(serverErrors)[0] : result.message);
    }

    async function deleteRow(tr, deleteButton) {
        if (!window.confirm('Delete this workout?')) return;

        deleteButton.disabled = true;
        const result = await api('delete', { method: 'POST', body: { id: Number(tr.dataset.id) } });
        if (!result.success) {
            deleteButton.disabled = false;
            showNotice(result.message, true);
            return;
        }
        tr.remove();
        showNotice('Workout deleted.', false);
        await Promise.all([loadHistory(), loadProgress()]);
    }

    function onHistoryClick(event) {
        const clicked = event.target.closest('button[data-action]');
        if (!clicked) return;
        const tr = clicked.closest('tr');
        switch (clicked.dataset.action) {
            case 'edit':   startEdit(tr); break;
            case 'cancel': cancelEdit(tr); break;
            case 'save':   saveEdit(tr); break;
            case 'delete': deleteRow(tr, clicked); break;
        }
    }

    function onPaginationClick(event) {
        const clicked = event.target.closest('button[data-page]');
        if (!clicked || clicked.disabled) return;
        state.page = Number(clicked.dataset.page);
        loadHistory();
    }

    async function loadProgress() {
        const result = await api('progress');
        if (!result.success) return;

        const d = result.data;
        $('total-workouts').textContent = d.total_workouts;

        const list = $('pr-list');
        list.replaceChildren();
        if (d.prs.length === 0) {
            list.append(el('li', 'No records yet.'));
            return;
        }
        d.prs.forEach((p) => {
            list.append(el('li', `${p.exercise_name}: ${U.formatWeight(p.weight)} ${p.unit} x ${p.reps} (${p.date})`));
        });
    }

    async function refreshAll() {
        await loadExercises();
        await Promise.all([loadHistory(), loadProgress()]);
    }

    async function onSynced(event) {
        const { synced, failed } = event.detail;
        const parts = [];
        if (synced > 0) parts.push(synced + (synced === 1 ? ' offline workout' : ' offline workouts') + ' sent to the server.');
        failed.forEach((f) => parts.push('One offline workout was rejected: ' + f.message));
        if (parts.length) setLogMessage(parts.join(' '), failed.length > 0 && synced === 0);
        await refreshAll();
    }

    async function init() {
        $('log-date').max = U.todayStr();$('log-date').value = U.todayStr();
        fillConstantSelects();
        fillMuscleSelects();

        $('exercise').addEventListener('change', onExerciseChange);$('log-form').addEventListener('submit', onLogSubmit);
        if ($('exercise-search')) {
            $('exercise-search').addEventListener('input', debounce(fillExerciseSelect, 150));
        }
        setupHideExercise();

        $('history-controls').addEventListener('change', (event) => { if (event.target.id !== 'search') onFilterChange(); });$('search').addEventListener('input', debounce(onFilterChange, 300));
        if ($('exercise-match-info')) $('exercise-match-info').addEventListener('click', onExerciseMatchClick);
        $('history-body').addEventListener('click', onHistoryClick);$('pagination').addEventListener('click', onPaginationClick);

        window.addEventListener('gymtrack:synced', onSynced);
        window.addEventListener('gymtrack:connection', (event) => {
            if (event.detail.online) refreshAll();
            else loadHistory();
        });

        await loadExercises();
        loadProgress();
        loadHistory();
    }
    init();
})();