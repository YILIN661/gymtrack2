(function () {
    'use strict';

    let running = false;

    function apiUrl(action) {
        const url = new URL('API/api-member.php', window.location.href);
        url.searchParams.set('action', action);
        return url;
    }

    async function request(action, body) {
        let response;
        try {
            response = await fetch(apiUrl(action), body === undefined ? undefined : {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(body),
            });
        } catch (err) {
            return { offline: true, success: false, message: 'No connection to the server.' };
        }
        try {
            const json = await response.json();
            json.status = response.status;
            return json;
        } catch (err) {
            return { success: false, status: response.status, message: 'Unexpected reply from the server.' };
        }
    }

    function payload(record) {
        const { queued_at, ...rest } = record;
        return rest;
    }

    async function useExistingExercise(record) {
        const list = await request('exercises');
        if (!list.success) return false;
        const wanted = String(record.new_exercise_name || '').trim().toLowerCase();
        const found = list.data.exercises.find((e) => e.name.toLowerCase() === wanted);
        if (!found) return false;
        record.exercise = String(found.id);
        record.new_exercise_name = '';
        record.new_muscle_group = '';
        return true;
    }

    async function run() {
        const summary = { synced: 0, failed: [], remaining: 0, offline: false, skipped: false, loggedOut: false };
        if (running) { summary.skipped = true; return summary; }
        if (!navigator.onLine) { summary.offline = true; return summary; }

        running = true;
        try {
            let records;
            try { records = await GymDB.allPending(); } catch (e) { return summary; }

            for (const record of records) {
                let result = await request('create', payload(record));

                if (result.status === 422 && result.data && result.data.errors
                        && result.data.errors.new_exercise_name && record.exercise === 'new') {
                    if (await useExistingExercise(record)) {
                        result = await request('create', payload(record));
                    }
                }

                if (result.offline) { summary.offline = true; break; }
                // Session ended while offline (or wrong account type): keep every workout queued
                // and stop. They are sent after the person logs in again.
                if (result.status === 401 || result.status === 403) { summary.loggedOut = true; break; }
                if (!result.success && (!result.status || result.status >= 500)) break;

                if (result.success) {
                    await GymDB.removePending(record.client_uuid);
                    summary.synced++;
                } else {
                    await GymDB.removePending(record.client_uuid);
                    const errors = result.data && result.data.errors;
                    summary.failed.push({
                        record,
                        message: errors ? Object.values(errors)[0] : result.message,
                    });
                }
            }
            try { summary.remaining = await GymDB.countPending(); } catch (e) {}
        } finally {
            running = false;
        }

        if (window.GymPWA) {
            GymPWA.refreshStatus();
            if (summary.synced > 0) {
                GymPWA.notify('GymTrack', summary.synced + (summary.synced === 1
                    ? ' offline workout was synced.' : ' offline workouts were synced.'));
            }
        }
        if (summary.synced > 0 || summary.failed.length > 0) {
            window.dispatchEvent(new CustomEvent('gymtrack:synced', { detail: summary }));
        }
        return summary;
    }

    window.addEventListener('online', run);
    window.addEventListener('load', run);
    setInterval(async () => {
        if (!navigator.onLine) return;
        try { if (await GymDB.countPending() > 0) run(); } catch (e) {}
    }, 30000);

    window.GymSync = { run };
})();