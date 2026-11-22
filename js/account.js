/* Header account button, shared by every page.
   Logged out: a "Log in" link. Logged in: the member's photo (or initials)
   and first name, linking to profile.html. Reads the session written by the
   login page ('if_auth_session' in localStorage or sessionStorage).

   Also:
   - adds class "signed-in" to <html>; the stylesheet hides [data-members-only]
     links (e.g. Workout) until then
   - [data-login-href] links point there while logged out
   - <html data-requires-login> pages send logged-out visitors to login.html */
(function () {
    'use strict';

    var MEMBERS = 'if_auth_members';
    var SESSION = 'if_auth_session';

    function readJSON(storage, key, fallback) {
        try { return JSON.parse(storage.getItem(key)) || fallback; } catch (e) { return fallback; }
    }

    // the signed-in member, or null (a session for an account that no longer exists counts as logged out)
    function current() {
        var session = readJSON(localStorage, SESSION, null) || readJSON(sessionStorage, SESSION, null);
        var members = readJSON(localStorage, MEMBERS, {});
        if (!session || !session.id || !Object.prototype.hasOwnProperty.call(members, session.id)) return null;
        return { id: session.id, member: members[session.id] };
    }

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

    function logOut() {
        try { localStorage.removeItem(SESSION); } catch (e) { /* ignore */ }
        try { sessionStorage.removeItem(SESSION); } catch (e) { /* ignore */ }
        render();
    }

    function render() {
        var me = current();
        document.documentElement.classList.toggle('signed-in', Boolean(me));

        document.querySelectorAll('[data-login-href]').forEach(function (link) {
            if (!link.dataset.hrefIn) link.dataset.hrefIn = link.getAttribute('href');
            link.setAttribute('href', me ? link.dataset.hrefIn : link.dataset.loginHref);
        });

        var slot = document.getElementById('account');
        if (!slot) return;
        slot.textContent = '';

        if (!me) {
            var login = document.createElement('a');
            login.className = 'account-login';
            login.href = 'login.html';
            login.textContent = 'Log in';
            slot.appendChild(login);
            return;
        }

        var chip = document.createElement('a');
        chip.className = 'account-chip';
        chip.href = 'profile.html';
        chip.setAttribute('aria-label', 'Your profile');
        var avatar = document.createElement('span');
        avatar.className = 'avatar';
        paintAvatar(avatar, me.member);
        var name = document.createElement('span');
        name.className = 'account-name';
        name.textContent = String(me.member.name || '').trim().split(/\s+/)[0];
        chip.append(avatar, name);
        slot.appendChild(chip);
    }

    window.addEventListener('storage', render);   // another tab logged in/out or changed the photo
    window.IFAccount = { current: current, initials: initials, paintAvatar: paintAvatar, refresh: render, logOut: logOut, MEMBERS: MEMBERS };

    // runs as soon as the script loads, even from <head>, so protected pages redirect before they show anything
    document.documentElement.classList.toggle('signed-in', Boolean(current()));
    if (document.documentElement.hasAttribute('data-requires-login') && !current()) location.replace('login.html');

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', render);
    else render();
})();