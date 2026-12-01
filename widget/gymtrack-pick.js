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
      '<style>:host{display:block;font-family:system-ui,sans-serif}</style>' +
      '<section class="box"><h2 class="label"></h2><div class="content"></div></section>';
  
    function make(tag, className, text) {
      var el = document.createElement(tag);
      if (className) el.className = className;
      if (text !== undefined) el.textContent = text;   
      return el;
    }
  
    class GymtrackPick extends HTMLElement {
      constructor() {
        super();
        this.root = this.attachShadow({ mode: 'open' });
        this.root.innerHTML = TEMPLATE;
        this.items = [];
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
            self.show();
          })
          .catch(function (err) {
            self.message(err.message);
          });
      }
  
      message(text) {
        this.root.querySelector('.content').replaceChildren(make('p', 'msg', text));
      }
      
      show() {
        var list = make('ul');
        this.items.forEach(function (item) { list.appendChild(make('li', '', item.title)); });
        this.root.querySelector('.content').replaceChildren(list);
      }
    }
  
    window.customElements.define('gymtrack-pick', GymtrackPick);
  })();
  