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
