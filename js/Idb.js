(function () {
    'use strict';

    const DB_NAME = 'gymtrack';
    const DB_VERSION = 1;
    let dbPromise = null;

    function open() {
        if (dbPromise) return dbPromise;
        dbPromise = new Promise((resolve, reject) => {
            if (!('indexedDB' in window)) {
                reject(new Error('IndexedDB is not supported.'));
                return;
            }
            const request = indexedDB.open(DB_NAME, DB_VERSION);
            request.onupgradeneeded = () => {
                const db = request.result;
                if (!db.objectStoreNames.contains('pending')) {
                    db.createObjectStore('pending', { keyPath: 'client_uuid' });
                }
                if (!db.objectStoreNames.contains('cache')) {
                    db.createObjectStore('cache', { keyPath: 'key' });
                }
            };
            request.onsuccess = () => resolve(request.result);
            request.onerror = () => reject(request.error);
        });
        return dbPromise;
    }

    function run(storeName, mode, makeRequest) {
        return open().then((db) => new Promise((resolve, reject) => {
            const tx = db.transaction(storeName, mode);
            const req = makeRequest(tx.objectStore(storeName));
            let result;
            req.onsuccess = () => { result = req.result; };
            tx.oncomplete = () => resolve(result);
            tx.onerror = () => reject(tx.error);
            tx.onabort = () => reject(tx.error);
        }));
    }

    window.GymDB = {
        addPending(record) {
            return run('pending', 'readwrite', (s) => s.put(record));
        },
        allPending() {
            return run('pending', 'readonly', (s) => s.getAll())
                .then((rows) => (rows || []).sort((a, b) => a.queued_at - b.queued_at));
        },
        removePending(uuid) {
            return run('pending', 'readwrite', (s) => s.delete(uuid));
        },
        updatePending(record) {
            return run('pending', 'readwrite', (s) => s.put(record));
        },
        countPending() {
            return run('pending', 'readonly', (s) => s.count());
        },

        setCache(key, value) {
            return run('cache', 'readwrite', (s) => s.put({ key, value, saved_at: Date.now() }));
        },
        getCache(key) {
            return run('cache', 'readonly', (s) => s.get(key)).then((r) => r || null);
        },
    };
})();