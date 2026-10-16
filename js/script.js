"use strict";

// Shared by every part: the el() helper and sample text.
const LOREM = "Lorem ipsum dolor sit amet, consectetur adipiscing elit, sed do eiusmod tempor incididunt ut labore et dolore magna aliqua.";

// DOM helper: el("div", {class: "x", onclick: fn}, child, "text")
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

"use strict";

// Part 1: stats bar and Why Choose Us.
const stats = [
    ["Years of Service", "5+"],
    ["Certified Trainers", "10+"],
    ["Happy Members", "786+"],
    ["Customer Satisfaction", "95%"]
];

const benefits = [
    ["Improved Physical Health", "Regular exercise can lead to enhanced cardiovascular health, stronger muscles and bones, improved flexibility, and increased endurance."],
    ["Enhanced Mental Health", "Exercise releases endorphins, often referred to as the 'feel-good' hormones, which can elevate mood and reduce feelings of stress."],
    ["Increased Energy Levels", "Regular physical activity improves blood circulation and oxygen delivery to the body, resulting in increased energy levels and reduced fatigue."]
];

function renderStats() {
    document.getElementById("stats").replaceChildren(...stats.map(([label, value]) =>
        el("div", { class: "stat" }, el("span", {}, label), el("strong", {}, value))));
}

function renderBenefits() {
    document.getElementById("benefits").replaceChildren(...benefits.map(([title, text]) =>
        el("div", { class: "benefit" },
            el("span", { class: "benefit-icon" }, "✓"),
            el("div", {}, el("h3", {}, title), el("p", {}, text)))));
}

renderStats();
renderBenefits();
"use strict";

// Part 2: pricing plans and the Monthly/Yearly toggle.
const plans = [
    { name: "Beginner Plan", monthly: 1000, features: 4, dark: false },
    { name: "Premium Plan", monthly: 3000, features: 5, dark: true },
    { name: "Student Plan", monthly: 500, features: 6, dark: false }
];

let billing = "Monthly";

// Yearly price is an assumption: 10 months for the price of 12.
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

renderToggle();
renderPlans();
"use strict";

// Part 3: reviews and the review carousel.
const reviews = [
    ["Sadun Dilshan", 5],
    ["Chamith Kavinda", 5],
    ["Kerry Rohan", 5]
];

function renderReviews() {
    document.getElementById("review-track").replaceChildren(...reviews.map(([name, stars]) =>
        el("article", { class: "review" },
            el("h3", {}, name),
            el("p", { class: "stars", ariaLabel: stars + " out of 5 stars" }, "★".repeat(stars)),
            el("p", {}, LOREM + " Ut enim ad minim veniam, quis nostrud exercitation ullamco laboris."))));
}

function setupCarousel() {
    const track = document.getElementById("review-track");
    const step = () => track.firstElementChild.offsetWidth + 24;
    document.getElementById("prev").addEventListener("click", () => track.scrollBy({ left: -step(), behavior: "smooth" }));
    document.getElementById("next").addEventListener("click", () => track.scrollBy({ left: step(), behavior: "smooth" }));
}

renderReviews();
setupCarousel();
