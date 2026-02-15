(function () {
  /**
   * Helper: Format date/time
   */
  function fmt(dt, allDay) {
    if (!dt) return '';
    try {
      var options = {
        dateStyle: 'medium'
      };
      if (!allDay) {
        options.timeStyle = 'short';
      }
      return new Date(dt).toLocaleString(undefined, options);
    } catch (e) {
      return String(dt);
    }
  }

  function escapeHtml(v) {
    return String(v || '')
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');
  }

  /**
   * Helper: Slugify for CSS classes
   */
  function slugify(v) {
    return String(v || '')
      .trim()
      .toLowerCase()
      .replace(/[^a-z0-9]+/g, '-')
      .replace(/^-+|-+$/g, '')
      .slice(0, 32);
  }

  /**
   * Update screen reader status
   */
  function setStatus(el, msg) {
    var sr = el.querySelector('.ggfc-sr-status');
    if (!sr) return;
    sr.textContent = msg || '';
  }

  function debugLog() {
    if (!window.GGFC || !GGFC.debug || !window.console) return;
    if (typeof console.debug === 'function') {
      console.debug.apply(console, arguments);
      return;
    }
    if (typeof console.log === 'function') {
      console.log.apply(console, arguments);
    }
  }

  /**
   * Event field map used by filters.
   * - source: extendedProps.source (set in includes/class-data-mapper.php)
   * - jurisdiction: extendedProps.jurisdiction (set in includes/class-data-mapper.php)
   * - source class tag: ggfc-source-<slug(source)> (set in computeEventClasses below)
   */
  var SOURCE_OPTIONS = [
    { value: 'legistar', label: 'Legistar' },
    { value: 'muckrock', label: 'MuckRock' },
    { value: 'data-gov', label: 'Data.gov' }
  ];
  var JURISDICTION_OPTIONS = [
    { value: 'madison', label: 'Madison' },
    { value: 'dane', label: 'Dane County' }
  ];
  var DEFAULT_SOURCES = [ 'legistar' ];
  var DEFAULT_JURISDICTIONS = [ 'madison', 'dane' ];
  var MONTH_VIEW_EVENT_CAP = 200;

  function normalizeSourceKey(v) {
    var key = slugify(v);
    if (key === 'datagov' || key === 'data-gov') {
      return 'data-gov';
    }
    return key;
  }

  function normalizeJurisdictionKey(v) {
    var key = slugify(v);
    if (!key) return '';
    if (key.indexOf('city-of-') === 0) key = key.replace(/^city-of-/, '');
    if (key.indexOf('county-of-') === 0) key = key.replace(/^county-of-/, '');
    if (key === 'dane-county' || key === 'dane-county-wi' || key === 'dane-county-wisconsin') {
      return 'dane';
    }
    if (key === 'madison-wi' || key === 'madison-wisconsin') {
      return 'madison';
    }
    if (key.indexOf('dane') === 0) return 'dane';
    if (key.indexOf('madison') === 0) return 'madison';
    return key;
  }

  function parseListParam(raw, normalizeFn) {
    if (raw === null || typeof raw === 'undefined') {
      return null;
    }
    var list = [];
    String(raw).split(',').forEach(function (item) {
      var value = normalizeFn(item);
      if (!value) return;
      if (list.indexOf(value) === -1) {
        list.push(value);
      }
    });
    return list;
  }

  function pickKnownValues(options, input) {
    var allowed = options.map(function (opt) { return opt.value; });
    return allowed.filter(function (value) {
      return input.indexOf(value) !== -1;
    });
  }

  function getFilterStateFromUrl() {
    if (typeof window === 'undefined' || !window.URLSearchParams) {
      return {
        sources: DEFAULT_SOURCES.slice(),
        jurisdictions: DEFAULT_JURISDICTIONS.slice()
      };
    }

    var params = new URLSearchParams(window.location.search || '');
    var sources = parseListParam(params.get('sources'), normalizeSourceKey);
    var jurisdictions = parseListParam(params.get('jurisdictions'), normalizeJurisdictionKey);

    if (sources === null) sources = DEFAULT_SOURCES.slice();
    if (jurisdictions === null) jurisdictions = DEFAULT_JURISDICTIONS.slice();

    return {
      sources: pickKnownValues(SOURCE_OPTIONS, sources),
      jurisdictions: pickKnownValues(JURISDICTION_OPTIONS, jurisdictions)
    };
  }

  function syncFilterStateToUrl(filterState) {
    if (typeof window === 'undefined' || !window.history || !window.URLSearchParams) return;

    var params = new URLSearchParams(window.location.search || '');
    params.set('sources', filterState.sources.join(','));
    params.set('jurisdictions', filterState.jurisdictions.join(','));

    var query = params.toString();
    var next = window.location.pathname + (query ? '?' + query : '') + window.location.hash;
    window.history.replaceState({}, '', next);
  }

  function buildEventsRequestUrl(baseUrl, fetchInfo) {
    var params = [];
    if (fetchInfo && fetchInfo.startStr) {
      params.push('start=' + encodeURIComponent(fetchInfo.startStr));
    }
    if (fetchInfo && fetchInfo.endStr) {
      params.push('end=' + encodeURIComponent(fetchInfo.endStr));
    }
    if (!params.length) {
      return baseUrl;
    }
    return baseUrl + (baseUrl.indexOf('?') === -1 ? '?' : '&') + params.join('&');
  }

  function normalizeEventsPayload(payload) {
    if (Array.isArray(payload)) return payload;
    if (payload && Array.isArray(payload.events)) return payload.events;
    if (payload && Array.isArray(payload.data)) return payload.data;
    return [];
  }

  function getEventSourceKey(eventItem) {
    if (!eventItem || typeof eventItem !== 'object') return '';
    var ex = eventItem.extendedProps || {};
    return normalizeSourceKey(ex.source || ex.source_system || ex.origin || eventItem.source || '');
  }

  function getEventJurisdictionKey(eventItem) {
    if (!eventItem || typeof eventItem !== 'object') return '';
    var ex = eventItem.extendedProps || {};
    return normalizeJurisdictionKey(ex.jurisdiction || ex.jurisdiction_name || eventItem.jurisdiction || '');
  }

  function applyFiltersToEvents(events, filterState) {
    return events.filter(function (eventItem) {
      var sourceKey = getEventSourceKey(eventItem);
      if (filterState.sources.indexOf(sourceKey) === -1) {
        return false;
      }
      if (sourceKey !== 'legistar') {
        return true;
      }
      if (!filterState.jurisdictions.length) {
        return false;
      }
      var jurisdictionKey = getEventJurisdictionKey(eventItem);
      return filterState.jurisdictions.indexOf(jurisdictionKey) !== -1;
    });
  }

  function readCheckedValues(inputs) {
    var list = [];
    inputs.forEach(function (input) {
      if (input.checked) list.push(String(input.value || ''));
    });
    return list;
  }

  function buildFilterBar(el, filterState, onChange) {
    var bar = document.createElement('div');
    bar.className = 'ggfc-filter-bar';
    bar.setAttribute('role', 'region');
    bar.setAttribute('aria-label', 'Calendar filters');

    var sourceFieldset = document.createElement('fieldset');
    sourceFieldset.className = 'ggfc-filter-group';
    var sourceLegend = document.createElement('legend');
    sourceLegend.textContent = 'Show:';
    sourceFieldset.appendChild(sourceLegend);

    var sourceInputs = [];
    SOURCE_OPTIONS.forEach(function (option) {
      var label = document.createElement('label');
      label.className = 'ggfc-filter-option';

      var input = document.createElement('input');
      input.type = 'checkbox';
      input.value = option.value;
      input.className = 'ggfc-filter-checkbox';

      var text = document.createElement('span');
      text.textContent = option.label;

      label.appendChild(input);
      label.appendChild(text);
      sourceFieldset.appendChild(label);
      sourceInputs.push(input);
    });

    var jurisdictionFieldset = document.createElement('fieldset');
    jurisdictionFieldset.className = 'ggfc-filter-group ggfc-filter-jurisdictions';
    var jurisdictionLegend = document.createElement('legend');
    jurisdictionLegend.textContent = 'Places:';
    jurisdictionFieldset.appendChild(jurisdictionLegend);

    var jurisdictionInputs = [];
    JURISDICTION_OPTIONS.forEach(function (option) {
      var label = document.createElement('label');
      label.className = 'ggfc-filter-option';

      var input = document.createElement('input');
      input.type = 'checkbox';
      input.value = option.value;
      input.className = 'ggfc-filter-checkbox';

      var text = document.createElement('span');
      text.textContent = option.label;

      label.appendChild(input);
      label.appendChild(text);
      jurisdictionFieldset.appendChild(label);
      jurisdictionInputs.push(input);
    });

    var warning = document.createElement('p');
    warning.className = 'ggfc-warning-banner';
    warning.setAttribute('role', 'status');
    warning.setAttribute('aria-live', 'polite');
    warning.hidden = true;
    warning.textContent = 'Too many items to show. Use filters.';

    bar.appendChild(sourceFieldset);
    bar.appendChild(jurisdictionFieldset);
    bar.appendChild(warning);

    if (el.parentNode) {
      el.parentNode.insertBefore(bar, el);
    }

    function syncUi() {
      sourceInputs.forEach(function (input) {
        input.checked = filterState.sources.indexOf(input.value) !== -1;
      });
      jurisdictionInputs.forEach(function (input) {
        input.checked = filterState.jurisdictions.indexOf(input.value) !== -1;
      });

      var showJurisdictions = filterState.sources.indexOf('legistar') !== -1;
      jurisdictionFieldset.hidden = !showJurisdictions;
      jurisdictionFieldset.setAttribute('aria-hidden', showJurisdictions ? 'false' : 'true');
    }

    sourceInputs.forEach(function (input) {
      input.addEventListener('change', function () {
        filterState.sources = readCheckedValues(sourceInputs);
        syncUi();
        onChange();
      });
    });

    jurisdictionInputs.forEach(function (input) {
      input.addEventListener('change', function () {
        filterState.jurisdictions = readCheckedValues(jurisdictionInputs);
        syncUi();
        onChange();
      });
    });

    syncUi();

    return {
      setWarningVisible: function (isVisible) {
        warning.hidden = !isVisible;
      }
    };
  }

  /**
   * Accessible Modal Implementation
   */
  window.GGFC_openModal = function (data) {
    var existing = document.getElementById('ggfc-modal');
    if (existing) existing.remove();

    var overlay = document.createElement('div');
    overlay.id = 'ggfc-modal';
    overlay.className = 'ggfc-modal-overlay';
    // role="presentation" is for the overlay; the modal itself has role="dialog"
    overlay.setAttribute('role', 'presentation');

    var modal = document.createElement('div');
    modal.className = 'ggfc-modal gg-glass-panel';
    modal.setAttribute('role', 'dialog');
    modal.setAttribute('aria-modal', 'true');

    if (data.card_html) {
      modal.classList.add('ggfc-modal-has-card');
      modal.innerHTML =
        '<button class="ggfc-modal-close" type="button" aria-label="Close dialog">×</button>' +
        '<div class="ggfc-modal-body">' + data.card_html + '</div>';
      
      var card = modal.querySelector('.lc-library-card');
      if (card && card.getAttribute('aria-labelledby')) {
        modal.setAttribute('aria-labelledby', card.getAttribute('aria-labelledby'));
      }
    } else {
      modal.setAttribute('aria-labelledby', 'ggfc-modal-title');
      modal.innerHTML =
        '<button class="ggfc-modal-close" type="button" aria-label="Close dialog">×</button>' +
        '<h3 id="ggfc-modal-title" class="ggfc-modal-title"></h3>' +
        '<p class="ggfc-modal-source"></p>' +
        '<div class="ggfc-modal-meta"></div>' +
        '<div class="ggfc-modal-body"></div>' +
        '<div class="ggfc-modal-actions"></div>';

      modal.querySelector('.ggfc-modal-title').textContent = data.title || 'Event';

      var sourceEl = modal.querySelector('.ggfc-modal-source');
      var sourceText = (data.source || 'Unknown');
      if (data.jurisdiction) {
        sourceText += ' — ' + data.jurisdiction;
      }
      sourceEl.textContent = 'SOURCE: ' + sourceText;

      var metaHtml = '<div><strong>Start:</strong> ' + fmt(data.start, data.allDay) + '</div>';
      if (data.end) metaHtml += '<div><strong>End:</strong> ' + fmt(data.end, data.allDay) + '</div>';
      if (data.timezone) metaHtml += '<div><strong>Timezone:</strong> ' + escapeHtml(data.timezone) + '</div>';
      if (data.location) metaHtml += '<div><strong>Location:</strong> ' + escapeHtml(data.location) + '</div>';
      modal.querySelector('.ggfc-modal-meta').innerHTML = metaHtml;

      var bodyHtml = '';
      if (data.body) {
        bodyHtml += '<div class="ggfc-modal-description">' + escapeHtml(data.body) + '</div>';
      }

      if (data.rawDataHash) {
        bodyHtml +=
          '<div class="ggfc-modal-hash-container"><strong>Record hash:</strong> ' +
          '<code class="ggfc-hash-value">' + escapeHtml(data.rawDataHash) + '</code> ' +
          '<button type="button" class="ggfc-copy-hash">Copy</button></div>';
      } else {
        bodyHtml += '<p class="ggfc-hash-missing"><strong>Record hash:</strong> not available.</p>';
      }
      modal.querySelector('.ggfc-modal-body').innerHTML = bodyHtml;

      var actions = modal.querySelector('.ggfc-modal-actions');
      if (data.url) {
        var a = document.createElement('a');
        a.href = data.url;
        a.className = 'ggfc-modal-link';
        a.target = '_blank';
        a.rel = 'noopener';
        a.textContent = 'View Original Source';
        actions.appendChild(a);
      }

      var copyHash = modal.querySelector('.ggfc-copy-hash');
      if (copyHash) {
        copyHash.addEventListener('click', function () {
          if (!data.rawDataHash || !navigator.clipboard) return;
          navigator.clipboard.writeText(String(data.rawDataHash)).then(function () {
            copyHash.textContent = 'Copied';
            setTimeout(function () {
              copyHash.textContent = 'Copy';
            }, 1200);
          }).catch(function () {});
        });
      }
    }

    overlay.appendChild(modal);
    document.body.appendChild(overlay);

    var closeBtn = modal.querySelector('.ggfc-modal-close');

    function close() {
      overlay.classList.add('ggfc-closing');
      setTimeout(function() {
        overlay.remove();
        if (data._returnFocusEl && data._returnFocusEl.focus) {
          data._returnFocusEl.focus();
        }
      }, 150);
    }

    overlay.addEventListener('click', function (e) {
      if (e.target === overlay) close();
    });
    
    closeBtn.addEventListener('click', close);

    overlay.addEventListener('keydown', function (e) {
      if (e.key === 'Escape') {
        e.preventDefault();
        close();
        return;
      }

      // Focus trap
      if (e.key === 'Tab') {
        var focusables = modal.querySelectorAll('button, [href], input, select, textarea, [tabindex]:not([tabindex="-1"])');
        if (!focusables.length) return;
        
        var first = focusables[0];
        var last = focusables[focusables.length - 1];

        if (e.shiftKey && document.activeElement === first) {
          e.preventDefault();
          last.focus();
        } else if (!e.shiftKey && document.activeElement === last) {
          e.preventDefault();
          first.focus();
        }
      }
    });

    closeBtn.focus();
  };

  /**
   * Determine CSS classes for events based on source
   */
  function computeEventClasses(arg) {
    var ex = (arg && arg.event && arg.event.extendedProps) ? arg.event.extendedProps : {};
    var source = ex.source || ex.source_system || ex.origin || null;
    if (!source) return [];
    var s = slugify(source);
    return ['ggfc-source-' + s];
  }

  function eventContentWithSource(arg) {
    var ex = arg.event.extendedProps || {};
    var source = ex.source || ex.source_system || ex.origin || 'Unknown';
    var jurisdiction = ex.jurisdiction || '';
    
    var html = '<div class="ggfc-event-source-label">' + escapeHtml(source);
    if (jurisdiction) {
      html += ' <span class="ggfc-event-jurisdiction-label">(' + escapeHtml(jurisdiction) + ')</span>';
    }
    html += '</div>';
    html += '<div class="ggfc-event-title-label">' + escapeHtml(arg.event.title || 'Event') + '</div>';
    
    return { html: html };
  }

  /**
   * Initialize a single calendar instance
   */
  function initOne(el) {
    if (!el || el.getAttribute('data-ggfc-initialized') === '1') {
      return;
    }
    el.setAttribute('data-ggfc-initialized', '1');

    var mountEl = el.querySelector('.ggfc-calendar-mount');
    if (!mountEl) {
      mountEl = document.createElement('div');
      mountEl.className = 'ggfc-calendar-mount';
      el.appendChild(mountEl);
    }

    var presetName = el.getAttribute('data-preset') || 'month';
    var viewOverride = el.getAttribute('data-view') || '';
    var height = el.getAttribute('data-height') || 'auto';
    var eventsUrl = el.getAttribute('data-events-url') || (window.GGFC && GGFC.eventsUrl) || '/wp-json/ggfc/v1/events';
    var locale = el.getAttribute('data-locale') || '';
    var timezone = el.getAttribute('data-timezone') || 'local';
    var firstDay = el.getAttribute('data-first-day');
    var weekNumbers = el.getAttribute('data-week-numbers');

    var preset = (window.GGFC_PRESETS && window.GGFC_PRESETS[presetName]) ? window.GGFC_PRESETS[presetName] : {};
    var filterState = getFilterStateFromUrl();
    var activeViewType = viewOverride || preset.initialView || 'dayGridMonth';
    var calendar = null;

    var filterUi = buildFilterBar(el, filterState, function () {
      syncFilterStateToUrl(filterState);
      filterUi.setWarningVisible(false);
      setStatus(el, (window.GGFC && GGFC.i18n && GGFC.i18n.loading) ? GGFC.i18n.loading : 'Loading events…');
      if (calendar) {
        calendar.refetchEvents();
      }
    });

    setStatus(el, (window.GGFC && GGFC.i18n && GGFC.i18n.loading) ? GGFC.i18n.loading : 'Loading events…');

    var baseConfig = {
      height: height,
      headerToolbar: {
        left: 'prev,next today',
        center: 'title',
        right: 'dayGridMonth,timeGridWeek,timeGridDay,listWeek'
      },
      events: function (fetchInfo, successCallback, failureCallback) {
        var requestUrl = buildEventsRequestUrl(eventsUrl, fetchInfo);

        fetch(requestUrl, { credentials: 'same-origin' })
          .then(function (response) {
            if (!response.ok) {
              throw new Error('HTTP ' + response.status);
            }
            return response.json();
          })
          .then(function (payload) {
            var events = normalizeEventsPayload(payload);
            var filtered = applyFiltersToEvents(events, filterState);

            if (activeViewType === 'dayGridMonth' && filtered.length > MONTH_VIEW_EVENT_CAP) {
              filterUi.setWarningVisible(true);
              filtered = filtered.slice(0, MONTH_VIEW_EVENT_CAP);
            } else {
              filterUi.setWarningVisible(false);
            }

            successCallback(filtered);
          })
          .catch(function (err) {
            filterUi.setWarningVisible(false);
            setStatus(el, (window.GGFC && GGFC.i18n && GGFC.i18n.error) ? GGFC.i18n.error : 'Could not load events.');
            if (typeof failureCallback === 'function') {
              failureCallback(err);
            }
          });
      },
      loading: function (isLoading) {
        if (!isLoading) setStatus(el, '');
      },
      eventClassNames: computeEventClasses,
      eventContent: eventContentWithSource,
      eventDidMount: function (info) {
        // Accessibility: Keyboard activation
        if (info && info.el) {
          info.el.setAttribute('role', 'button');
          info.el.setAttribute('tabindex', '0');
          info.el.addEventListener('keydown', function (e) {
            if (e.key === 'Enter' || e.key === ' ') {
              e.preventDefault();
              info.el.click();
            }
          });
        }
      }
    };

    // Merge base + preset
    var config = Object.assign({}, baseConfig, preset);

    // Contextual overrides
    if (locale) config.locale = locale;
    if (timezone) config.timeZone = timezone;
    if (firstDay !== null && firstDay !== '') config.firstDay = parseInt(firstDay, 10);
    if (weekNumbers !== null && weekNumbers !== '') config.weekNumbers = (String(weekNumbers) === 'true' || String(weekNumbers) === '1');
    if (viewOverride) config.initialView = viewOverride;
    if (config.initialView) activeViewType = config.initialView;

    var presetDatesSet = (typeof config.datesSet === 'function') ? config.datesSet : null;
    config.datesSet = function (info) {
      if (info && info.view && info.view.type) {
        activeViewType = info.view.type;
      }
      if (activeViewType !== 'dayGridMonth') {
        filterUi.setWarningVisible(false);
      }
      if (presetDatesSet) {
        presetDatesSet(info);
      }
    };

    // Always open details modal; dedicated links remain available in the modal actions.
    config.eventClick = function (info) {
      info.jsEvent.preventDefault();
      var ex = info.event.extendedProps || {};
      window.GGFC_openModal({
        title: info.event.title,
        start: info.event.start,
        end: info.event.end,
        allDay: info.event.allDay,
        url: info.event.url,
        source: ex.source || ex.source_system || ex.origin || null,
        timezone: ex.timezone || timezone || null,
        location: ex.location || ex.event_location || null,
        jurisdiction: ex.jurisdiction || ex.jurisdiction_name || null,
        body: ex.body || ex.description || ex.summary || null,
        rawDataHash: ex.raw_data_hash || null,
        card_html: ex.card_html || null,
        _returnFocusEl: info.el
      });
    };

    try {
      calendar = new FullCalendar.Calendar(mountEl, config);
      calendar.render();
      debugLog('GGFC initialized', { preset: presetName, hasFcChild: !!el.querySelector('.fc') });
    } catch (err) {
      if (window.GGFC && GGFC.debug && window.console && typeof console.error === 'function') {
        console.error('GG FullCalendar Init Error:', err);
      }
      setStatus(el, 'Error initializing calendar.');
    }
  }

  /**
   * Boot
   */
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', function () {
      document.querySelectorAll('.gg-fullcalendar').forEach(initOne);
    });
  } else {
    document.querySelectorAll('.gg-fullcalendar').forEach(initOne);
  }
})();
