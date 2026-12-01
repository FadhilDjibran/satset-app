/* Helper API & utilitas frontend Satset (window.Satset). */
(function () {
  var metaBase = document.querySelector('meta[name="base-url"]');
  var base = (metaBase && metaBase.content ? metaBase.content : '').replace(/\/+$/, '');
  var xhrBase = base + '/xhr';

  function esc(str) {
    return String(str == null ? '' : str)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');
  }

  function rupiah(n) {
    var num = Number(n) || 0;
    return 'Rp ' + Math.round(num).toString().replace(/\B(?=(\d{3})+(?!\d))/g, '.');
  }

  function toast(msg, ok) {
    if (!msg) return;
    var el = document.getElementById('satsetToast');
    if (!el) {
      el = document.createElement('div');
      el.id = 'satsetToast';
      el.style.cssText = 'position:fixed;bottom:76px;left:50%;transform:translateX(-50%);z-index:9999;padding:10px 16px;border-radius:10px;font-size:14px;color:#fff;box-shadow:0 6px 20px rgba(0,0,0,.2);max-width:90vw;text-align:center;transition:opacity .2s';
      document.body.appendChild(el);
    }
    el.textContent = msg;
    el.style.background = ok ? '#0f766e' : '#b91c1c';
    el.style.opacity = '1';
    clearTimeout(el._t);
    el._t = setTimeout(function () { el.style.opacity = '0'; }, 3000);
  }

  function api(endpoint, opts) {
    opts = opts || {};
    var url = /^https?:\/\//i.test(endpoint)
      ? endpoint
      : xhrBase + '/' + String(endpoint).replace(/^\/+/, '');
    var fetchOpts = {
      method: opts.method || 'GET',
      credentials: 'same-origin',
      headers: Object.assign({ 'Accept': 'application/json' }, opts.headers || {})
    };
    if (opts.body !== undefined) {
      fetchOpts.headers['Content-Type'] = 'application/json';
      fetchOpts.body = typeof opts.body === 'string' ? opts.body : JSON.stringify(opts.body);
    }
    return fetch(url, fetchOpts).then(function (res) {
      return res.text().then(function (txt) {
        var data = null;
        try { data = txt ? JSON.parse(txt) : null; } catch (e) {}
        if (!res.ok) {
          var msg = (data && (data.pesan || data.message || data.error)) || ('HTTP ' + res.status);
          var err = new Error(msg);
          err.status = res.status;
          err.data = data;
          throw err;
        }
        if (data && typeof data === 'object' && 'data' in data && !('jarak_km' in data) && !('id_pesanan' in data) && !Array.isArray(data)) {
          return data.data;
        }
        return data;
      });
    });
  }

  function poll(fn, intervalMs) {
    var active = true;
    var timer = null;
    function run() {
      if (!active) return;
      Promise.resolve().then(fn).finally(function () {
        if (active) timer = setTimeout(run, intervalMs || 5000);
      });
    }
    timer = setTimeout(run, intervalMs || 5000);
    return function stop() {
      active = false;
      clearTimeout(timer);
    };
  }

  window.Satset = {
    base: base,
    xhrBase: xhrBase,
    esc: esc,
    rupiah: rupiah,
    toast: toast,
    api: api,
    poll: poll
  };
})();