(function () {
    'use strict';
  
    if (window.customElements.get('gymtrack-pick')) return;
  
    var script = document.currentScript;
    var config = script ? script.dataset : {};
    var defaultBase = location.origin;
    if (script && script.src) {
      var origin = new URL(script.src).origin;
      if (origin.indexOf('http') === 0) defaultBase = origin;
    }
  
    var TEMPLATE =
      '<style>' +
      ':host{display:block;--accent:#e8ff5a;--ink:#0a0a0a;--bg:#000;--card:#0e0e0e;--line:#222;--text:#fff;--muted:#a8a8a8;' +
        'font-family:Barlow,system-ui,sans-serif;color:var(--text);line-height:1.4}' +
      ':host([theme="light"]){--accent:#111;--ink:#e8ff5a;--bg:#fff;--card:#f6f6f1;--line:#e1e1d9;--text:#111;--muted:#5b5b5b}' +
      '*{box-sizing:border-box}' +
      '.box{background:var(--bg);border:1px solid var(--line);border-radius:18px;padding:clamp(16px,3vw,26px)}' +
      '.label{margin:0 0 14px;font:800 1.5rem/1 "Big Shoulders Display",Impact,sans-serif;text-transform:uppercase;letter-spacing:.04em;color:var(--accent)}' +
      ':host([theme="light"]) .label{color:var(--text)}' +
      '.card{display:flex;flex-wrap:wrap;gap:20px;background:var(--card);border:1px solid var(--line);border-radius:14px;overflow:hidden}' +
      '.media{flex:1 1 240px;min-height:200px;background:#151515}' +
      '.media img{display:block;width:100%;height:100%;object-fit:cover}' +
      '.empty{display:grid;place-items:center;height:100%;min-height:200px;color:var(--muted);letter-spacing:.2em;text-transform:uppercase;font-size:.8rem}' +
      '.info{flex:1 1 260px;display:flex;flex-direction:column;gap:8px;padding:20px}' +
      '.cat{align-self:flex-start;padding:2px 10px;border:1px solid var(--line);border-radius:999px;font-size:.72rem;font-weight:600;letter-spacing:.06em;text-transform:uppercase;color:var(--muted)}' +
      '.name{margin:0;font-size:1.5rem;line-height:1.15}' +
      '.desc{margin:0;color:var(--muted)}' +
      '.price{font:800 1.5rem/1 "Big Shoulders Display",Impact,sans-serif;color:var(--accent)}' +
      ':host([theme="light"]) .price{color:var(--text)}' +
      '.actions{display:flex;flex-wrap:wrap;align-items:center;gap:10px;margin-top:auto;padding-top:10px}' +
      '.btn{display:inline-flex;align-items:center;min-height:44px;padding:0 20px;border:0;border-radius:999px;background:var(--accent);color:var(--ink);font-weight:700;font-size:.9rem;font-family:inherit;text-decoration:none;cursor:pointer}' +
      '.btn.ghost{background:transparent;color:var(--text);border:1px solid var(--line)}' +
      '.btn:focus-visible{outline:2px solid var(--accent);outline-offset:2px}' +
      '.msg{margin:0;padding:18px;border:1px dashed var(--line);border-radius:14px;color:var(--muted)}' +
      '.msg .btn{margin-top:12px}' +
      '</style>' +
      '<section class="box">' +
        '<h2 class="label"></h2>' +
        '<div class="content" aria-live="polite"></div>' +
      '</section>';
  
    function make(tag, className, text) {
      var el = document.createElement(tag);
      if (className) el.className = className;
      if (text !== undefined) el.textContent = text;
      return el;
    }
  
    function safeUrl(u) {
      try {
        var url = new URL(u, location.href);
        return (url.protocol === 'http:' || url.protocol === 'https:') ? url.href : '';
      } catch (e) { return ''; }
    }
  
    function dayOfYear() {
      var now = new Date();
      return Math.floor((now - new Date(now.getFullYear(), 0, 0)) / 86400000);
    }
  
    class GymtrackPick extends HTMLElement {
      constructor() {
        super();
        this.root = this.attachShadow({ mode: 'open' });
        this.root.innerHTML = TEMPLATE;
        this.items = [];
        this.index = 0;
      }
  
      setting(name, fallback) {
        var value = this.getAttribute(name);
        if (value === null || value === '') {
          var camel = name.replace(/-([a-z])/g, function (m, c) { return c.toUpperCase(); });
          value = config[camel];
        }
        return (value === undefined || value === '') ? fallback : value;
      }
  
      connectedCallback() {
        this.root.querySelector('.label').textContent = this.setting('heading', 'Gear of the Day');
        this.load();
      }
  
      load() {
        var self = this;
        var key = this.setting('api-key', '');
        if (!key) return this.message('Missing API key. Add data-api-key="…" to the script tag.');
  
        var base = String(this.setting('api-url', defaultBase)).replace(/\/+$/, '');
        this.message('Loading…');
  
        fetch(base + '/api/items?per_page=50&sort=newest', { headers: { 'X-API-Key': key } })
          .then(function (res) {
            return res.json().catch(function () { return null; }).then(function (body) {
              if (!res.ok || !body || !body.success) throw new Error((body && body.message) || 'Request failed (' + res.status + ')');
              return body.data.items;
            });
          })
          .then(function (items) {
            if (!items.length) return self.message('No gear has been listed yet.');
            self.items = items;
            self.index = dayOfYear() % items.length;
            self.show();
            self.dispatchEvent(new CustomEvent('gymtrack:loaded', { bubbles: true, composed: true, detail: { total: items.length } }));
          })
          .catch(function (err) {
            var network = err instanceof TypeError;
            self.message(network ? 'Couldn’t reach the GymTrack server.' : err.message, true);
            self.dispatchEvent(new CustomEvent('gymtrack:error', { bubbles: true, composed: true, detail: { message: err.message } }));
          });
      }
  
      message(text, canRetry) {
        var self = this;
        var box = make('p', 'msg', text);
        if (canRetry) {
          var retry = make('button', 'btn', 'Try again');
          retry.addEventListener('click', function () { self.load(); });
          box.appendChild(make('br'));
          box.appendChild(retry);
        }
        this.root.querySelector('.content').replaceChildren(box);
      }
  
      show() {
        var self = this;
        var item = this.items[this.index];
        var link = safeUrl(item.link);
        var image = safeUrl(item.image);
  
        var media = make('div', 'media');
        var showPlaceholder = function () { media.replaceChildren(make('div', 'empty', 'No image')); };
        if (image) {
          var img = make('img');
          img.src = image;
          img.alt = '';
          img.loading = 'lazy';
          img.addEventListener('error', showPlaceholder);
          media.appendChild(img);
        } else {
          showPlaceholder();
        }
  
        var info = make('div', 'info');
        if (item.category) info.appendChild(make('span', 'cat', item.category));
        info.appendChild(make('h3', 'name', item.title));
        if (item.description) info.appendChild(make('p', 'desc', item.description));
  
        var actions = make('div', 'actions');
        var flag = this.getAttribute('show-price');
        if (flag === null) flag = config.showPrice;
        var showPrice = flag !== undefined && flag !== null && flag !== 'false';
        if (showPrice) {
          var money;
          try { money = new Intl.NumberFormat(undefined, { style: 'currency', currency: this.setting('currency', 'USD').toUpperCase() }).format(item.price); }
          catch (e) { money = String(item.price); }
          actions.appendChild(make('span', 'price', money));
        }
        if (link) {
          var more = make('a', 'btn', 'Learn more');
          more.href = link; more.target = '_blank'; more.rel = 'noopener noreferrer';
          actions.appendChild(more);
        }
        if (this.items.length > 1) {
          var next = make('button', 'btn ghost', 'Next pick →');
          next.type = 'button';
          next.addEventListener('click', function () {
            self.index = (self.index + 1) % self.items.length;
            self.show();
          });
          actions.appendChild(next);
        }
        info.appendChild(actions);
  
        var card = make('div', 'card');
        card.appendChild(media);
        card.appendChild(info);
        this.root.querySelector('.content').replaceChildren(card);
      }
    }
  
    window.customElements.define('gymtrack-pick', GymtrackPick);
  
    function mount() {
      if (document.querySelector('gymtrack-pick')) return;
      var el = document.createElement('gymtrack-pick');
      var target = config.target && document.querySelector(config.target);
      if (target) target.appendChild(el);
      else if (script && script.parentNode && script.parentNode !== document.head) script.parentNode.insertBefore(el, script.nextSibling);
      else document.body.appendChild(el);
    }
  
    if (script) {
      if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', mount);
      else mount();
    }
  })();
  