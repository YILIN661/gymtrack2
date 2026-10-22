(function () {
    'use strict';

    const GW = window.GymWorkouts;
    if (!GW) {
        console.error('Workouts.js must be loaded before workout.js');
        return;
    }

    const API = 'api/';
    const PER_PAGE = 10;
    const QUEUE_KEY = 'gymtrack_queue_v1';
    const UNEXPECTED = 'Unexpected reply from the server.';
    const MUSCLES = ['chest', 'back', 'legs', 'shoulders', 'arms', 'core'];
    const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];

    const state = {
        exercises: [],
        items: [],
        page: 1,
        pages: 1,
        editingId: null,
        loadError: ''
    };
    let loadSeq = 0;
    let flushing = false;

    const $ = function (id) { return document.getElementById(id); };
    const form = $('log-form');

    // helpers

    function el(tag, attrs, children) {
        const node = document.createElement(tag);
        (children || []).forEach(function (child) {
            if (child) node.appendChild(child);
        });
        Object.keys(attrs || {}).forEach(function (key) {
            const value = attrs[key];
            if (value === null || value === undefined || value === false) return;
            if (key === 'text') node.textContent = value;
            else if (key === 'class') node.className = value;
            else if (key === 'dataset') Object.keys(value).forEach(function (d) { node.dataset[d] = value[d]; });
            else if (key === 'value' || key === 'selected' || key === 'disabled') node[key] = value;
            else node.setAttribute(key, value === true ? '' : value);
        });
        return node;
    }

    function fmtDate(value) {
        const p = String(value).split('-');
        if (p.length !== 3) return String(value);
        return MONTHS[Number(p[1]) - 1] + ' ' + Number(p[2]) + ', ' + p[0];
    }

    function uuid() {
        if (window.crypto && typeof window.crypto.randomUUID === 'function') {
            return window.crypto.randomUUID();
        }
        return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, function (c) {
            const r = Math.random() * 16 | 0;
            return (c === 'x' ? r : (r & 3 | 8)).toString(16);
        });
    }

    function exerciseById(id) {
        return state.exercises.find(function (e) { return String(e.id) === String(id); }) || null;
    }

    function setMessage(text, kind) {
        const box = $('log-message');
        box.textContent = text || '';
        box.className = 'log-message' + (text && kind ? ' ' + kind : '');
    }

    function setNotice(text) {
        $('history-notice').textContent = text || '';
    }

    async function request(method, file, body, params) {
        let url = API + file;
        if (params) url += '?' + new URLSearchParams(params).toString();

        let res;
        try {
            res = await fetch(url, {
                method: method,
                headers: body ? { 'Content-Type': 'application/json', 'Accept': 'application/json' } : { 'Accept': 'application/json' },
                body: body ? JSON.stringify(body) : undefined,
                cache: 'no-store'
            });
        } catch (e) {
            const offline = new Error('You appear to be offline.');
            offline.network = true;
            throw offline;
        }

        let data;
        try {
            data = JSON.parse(await res.text());
        } catch (e) {
            throw new Error(UNEXPECTED);
        }
        if (!data || typeof data !== 'object') throw new Error(UNEXPECTED);

        if (!res.ok || data.ok === false) {
            const err = new Error(data.error || 'Something went wrong.');
            err.status = res.status;
            err.fields = data.errors || null;
            throw err;
        }
        return data;
    }

    // offline queue

    function loadQueue() {
        try {
            const q = JSON.parse(localStorage.getItem(QUEUE_KEY) || '[]');
            return Array.isArray(q) ? q : [];
        } catch (e) {
            return [];
        }
    }

    function saveQueue(queue) {
        try {
            localStorage.setItem(QUEUE_KEY, JSON.stringify(queue));
            return true;
        } catch (e) {
            return false;
        }
    }

    function removeFromQueue(clientUuid) {
        return saveQueue(loadQueue().filter(function (q) { return q.payload.client_uuid !== clientUuid; }));
    }

    async function flushQueue() {
        if (flushing || !loadQueue().length) return;
        flushing = true;
        let sent = 0;
        let dropped = 0;
        try {
            for (;;) {
                const queue = loadQueue();
                if (!queue.length) break;
                const next = queue[0];
                try {
                    await request('POST', 'workouts.php', next.payload);
                    sent++;
                } catch (err) {
                    if (err.network || !err.status || err.status >= 500) break;
                    dropped++;
                }
                if (!removeFromQueue(next.payload.client_uuid)) break;
            }
        } finally {
            flushing = false;
        }
        if (sent || dropped) {
            if (sent) await loadExercises();
            await loadHistory();
            if (dropped) {
                setNotice(dropped + ' workout' + (dropped === 1 ? '' : 's') + ' saved offline could not be accepted by the server and ' + (dropped === 1 ? 'was' : 'were') + ' removed.');
            }
        }
    }

    // exercises

    function fillExerciseOptions(select, selectedId, forForm) {
        select.textContent = '';
        if (forForm) select.appendChild(el('option', { value: '', text: 'Select an exercise' }));
        MUSCLES.forEach(function (muscle) {
            const inGroup = state.exercises.filter(function (e) { return e.muscle_group === muscle; });
            if (!inGroup.length) return;
            select.appendChild(el('optgroup', { label: GW.capitalize(muscle) }, inGroup.map(function (e) {
                return el('option', { value: String(e.id), text: e.name });
            })));
        });
        if (forForm) select.appendChild(el('option', { value: 'new', text: '+ Add new exercise...' }));
        select.value = selectedId === undefined || selectedId === null ? (forForm ? '' : select.value) : String(selectedId);
    }

    async function loadExercises() {
        const select = $('exercise');
        const keep = select.value;
        try {
            const data = await request('GET', 'exercises.php');
            state.exercises = data.exercises || [];
        } catch (err) {
            fillExerciseOptions(select, '', true);
            setMessage('Could not load exercises. ' + err.message, 'error');
            return;
        }
        fillExerciseOptions(select, keep && keep !== 'new' ? keep : (keep === 'new' ? 'new' : ''), true);
        if (select.value !== keep) select.value = '';
        syncMuscleDisplay();
    }

    function syncMuscleDisplay() {
        const value = $('exercise').value;
        const display = $('muscle-display');
        const isNew = value === 'new';
        $('new-exercise').hidden = !isNew;
        if (isNew) {
            display.value = '';
            display.placeholder = 'Choose below';
            return;
        }
        const found = exerciseById(value);
        display.value = found ? GW.capitalize(found.muscle_group) : '';
        display.placeholder = 'Chosen automatically';
    }

    // log form

    function readForm() {
        const get = function (name) { return form.elements[name].value; };
        return {
            exercise: get('exercise'),
            new_exercise_name: get('new_exercise_name'),
            new_muscle_group: get('new_muscle_group'),
            date: get('date'),
            weight: get('weight'),
            unit: get('unit'),
            reps: get('reps')
        };
    }

    function clearErrors() {
        form.querySelectorAll('.invalid').forEach(function (n) { n.classList.remove('invalid'); });
        form.querySelectorAll('[data-error-for]').forEach(function (n) { n.textContent = ''; });
    }

    function showErrors(errors) {
        clearErrors();
        let first = null;
        Object.keys(errors).forEach(function (name) {
            const field = form.elements[name];
            const slot = form.querySelector('[data-error-for="' + name + '"]');
            if (field) {
                field.classList.add('invalid');
                if (!first) first = field;
            }
            if (slot) slot.textContent = errors[name];
        });
        if (first) first.focus();
    }

    function setBusy(busy) {
        const button = $('save-button');
        button.disabled = busy;
        button.textContent = busy ? 'Saving...' : 'Save workout';
    }

    function resetAfterSave(createdNew) {
        form.elements.weight.value = '';
        form.elements.reps.value = '';
        if (createdNew) {
            form.elements.new_exercise_name.value = '';
            form.elements.new_muscle_group.value = '';
        }
    }

    async function onSubmit(event) {
        event.preventDefault();
        clearErrors();
        setMessage('');

        const v = readForm();
        const errors = GW.validateWorkout(v, true);
        if (Object.keys(errors).length) {
            showErrors(errors);
            return;
        }

        const payload = {
            client_uuid: uuid(),
            exercise: v.exercise,
            new_exercise_name: v.new_exercise_name.trim(),
            new_muscle_group: v.new_muscle_group,
            date: v.date,
            weight: Number(v.weight),
            unit: v.unit,
            reps: Number(v.reps)
        };
        const createdNew = v.exercise === 'new';

        setBusy(true);
        try {
            const data = await request('POST', 'workouts.php', payload);
            setMessage('Workout saved.', 'success');
            resetAfterSave(createdNew);
            if (createdNew) {
                await loadExercises();
                $('exercise').value = String(data.item.exercise_id);
                syncMuscleDisplay();
            }
            state.page = 1;
            await loadHistory();
            flushQueue();
        } catch (err) {
            if (err.network) {
                queueOffline(payload, createdNew);
            } else {
                if (err.fields) showErrors(err.fields);
                setMessage(err.message, 'error');
            }
        } finally {
            setBusy(false);
        }
    }

    function queueOffline(payload, createdNew) {
        const known = exerciseById(payload.exercise);
        const entry = {
            payload: payload,
            exercise: createdNew ? payload.new_exercise_name : (known ? known.name : 'Exercise'),
            muscle: createdNew ? payload.new_muscle_group : (known ? known.muscle_group : '')
        };
        const queue = loadQueue();
        queue.push(entry);
        if (!saveQueue(queue)) {
            setMessage('You are offline and this browser cannot store the workout. Try again when you are back online.', 'error');
            return;
        }
        setMessage('You are offline. The workout is saved on this device and will be sent automatically.', 'success');
        resetAfterSave(createdNew);
        state.page = 1;
        renderHistory();
    }

    // filters + history

    function filterParams() {
        const params = { page: String(state.page), per_page: String(PER_PAGE), sort: $('filter-sort').value };
        const q = $('filter-search').value.trim();
        if (q) params.q = q;
        if ($('filter-muscle').value) params.muscle = $('filter-muscle').value;
        if ($('filter-from').value) params.from = $('filter-from').value;
        if ($('filter-to').value) params.to = $('filter-to').value;
        return params;
    }

    async function loadHistory() {
        const from = $('filter-from').value;
        const to = $('filter-to').value;
        if (from && to && from > to) {
            setNotice('The From date must be on or before the To date.');
            return;
        }

        const seq = ++loadSeq;
        let data;
        try {
            data = await request('GET', 'workouts.php', null, filterParams());
        } catch (err) {
            if (seq !== loadSeq) return;
            state.items = [];
            state.pages = 1;
            state.loadError = err.message;
            setNotice(err.message);
            renderHistory();
            return;
        }
        if (seq !== loadSeq) return;

        state.items = data.items;
        state.page = data.page;
        state.pages = data.pages;
        state.loadError = '';
        setNotice('');
        renderStats(data.stats);
        renderHistory();
        $('last-updated').textContent = 'Last updated: ' + new Date().toLocaleTimeString('en-PH', {
            timeZone: 'Asia/Manila', hour: 'numeric', minute: '2-digit'
        });
    }

    function renderStats(stats) {
        $('days-trained').textContent = String((stats && stats.days_trained) || 0);
        const list = $('pr-list');
        list.textContent = '';
        const records = (stats && stats.records) || [];
        if (!records.length) {
            list.appendChild(el('li', { class: 'muted', text: 'No records yet. Log a lift to set one.' }));
            return;
        }
        records.forEach(function (r) {
            list.appendChild(el('li', {
                text: r.exercise + ': ' + GW.formatWeight(r.weight) + ' ' + r.unit + ' × ' + r.reps
            }));
        });
    }

    function cell(col, content) {
        const td = el('td', { dataset: { col: col } });
        if (content && content.nodeType) td.appendChild(content);
        else td.textContent = content === undefined || content === null ? '' : String(content);
        return td;
    }

    function actionButton(action, label) {
        return el('button', { type: 'button', text: label, dataset: { action: action } });
    }

    function itemRow(item) {
        const tr = el('tr', { class: item.is_pr ? 'pr-row' : '', dataset: { id: String(item.id) } });
        const status = item.is_pr
            ? el('span', { class: 'status pr', text: 'Personal record' })
            : el('span', { class: 'status', text: 'Saved' });
        tr.appendChild(cell('date', fmtDate(item.date)));
        tr.appendChild(cell('exercise', item.exercise));
        tr.appendChild(cell('muscle', GW.capitalize(item.muscle_group)));
        tr.appendChild(cell('weight', GW.formatWeight(item.weight)));
        tr.appendChild(cell('reps', item.reps));
        tr.appendChild(cell('unit', item.unit));
        tr.appendChild(cell('status', status));
        const actions = cell('actions');
        actions.appendChild(actionButton('edit', 'Edit'));
        actions.appendChild(actionButton('delete', 'Delete'));
        tr.appendChild(actions);
        return tr;
    }

    function editRow(item) {
        const tr = el('tr', { dataset: { id: String(item.id), editing: '1' } });

        const date = el('input', { type: 'date', name: 'date', value: item.date, max: GW.todayManila(), 'aria-label': 'Date' });
        const exercise = el('select', { name: 'exercise', 'aria-label': 'Exercise' });
        fillExerciseOptions(exercise, item.exercise_id, false);
        const muscle = el('span', { text: GW.capitalize(item.muscle_group) });
        const weight = el('input', { type: 'number', name: 'weight', step: '0.01', min: '0', value: String(item.weight), 'aria-label': 'Weight' });
        const reps = el('input', { type: 'number', name: 'reps', step: '1', min: '1', value: String(item.reps), 'aria-label': 'Reps' });
        const unit = el('select', { name: 'unit', 'aria-label': 'Unit' }, [
            el('option', { value: 'kg', text: 'kg' }),
            el('option', { value: 'lb', text: 'lb' })
        ]);
        unit.value = item.unit;

        exercise.addEventListener('change', function () {
            const found = exerciseById(exercise.value);
            muscle.textContent = found ? GW.capitalize(found.muscle_group) : '';
        });

        tr.appendChild(cell('date', date));
        tr.appendChild(cell('exercise', exercise));
        tr.appendChild(cell('muscle', muscle));
        tr.appendChild(cell('weight', weight));
        tr.appendChild(cell('reps', reps));
        tr.appendChild(cell('unit', unit));
        tr.appendChild(cell('status', el('span', { class: 'status', text: 'Editing' })));
        const actions = cell('actions');
        actions.appendChild(actionButton('save', 'Save'));
        actions.appendChild(actionButton('cancel', 'Cancel'));
        tr.appendChild(actions);
        return tr;
    }

    function pendingRow(entry) {
        const p = entry.payload;
        const tr = el('tr', { class: 'pending-row', dataset: { uuid: p.client_uuid } });
        tr.appendChild(cell('date', fmtDate(p.date)));
        tr.appendChild(cell('exercise', entry.exercise));
        tr.appendChild(cell('muscle', GW.capitalize(entry.muscle)));
        tr.appendChild(cell('weight', GW.formatWeight(p.weight)));
        tr.appendChild(cell('reps', p.reps));
        tr.appendChild(cell('unit', p.unit));
        tr.appendChild(cell('status', el('span', { class: 'status pending', text: 'Waiting to send' })));
        const actions = cell('actions');
        actions.appendChild(actionButton('discard', 'Discard'));
        tr.appendChild(actions);
        return tr;
    }

    function renderHistory() {
        const body = $('history-body');
        body.textContent = '';

        const queued = state.page === 1 ? loadQueue() : [];
        queued.slice().reverse().forEach(function (entry) { body.appendChild(pendingRow(entry)); });
        state.items.forEach(function (item) {
            body.appendChild(String(item.id) === String(state.editingId) ? editRow(item) : itemRow(item));
        });

        const hasRows = body.children.length > 0;
        $('history-table-wrap').hidden = !hasRows;
        $('history-empty').hidden = hasRows || !!state.loadError;

        $('pagination').hidden = state.pages <= 1;
        $('page-info').textContent = 'Page ' + state.page + ' of ' + state.pages;
        $('page-prev').disabled = state.page <= 1;
        $('page-next').disabled = state.page >= state.pages;
    }

    async function saveEdit(tr, id) {
        const get = function (name) { return tr.querySelector('[name="' + name + '"]'); };
        const v = {
            exercise: get('exercise').value,
            date: get('date').value,
            weight: get('weight').value,
            unit: get('unit').value,
            reps: get('reps').value
        };

        tr.querySelectorAll('.invalid').forEach(function (n) { n.classList.remove('invalid'); });
        const errors = GW.validateWorkout(v, false);
        const names = Object.keys(errors);
        if (names.length) {
            names.forEach(function (n) { if (get(n)) get(n).classList.add('invalid'); });
            setNotice(errors[names[0]]);
            return;
        }

        setNotice('');
        try {
            await request('PUT', 'workouts.php', {
                exercise: v.exercise, date: v.date, weight: Number(v.weight), unit: v.unit, reps: Number(v.reps)
            }, { id: id });
            state.editingId = null;
            await loadHistory();
        } catch (err) {
            if (err.fields) {
                Object.keys(err.fields).forEach(function (n) { if (get(n)) get(n).classList.add('invalid'); });
            }
            setNotice(err.message);
        }
    }

    async function deleteItem(id) {
        if (!window.confirm('Delete this workout? This cannot be undone.')) return;
        try {
            await request('DELETE', 'workouts.php', null, { id: id });
            if (String(state.editingId) === String(id)) state.editingId = null;
            await loadHistory();
        } catch (err) {
            setNotice(err.message);
        }
    }

    function onTableClick(event) {
        const button = event.target.closest('button[data-action]');
        if (!button) return;
        const tr = button.closest('tr');
        const action = button.dataset.action;

        if (action === 'discard') {
            removeFromQueue(tr.dataset.uuid);
            renderHistory();
        } else if (action === 'edit') {
            state.editingId = tr.dataset.id;
            setNotice('');
            renderHistory();
        } else if (action === 'cancel') {
            state.editingId = null;
            setNotice('');
            renderHistory();
        } else if (action === 'save') {
            saveEdit(tr, tr.dataset.id);
        } else if (action === 'delete') {
            deleteItem(tr.dataset.id);
        }
    }

    // start up

    function debounce(fn, wait) {
        let timer = null;
        return function () {
            clearTimeout(timer);
            timer = setTimeout(fn, wait);
        };
    }

    function refilter() {
        state.page = 1;
        state.editingId = null;
        loadHistory();
    }

    function init() {
        // --- Added Global Exception Handlers ---
        window.addEventListener('unhandledrejection', function (event) {
            console.error('Unhandled Promise Rejection:', event.reason);
            setMessage('An unexpected error occurred. Please try again.', 'error');
        });

        window.addEventListener('error', function (event) {
            console.error('Runtime Error:', event.message);
        });
        // ---------------------------------------

        const today = GW.todayManila();
        form.elements.date.value = today;
        form.elements.date.max = today;

        form.addEventListener('submit', onSubmit);
        form.addEventListener('input', function (event) {
            const field = event.target;
            field.classList.remove('invalid');
            const slot = form.querySelector('[data-error-for="' + field.name + '"]');
            if (slot) slot.textContent = '';
        });
        $('exercise').addEventListener('change', syncMuscleDisplay);

        $('filter-search').addEventListener('input', debounce(refilter, 250));
        ['filter-muscle', 'filter-from', 'filter-to', 'filter-sort'].forEach(function (id) {
            $(id).addEventListener('change', refilter);
        });

        $('history-body').addEventListener('click', onTableClick);
        $('page-prev').addEventListener('click', function () {
            if (state.page > 1) { state.page--; state.editingId = null; loadHistory(); }
        });
        $('page-next').addEventListener('click', function () {
            if (state.page < state.pages) { state.page++; state.editingId = null; loadHistory(); }
        });

        window.addEventListener('online', flushQueue);

        fillExerciseOptions($('exercise'), '', true);
        loadExercises();
        loadHistory().then(flushQueue);
    }

    init();
})();