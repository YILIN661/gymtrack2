(function () {
    'use strict';

    function capitalize(text) {
        const s = String(text == null ? '' : text);
        return s.charAt(0).toUpperCase() + s.slice(1);
    }

    function formatWeight(weight) {
        return String(Number(Number(weight).toFixed(2)));
    }

    function todayManila() {
        return new Date().toLocaleDateString('en-CA', { timeZone: 'Asia/Manila' });
    }

    function isRealDate(value) {
        if (!/^\d{4}-\d{2}-\d{2}$/.test(value)) return false;
        const parts = value.split('-').map(Number);
        const d = new Date(parts[0], parts[1] - 1, parts[2]);
        return d.getFullYear() === parts[0] && d.getMonth() === parts[1] - 1 && d.getDate() === parts[2];
    }

    // Returns an object of { fieldName: message }. An empty object means the values are valid.
    function validateWorkout(values, allowNew) {
        const errors = {};

        if (allowNew && values.exercise === 'new') {
            const name = String(values.new_exercise_name || '').trim();
            if (name === '') errors.new_exercise_name = 'Enter an exercise name.';
            else if (name.length > 80) errors.new_exercise_name = 'Name must be 80 characters or fewer.';
            if (!values.new_muscle_group) errors.new_muscle_group = 'Choose a muscle group.';
        } else if (!values.exercise) {
            errors.exercise = 'Choose an exercise.';
        }

        const date = String(values.date || '').trim();
        if (date === '') errors.date = 'Choose a date.';
        else if (!isRealDate(date)) errors.date = 'Enter a valid date.';
        else if (date > todayManila()) errors.date = 'The date cannot be in the future.';

        const weightVal = values.weight;
        const weight = Number(weightVal);
        const maxWeight = window.GymUtil && window.GymUtil.maxWeightFor 
            ? window.GymUtil.maxWeightFor(values.unit) 
            : 400;

        if (weightVal === '' || Number.isNaN(weight)) {
            errors.weight = 'Enter a weight.';
        } else if (weight <= 0) {
            errors.weight = 'Weight must be above zero.';
        } else if (weight > maxWeight) {
            errors.weight = `Weight cannot be more than ${maxWeight} ${values.unit}.`;
        }

        const reps = Number(values.reps);
        if (values.reps === '' || !Number.isInteger(reps)) errors.reps = 'Enter the number of reps.';
        else if (reps < 1) errors.reps = 'Reps must be above zero.';
        else if (reps > 1000) errors.reps = 'Reps is too large.';

        return errors;
    }

    window.GymWorkouts = {
        capitalize,
        formatWeight,
        todayManila,
        isRealDate,
        validateWorkout
    };
})();