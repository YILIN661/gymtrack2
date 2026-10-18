(() => {

    'use strict';

    const $ = (id) => document.getElementById(id);

    function el(tag, text, className) {
        const node = document.createElement(tag);
        if (text !== undefined) node.textContent = text;
        if (className) node.className = className;
        return node;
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


})();