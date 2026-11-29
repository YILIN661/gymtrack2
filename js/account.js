/* Header account button, shared by every page.
   Logged out: a "Log in" link. Logged in: the user's photo (or initials)
   and first name, linking to profile.html (members) or admin.html (admins).
   Who is logged in comes from the server session (API/api-auth.php?action=me).
   The last answer is kept in localStorage only so the header can paint at once
   and the installed app still opens offline. The server stays the real check.

   Also:
   - adds class "signed-in" to <html> for members; the stylesheet hides
     [data-members-only] links (e.g. Workout) until then
   - [data-login-href] links point there while logged out
   - <html data-requires-login> pages are for members: logged-out visitors go to
     login.html and admins go to admin.html. The page stays hidden until the
     server has answered. */
     (function () {
        'use strict';
    
        var AUTH_API = 'API/api-auth.php';
        var CACHE = 'if_account_cache';
    
        var root = document.documentElement;
        var requiresLogin = root.hasAttribute('data-requires-login');
        var user = readCache();     // { id (gym ID), name, email, branch, role, avatar } or null
        var domReady = false;
        var why = '';               // why the session ended: 'expired', 'disabled' or ''
    
        // keep a protected page hidden until the server has said who is logged in
        if (requiresLogin) root.style.visibility = 'hidden';
    
        /* ---------- the last known user ---------- */
    
        function readCache() {
            try { return JSON.parse(localStorage.getItem(CACHE)) || null; } catch (e) { return null; }
        }
    
        function writeCache(value) {
            try {
                if (value) localStorage.setItem(CACHE, JSON.stringify(value));
                else localStorage.removeItem(CACHE);
            } catch (e) { /* ignore */ }
        }
    
        // the signed-in user, or null. Same shape as before: { id, member }
        function current() {
            return user ? { id: user.id, member: user } : null;
        }
    
        function isMember() { return Boolean(user) && user.role === 'member'; }
    
        /* ---------- helpers ---------- */
    
        function initials(name) {
            var parts = String(name || '').trim().split(/\s+/).filter(Boolean);
            if (!parts.length) return '?';
            return (parts[0].charAt(0) + (parts.length > 1 ? parts[parts.length - 1].charAt(0) : '')).toUpperCase();
        }
    
        function paintAvatar(node, member) {
            node.textContent = '';
            if (member.avatar) {
                var img = document.createElement('img');
                img.src = member.avatar;
                img.alt = '';
                node.appendChild(img);
            } else {
                node.textContent = initials(member.name);
            }
        }
    
        /* ---------- the server ---------- */
    
        // Asks the server who is logged in. Network trouble keeps the last known user.
        function load() {
            return fetch(AUTH_API + '?action=me', { credentials: 'same-origin' })
                .then(function (res) { return res.json(); })
                .then(function (json) {
                    if (json && json.success) {
                        user = json.data;
                        why = '';
                    } else {
                        user = null;           // not logged in, or the session ended
                        why = (json && json.data && json.data.session) || '';
                    }
                    writeCache(user);
                })
                .catch(function () {
                    user = readCache();        // offline: use what we knew
                });
        }
    
        function logOut() {
            user = null;
            writeCache(null);
            render();
        }
    
        /* ---------- header ---------- */
    
        function render() {
            root.classList.toggle('signed-in', isMember());
    
            document.querySelectorAll('[data-login-href]').forEach(function (link) {
                if (!link.dataset.hrefIn) link.dataset.hrefIn = link.getAttribute('href');
                link.setAttribute('href', user ? link.dataset.hrefIn : link.dataset.loginHref);
            });
    
            var slot = document.getElementById('account');
            if (!slot) return;
            slot.textContent = '';
    
            if (!user) {
                var login = document.createElement('a');
                login.className = 'account-login';
                login.href = 'login.html';
                login.textContent = 'Log in';
                slot.appendChild(login);
                return;
            }
    
            var chip = document.createElement('a');
            chip.className = 'account-chip';
            chip.href = user.role === 'admin' ? 'admin.html' : 'profile.html';
            chip.setAttribute('aria-label', user.role === 'admin' ? 'Admin dashboard' : 'Your profile');
            var avatar = document.createElement('span');
            avatar.className = 'avatar';
            paintAvatar(avatar, user);
            var name = document.createElement('span');
            name.className = 'account-name';
            name.textContent = String(user.name || '').trim().split(/\s+/)[0];
            chip.append(avatar, name);
            slot.appendChild(chip);
        }
    
        // protected pages: members only
        function guard() {
            if (!requiresLogin) return;
            if (!user) {
                location.replace('login.html' + (why === 'expired' ? '?expired=1' : why === 'disabled' ? '?disabled=1' : ''));
                return;
            }
            if (user.role === 'admin') { location.replace('admin.html'); return; }
            root.style.visibility = '';
        }
    
        // re-ask the server, then redraw (profile.js calls this after the photo changes)
        function refresh() {
            return load().then(function () { if (domReady) render(); guard(); });
        }
    
        window.addEventListener('storage', function (event) {   // another tab logged in/out or changed the photo
            if (event.key !== CACHE) return;
            user = readCache();
            render();
        });
    
        window.IFAccount = { current: current, initials: initials, paintAvatar: paintAvatar, refresh: refresh, logOut: logOut };
    
        /* ---------- start ---------- */
    
        root.classList.toggle('signed-in', isMember());   // from the last known user, so nothing flashes
    
        function ready() { domReady = true; render(); }
        if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', ready);
        else ready();
    
        refresh();
    })();