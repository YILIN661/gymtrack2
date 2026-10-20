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