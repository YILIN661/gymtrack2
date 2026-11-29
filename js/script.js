(function () {
    'use strict';

    var MUSCLE_GROUPS = ['chest', 'back', 'legs', 'shoulders', 'arms', 'core'];
    var UNITS = ['kg', 'lb'];
    var MAX_WEIGHT_KG = 500; 
    var LB_PER_KG = 2.20462262185;
    var SORTS = {
        newest: 'Newest first',
        oldest: 'Oldest first',
        heaviest: 'Heaviest first',
        exercise: 'Exercise A-Z'
    };

    var STARTER_EXERCISES = [
        { id: 1,  name: 'Bench Press',             muscle_group: 'chest',     description: 'Barbell press on a flat bench. Builds chest, front shoulders, and triceps.' },
        { id: 2,  name: 'Incline Dumbbell Press',  muscle_group: 'chest',     description: 'Press dumbbells on an incline bench to target the upper chest.' },
        { id: 3,  name: 'Push-up',                 muscle_group: 'chest',     description: 'Bodyweight press. Keep a straight line from head to heels.' },
        { id: 4,  name: 'Deadlift',                muscle_group: 'back',      description: 'Lift a bar from the floor by driving through the legs and bracing the back.' },
        { id: 5,  name: 'Lat Pulldown',            muscle_group: 'back',      description: 'Pull a cable bar to the chest to train the lats and upper back.' },
        { id: 6,  name: 'Barbell Row',             muscle_group: 'back',      description: 'Hinge forward and row a barbell to the waist for mid-back thickness.' },
        { id: 7,  name: 'Squat',                   muscle_group: 'legs',      description: 'Sit back and down with a bar on the shoulders, then stand up.' },
        { id: 8,  name: 'Leg Press',               muscle_group: 'legs',      description: 'Press the sled with the legs. Keep the lower back against the pad.' },
        { id: 9,  name: 'Lunges',                  muscle_group: 'legs',      description: 'Step forward and lower the back knee. Trains quads and glutes.' },
        { id: 10, name: 'Overhead Press',          muscle_group: 'shoulders', description: 'Press a bar from the shoulders to overhead. Stand tall and brace.' },
        { id: 11, name: 'Lateral Raise',           muscle_group: 'shoulders', description: 'Raise dumbbells out to the sides to hit the side delts.' },
        { id: 12, name: 'Bicep Curl',              muscle_group: 'arms',      description: 'Curl the weight up without swinging. Squeeze at the top.' },
        { id: 13, name: 'Tricep Pushdown',         muscle_group: 'arms',      description: 'Push a cable down until the elbows are straight. Keep elbows tucked.' },
        { id: 14, name: 'Plank',                   muscle_group: 'core',      description: 'Hold a straight-body position on forearms or hands. Brace the core.' },
        { id: 15, name: 'Crunch',                  muscle_group: 'core',      description: 'Curl the ribs toward the hips. Short range, controlled reps.' }
    ];

    function exerciseInfo(name) {
        var key = nameKey(name);
        for (var i = 0; i < STARTER_EXERCISES.length; i++) {
            if (nameKey(STARTER_EXERCISES[i].name) === key) return STARTER_EXERCISES[i].description;
        }
        return '';
    }

    var KEYS = {
        exercises: 'gymtrack.exercises',
        logs: 'gymtrack.logs',
        checkins: 'gymtrack.checkins',
        member: 'gymtrack.memberId'
    };

    var memoryStore = {};
    function read(key, fallback) {
        try {
            var raw = localStorage.getItem(key);
            return raw === null ? fallback : JSON.parse(raw);
        } catch (e) {
            return key in memoryStore ? JSON.parse(memoryStore[key]) : fallback;
        }
    }

    function write(key, value) {
        var raw = JSON.stringify(value);
        memoryStore[key] = raw;
        try { localStorage.setItem(key, raw); } catch (e) {

        }
    }

    function uid(prefix) {
        return prefix + '_' + Date.now().toString(36) + Math.random().toString(36).slice(2, 7);
    }
  
    function normName(name) {
        return String(name == null ? '' : name).trim().replace(/\s+/g, ' ');
    }

    function nameKey(name) {
        return normName(name).toLowerCase();
    }

    function pad(n) { return n < 10 ? '0' + n : '' + n; }

    function todayStr() {
        var d = new Date();
        return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate());
    }

    function isValidDate(s) {
        if (typeof s !== 'string' || !/^\d{4}-\d{2}-\d{2}$/.test(s)) return false;
        var p = s.split('-').map(Number);
        var d = new Date(p[0], p[1] - 1, p[2]);
        return d.getFullYear() === p[0] && d.getMonth() === p[1] - 1 && d.getDate() === p[2];
    }

    function toKg(weight, unit) {
        return unit === 'lb' ? weight / LB_PER_KG : weight;
    }

    function maxWeightFor(unit) {
        return unit === 'lb' ? round(MAX_WEIGHT_KG * LB_PER_KG, 1) : MAX_WEIGHT_KG;
        }
        
    function round(n, dp) {
        var f = Math.pow(10, dp);
        return Math.round(n * f) / f;
    }

    function fail(message) {
        return { ok: false, error: message };
    }

    function ok(extra) {
        var r = { ok: true };
        for (var k in extra) r[k] = extra[k];
        return r;
    }

    function formatWeight(weight) {
        const n = Number(weight);
        return Number.isInteger(n) ? String(n) : String(parseFloat(n.toFixed(2)));
    }

    function capitalize(text) {
        const s = String(text == null ? '' : text);
        return s.charAt(0).toUpperCase() + s.slice(1);
    }

    window.GymUtil = {
        MUSCLE_GROUPS: MUSCLE_GROUPS,
        UNITS: UNITS,
        SORTS: SORTS,
        MAX_WEIGHT_KG: MAX_WEIGHT_KG,
        STARTER_EXERCISES: STARTER_EXERCISES,
        normName: normName,
        nameKey: nameKey,
        exerciseInfo: exerciseInfo,
        todayStr: todayStr,
        isValidDate: isValidDate,
        toKg: toKg,
        maxWeightFor: maxWeightFor,
        round: round,
        fail: fail,
        ok: ok,
        formatWeight: formatWeight,
        capitalize: capitalize
    };
})();

