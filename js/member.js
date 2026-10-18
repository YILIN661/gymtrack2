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

    function todayPH() {
        return new Date().toLocaleDateString('en-CA', { timeZone: 'Asia/Manila' });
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

    const state = {
        exercises: [],
        exerciseById: new Map(),
        muscleGroups: [],
        rows: new Map(),     
        page: 1,
        perPage: 10,
        historyRequest: 0, 
    };


})();