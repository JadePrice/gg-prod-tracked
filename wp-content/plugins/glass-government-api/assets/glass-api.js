(function () {
  function getDatasetValue(el, key, fallback) {
    if (!el || !el.dataset) return fallback;
    var value = el.dataset[key];
    return value === undefined || value === null || value === '' ? fallback : value;
  }

  function buildPayload(el) {
    var data = new URLSearchParams();
    data.append('action', 'gg_api_fetch');
    data.append('nonce', getDatasetValue(el, 'nonce', (window.ggApi || {}).nonce || ''));
    data.append('source', getDatasetValue(el, 'source', 'generic'));
    data.append('endpoint', getDatasetValue(el, 'endpoint', 'health'));
    data.append('display', getDatasetValue(el, 'display', 'json'));
    data.append('refresh', getDatasetValue(el, 'refresh', ''));
    data.append('ttl', getDatasetValue(el, 'ttl', ''));
    data.append('params', getDatasetValue(el, 'params', ''));
    data.append('headers', getDatasetValue(el, 'headers', ''));
    data.append('client', getDatasetValue(el, 'client', ''));
    data.append('hash', getDatasetValue(el, 'hash', ''));
    return data.toString();
  }

  function renderError(el, message) {
    if (!el) return;
    el.innerHTML = '<div class="gg-api-error">' + message + '</div>';
  }

  function fetchAndRender(el) {
    var ajaxUrl = (window.ggApi || {}).ajaxUrl;
    if (!ajaxUrl) {
      renderError(el, 'Missing AJAX configuration.');
      return;
    }

    var payload = buildPayload(el);
    fetch(ajaxUrl, {
      method: 'POST',
      credentials: 'same-origin',
      headers: {
        'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'
      },
      body: payload
    })
      .then(function (response) {
        return response.json();
      })
      .then(function (json) {
        if (!json || json.success === false) {
          var html = json && json.html ? json.html : '<div class="gg-api-error">Fetch failed.</div>';
          el.innerHTML = html;
          return;
        }
        el.innerHTML = json.data && json.data.html ? json.data.html : json.html || '';
      })
      .catch(function () {
        renderError(el, 'Network error while fetching data.');
      });
  }

  function init() {
    var wrappers = document.querySelectorAll('.gg-api-wrapper');
    if (!wrappers.length) return;

    wrappers.forEach(function (el) {
      fetchAndRender(el);
      var refresh = parseInt(getDatasetValue(el, 'refresh', '0'), 10);
      if (refresh > 0) {
        setInterval(function () {
          fetchAndRender(el);
        }, refresh * 1000);
      }
    });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();