"use strict";

const LOREM = "Lorem ipsum dolor sit amet, consectetur adipiscing elit, sed do eiusmod tempor incididunt ut labore et dolore magna aliqua.";

function el(tag, props = {}, ...kids) {
    const node = document.createElement(tag);
    for (const [key, value] of Object.entries(props)) {
        if (key.startsWith("on")) node.addEventListener(key.slice(2), value);
        else if (key === "class") node.className = value;
        else node[key] = value;
    }
    kids.flat().forEach(k => node.append(k instanceof Node ? k : document.createTextNode(k)));
    return node;
}

// Part 1: Why Choose Us

const benefits = [
    ["Improved Physical Health", "Regular exercise can lead to enhanced cardiovascular health, stronger muscles and bones, improved flexibility, and increased endurance."],
    ["Enhanced Mental Health", "Exercise releases endorphins, often referred to as the 'feel-good' hormones, which can elevate mood and reduce feelings of stress."],
    ["Increased Energy Levels", "Regular physical activity improves blood circulation and oxygen delivery to the body, resulting in increased energy levels and reduced fatigue."]
];

function renderBenefits() {
    if (!document.getElementById("benefits")) return;   // only index.html has this section
    document.getElementById("benefits").replaceChildren(...benefits.map(([title, text]) =>
        el("div", { class: "benefit" },
            el("span", { class: "benefit-icon" }, "✓"),
            el("div", {}, el("h3", {}, title), el("p", {}, text)))));
}
/*
// Part 2: Pricing plans and the Monthly/Yearly toggle
const plans = [
    { name: "Beginner Plan", monthly: 1000, features: 4, dark: false },
    { name: "Premium Plan", monthly: 3000, features: 5, dark: true },
    { name: "Student Plan", monthly: 500, features: 6, dark: false }
];

let billing = "Monthly";

function renderPlans() {
    const yearly = billing === "Yearly";
    document.getElementById("plans").replaceChildren(...plans.map(plan => {
        const price = yearly ? plan.monthly * 10 : plan.monthly;
        const features = Array.from({ length: plan.features }, () => el("li", {}, "Lorem ipsum dolor sit amet,"));
        return el("article", { class: "plan" + (plan.dark ? " dark" : "") },
            el("div", {},
                el("p", { class: "plan-name" }, plan.name),
                el("p", { class: "price" }, "Php." + price.toLocaleString("en-US"), el("small", {}, yearly ? " / Year" : " / Month")),
                el("p", { class: "plan-desc" }, LOREM),
                el("ul", {}, features)),
            el("button", { class: "btn plan-btn" }, "Choose Plan"));
    }));
}

function renderToggle() {
    document.getElementById("billing-toggle").replaceChildren(...["Monthly", "Yearly"].map(name =>
        el("button", {
            class: name === billing ? "on" : "",
            onclick: () => { billing = name; renderToggle(); renderPlans(); }
        }, name)));
}
*/
// Part 3: Reviews and the review carousel
const reviews = [
    ["Sadun Dilshan", 5],
    ["Chamith Kavinda", 5],
    ["Kerry Rohan", 5]
];

function renderReviews() {
    if (!document.getElementById("review-track")) return;   // only index.html has this section
    document.getElementById("review-track").replaceChildren(...reviews.map(([name, stars]) =>
        el("article", { class: "review" },
            el("h3", {}, name),
            el("p", { class: "stars", ariaLabel: stars + " out of 5 stars" }, "★".repeat(stars)),
            el("p", {}, LOREM + " Ut enim ad minim veniam, quis nostrud exercitation ullamco laboris."))));
}

function setupCarousel() {
    const track = document.getElementById("review-track");
    if (!track) return;   // only index.html has the reviews carousel
    const step = () => track.firstElementChild.offsetWidth + 24;
    document.getElementById("prev").addEventListener("click", () => track.scrollBy({ left: -step(), behavior: "smooth" }));
    document.getElementById("next").addEventListener("click", () => track.scrollBy({ left: step(), behavior: "smooth" }));
}

renderBenefits();
renderReviews();
setupCarousel();