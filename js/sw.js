'use strict';

const CACHE_VERSION = 'gymtrack-v1';
const BASE = self.registration.scope;

const PRECACHE = [
    './',
    'index.html',
    'member.html',
    'offline.html',
    'manifest.json',
    'css/style.css',
    'js/idb.js',
    'js/pwa.js',
    'js/sync.js',
    'js/member.js',
    'js/script.js',
    'js/Workouts.js',
    'icons/icon-192.png',
    'icons/icon-512.png',
    'images/frontpageimage.png',
    'images/gym-1.png',
    'images/gym-2.png',
    'images/gym-3.png',
    'images/coach-1.png',
    'images/coach-2.png',
    'images/coache-2.webp',
].map((path) => new URL(path, BASE).href);